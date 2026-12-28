package overdrive;

import haxe.io.UInt16Array;
import common_haxe_avm1.display.ASprite;
import kado.TouchControlsConfig;
import overdrive.entities.Bonus;
import overdrive.entities.Drop;
import overdrive.entities.Dropper;
import overdrive.entities.Obstacle;
import overdrive.entities.Oil;
import overdrive.entities.Player;
import overdrive.entities.Rail;
import overdrive.entities.Shooter;

// Overdrive (Arkadeo, Motion Twin, 600 x 460 at 30 frames/s), its League: a car chased on a road that never ends, more points
// the further it drives up the screen, helmets to repair it, the overdrive to crash through everything. The code is the
// original (Haxe 2, AS3) on the AS3 display list of the lib (arkadeo); this class is the Game of the original and the game
// KadoKadeo creates, steps and records (the arrows, Space / Control, the mouse) instead of the Arkadeo loader (AKApi).
//
// What changes from the original, and why:
//  - the LvUP campaign (20 levels, its two other grounds, its tunnels) and the in-game prizes of Arkadeo are not ported;
//  - Control starts the overdrive like Space; the published SWF, compiled with its test options (-D tuning), also filled the
//    overdrive with this key at any time;
//  - the random: the gameplay on the random of KadoKadeo (Seed), the effects and the decor (OBJ_RAND, Std.random) on the
//    random of the effects (Seed.*Vfx);
//  - EventManager / GameEvent are calls of the Level, FrameManager and its JSON files the sheet of the game (Frames);
//  - a vehicle that turns is drawn whole: the original cut the frames wider than the first one (the red trucks);
//  - the filters that never change are drawn in the sheet, the HARDLIGHT of the light is the same SCREEN (overdrive_assets.py);
//  - the effects are those of a fast machine (no AKApi.isLowQuality);
//  - the road slides between two frames of the game like everything else: moved back by a row when its picture scrolls
//    (DisplayObject.shift).
@:expose('GameOverdrive')
class Game extends Sprite implements kado.GameInterface {
	public static inline var WID = 600;
	public static inline var HEI = 460;
	public static inline var TILE_SIZE = 32;
	public static inline var GRID_SIZE = 8; // DO NOT CHANGE THIS (or to 16 and change >>3 in getKeys and all)
	public static inline var BIT_OFFSET = 9;

	static inline var BASE_SPEED = 18;

	public static inline var COL_BLUE = 0x00E4FF;
	public static inline var COL_GREEN = 0xBAFF00;
	public static inline var COL_YELLOW = 0xFFC000;
	public static inline var COL_RED = 0xFF4200;

	public static var RATIO(default, null):Float;
	public static var SPEED(default, null):Int;
	public static var MOUSE_MODE:Bool;

	public static var KEY_ALIASES:Array<Dynamic> = KeyboardManager.ALIASES_MOVE;

	public static var TOUCH_CONTROLS:TouchControlsConfig = {
		mode: TouchControlsMode.JOYSTICK,
		// (two taps would start the mouse mode)
		passthroughMouseButtons: false,
		joystick: {
			x: 0.16,
			y: 0.78,
			radius: 54,
			deadZone: 0.2,
			dynamicCenter: true,
			directions: 8,
		},
		buttons: [
			{
				id: "overdrive",
				label: "⚡",
				rightPx: 16,
				bottomPx: 16,
				size: 84,
				keyCode: KeyboardManager.SPACE,
			}
		],
	};

	// the game runs at 30 frames/s and KadoKadeo steps it 32 times a second: 15 frames every 16 steps
	static inline var FPS = 30;
	static inline var STEPS_PER_SECOND = 32;

	public static var me:Game;

	public var level:Level;
	public var isReplay(default, null):Bool;
	public var frameCount(default, null):Int;
	public var over(default, null):Bool;

	// (AKApi.isClicked(stage)) a click since the previous frame of the game
	public var clicked(default, null):Bool;

	var mouseWas:Null<Bool>;
	var frameAcc:Int;
	var gameMask:pixi.core.graphics.Graphics;

	public function new(mc:ASprite, ?isReplay:Bool = false) {
		super();
		this.isReplay = isReplay;

		var keys = new UInt16Array(6);
		for (i => k in [
			KeyboardManager.LEFT, KeyboardManager.RIGHT, KeyboardManager.UP, KeyboardManager.DOWN, KeyboardManager.SPACE, KeyboardManager.CONTROL
		])
			keys[i] = k;
		var buttons = new UInt16Array(1);
		buttons[0] = MouseManager.BUTTON_LEFT;
		KadoKadeoManager.kkm.replay.init({
			recordedKeys: keys,
			recordInputs: true,
			recordEvents: false,
			recordMousePosition: true,
			recordedMouseButtons: buttons,
		});

		resetStatics();
		me = this;
		frameAcc = FPS;
		frameCount = 0;
		over = false;
		clicked = false;
		mouseWas = null;

		// pixel art: its sheets drawn without smoothing (not "overdrives": the dashboard, the texts, the particles)
		var sheets = findSheets("/overdrive-").concat(findSheets("/overdrives-"));
		for (s in findSheets("/overdrive-"))
			s.baseTexture.scaleMode = 0;
		Tex.init("/overdrive");
		TextField.init(Art.fonts);
		Frames.init(sheets);

		mc.addChild(node);
		// the game area of Arkadeo (600 x 460): what goes out of it is not drawn (under the bar of KadoKadeo)
		gameMask = new pixi.core.graphics.Graphics();
		gameMask.beginFill(0xFFFFFF);
		gameMask.drawRect(0, 0, WID, HEI);
		gameMask.endFill();
		mc.addChild(gameMask);
		node.mask = gameMask;

		level = new Level();
		addChild(level);
		level.init();

		warmShaders(sheets);
		Flash.display(this, 1);
	}

	// ---------------------------------------------------------------- random
	// (int % n: the sign of n did not count)
	public static function modRandom(n:Int, f:Int->Int):Int {
		return n == 0 ? 0 : f(n < 0 ? -n : n);
	}

	public static function random(n:Int):Int {
		return modRandom(n, Seed.random);
	}

	public static inline function sign():Int {
		return Seed.sign();
	}

	public static function rand(min:Int, max:Int, s:Bool = false):Int {
		var r = random(max - min);
		return min + (s ? r * sign() : r);
	}

	// ---------------------------------------------------------------- AKApi
	public static function setRatio(r:Float) {
		RATIO = r;
		SPEED = Std.int(BASE_SPEED * RATIO);
	}

	public function addScore(v:Int) {
		if (!over)
			KadoKadeoManager.kkm.addScore(v);
	}

	public inline function score():Int {
		return KadoKadeoManager.kkm.score.get();
	}

	public function gameOver() {
		if (over)
			return;
		over = true;
		#if debug
		untyped js.Browser.window.__over = debugState();
		#end
		KadoKadeoManager.kkm.gameOver({});
	}

	// the mouse in the game area
	public function mouseX():Int {
		return MathEx.clampi(Std.int(MouseManager.getX()), 0, WID - 1);
	}

	public function mouseY():Int {
		return MathEx.clampi(Std.int(MouseManager.getY()), 0, HEI - 1);
	}

	// touch controls: the joystick holds the arrows
	public function pollTouchControls():Void {
		var j = KadoKadeoManager.kkm.getTouchJoystickState();
		if (j == null)
			return;
		var ax = j.active ? j.dirX : 0;
		var ay = j.active ? j.dirY : 0;
		touchKey(KeyboardManager.LEFT, ax < 0);
		touchKey(KeyboardManager.RIGHT, ax > 0);
		touchKey(KeyboardManager.UP, ay < 0);
		touchKey(KeyboardManager.DOWN, ay > 0);
	}

	static inline function touchKey(k:Int, down:Bool) {
		if (down)
			KeyboardManager.setKeyDown(k);
		else
			KeyboardManager.setKeyUp(k);
	}

	// ---------------------------------------------------------------- KadoKadeo step: 15 frames of the game every 16 steps
	// Shown 30/32 of a frame behind the last frame of the game (see arkadeo.Flash), ASprite interpolating between two steps
	public function update(delta:Float) {
		var mouse = MouseManager.isButtonDown(MouseManager.BUTTON_LEFT);
		// (the button held since before the game: not a click)
		if (mouseWas == false && mouse && MouseManager.getY() < HEI)
			clicked = true;
		mouseWas = mouse;

		frameAcc += FPS;
		while (frameAcc >= STEPS_PER_SECOND) {
			frameAcc -= STEPS_PER_SECOND;
			Flash.frameStart(this);
			if (!level.gameIsOver) {
				level.update();
				FTimer.update();
				frameCount++;
			}
			clicked = false;
			Flash.frameEnd(this);
		}
		Flash.display(this, (frameAcc + STEPS_PER_SECOND - FPS) / STEPS_PER_SECOND);
	}

	public function destroy():Void {
		Particle.clearAll();
		level.destroy();
		resetStatics();
		node.mask = null;
		if (gameMask.parent != null)
			gameMask.parent.removeChild(gameMask);
		gameMask.destroy();
		if (node.parent != null)
			node.parent.removeChild(node);
		node.destroy({children: true});
	}

	// statics of the game: one page plays several games and replays
	static function resetStatics() {
		Flash.reset();
		BitmapData.gpuScaleMode = 0;
		Particle.ALL = [];
		FTimer.clear();
		setRatio(1);
		MOUSE_MODE = false;
		me = null;
		Level.instance = null;
		Player.instance = null;
	}

	// the sheets of this game in the loader of KadoKadeo (the frame names of another game cannot collide)
	static function findSheets(part:String):Array<Dynamic> {
		var sheets = [];
		var res = untyped PIXI.Loader.shared.resources;
		for (k in Reflect.fields(res)) {
			var r = Reflect.field(res, k);
			var url:String = r.url != null ? r.url : k;
			if (r.spritesheet != null && url.indexOf(part) >= 0)
				sheets.push(r.spritesheet);
		}
		return sheets;
	}

	// the first use of a filter compiles its shader (a frozen frame of 10 to 80 ms): the glow of the car, the blur of the rings
	// of the overdrive are drawn once here; the sheets are uploaded to the GPU now too
	function warmShaders(sheets:Array<Dynamic>) {
		var renderer:Dynamic = KadoKadeoManager.kkm.renderer;
		var rt:Dynamic = (cast pixi.core.textures.RenderTexture : Dynamic).create({width: 64, height: 64});
		for (f in ([new BlurFilter(8, 8), new GlowFilter(0x8080FF, 1, 32, 32, 2), new GlowFilter(COL_BLUE, 0.3, 8, 8)] : Array<BitmapFilter>)) {
			var holder = new pixi.core.display.Container();
			var s = new pixi.core.sprites.Sprite(pixi.core.textures.Texture.WHITE);
			s.x = s.y = 28;
			s.width = s.height = 8;
			s.filters = [f.toPixi()];
			holder.addChild(s);
			renderer.render(holder, {renderTexture: rt, clear: true});
			holder.destroy({children: true});
		}
		rt.destroy(true);
		for (s in sheets)
			renderer.texture.bind(s.baseTexture);
	}

	#if debug
	// state compared between a game and its replay (test harness)
	public function debugState():Dynamic {
		var s = level.debugState();
		s.frame = frameCount;
		s.score = score();
		return s;
	}

	// (test bots) what the bot sees, in pixels of the screen
	public function botState():Dynamic {
		var p = level.player;
		var ox = level.container.x, oy = level.container.y;
		var map = level.road.getBD();
		// the road (its two edges) at the height of the car and 160 px further
		function edges(y:Float):Array<Int> {
			var row = MathEx.clampi(Std.int(y / TILE_SIZE), 0, map.height - 1);
			var l = -1, r = -1;
			for (x in 0...map.width)
				if (map.getPixel(x, row) & 0xFF0000 == 0) {
					if (l < 0)
						l = x;
					r = x;
				}
			return [Std.int(l * TILE_SIZE + ox), Std.int((r + 1) * TILE_SIZE + ox)];
		}
		return {
			over: over || level.gameIsOver,
			frame: frameCount,
			x: Std.int(p.center.x + ox),
			y: Std.int(p.center.y + oy),
			health: p.health,
			overdrive: p.overdrive,
			od: p.isOD,
			speed: SPEED,
			level: level.level,
			road: edges(p.y),
			ahead: edges(p.y - 160),
			things: [
				for (e in @:privateAccess level.entities)
					if (e.colliding || Std.isOfType(e, Shooter)) {
						k: Type.enumConstructor(e.type),
						x: Std.int(e.center.x + ox),
						y: Std.int(e.center.y + oy),
						w: e.w,
						h: e.h,
						vy: e.dy
					}
			],
		};
	}

	// (test modes of the harness) something put on the road, `dx` px on the right of the middle of the screen, `y` px under its top
	public function testSpawn(kind:String, dx:Float = 0, y:Float = -100, version:Int = -1) {
		var e:overdrive.entities.Entity = switch (kind) {
			case "armor": new Bonus(OArmor);
			case "overdrive": new Bonus(OOverdrive);
			case "oil": new Oil();
			case "mine": new Drop();
			case "rail": new Rail(12);
			case "shooter": new Shooter(7, false);
			case "movingShooter": new Shooter(1, true);
			case "dropper": new Dropper(8);
			case "rapidDropper": new Dropper(8, true);
			default: new Obstacle(Type.createEnum(ObjectType, kind));
		}
		if (version >= 0)
			@:privateAccess e.version = version;
		e.x = WID / 2 + dx - level.container.x;
		e.y = y - level.container.y;
		if (Std.isOfType(e, Obstacle))
			(cast e : Obstacle).setOrigin(e.x);
		if (Std.isOfType(e, Shooter))
			@:privateAccess level.allowedShooters = 1;
		level.spawnEntity(e, false);
	}

	public function testLevel(n:Int) {
		@:privateAccess {
			level.level = n;
			level.nextScore = Data.levelScore(n);
		}
		setRatio(1 + 0.03 * n / 2);
		for (i in 0...Std.int(n / 2))
			level.road.upDifficulty();
	}

	// (only what is drawn from now on)
	public function testLand(l:String) {
		RoadEngine.land = l;
		for (i in 1...41)
			RoadEngine.drawGround(level.road.getBD(), level.roadBD, 40 - i);
	}

	// nothing comes from the road any more
	public function testEmpty() {
		@:privateAccess {
			level.nextScore = 0x3FFFFFFF;
			for (s in level.road.slices)
				for (x in 1...s.bd.width)
					s.bd.setPixel(x, s.bd.height - 1, s.bd.getPixel(x, 0));
			level.road.getBD(true);
		}
	}

	public function testInvincible() {
		level.player.health = 2;
	}

	public function testOverdrive() {
		level.player.overdrive = Player.MAXIMUM_OVERDRIVE;
	}

	public function testDashboard(f:String, frame:Int) {
		var d:Dynamic = @:privateAccess level.dashboard;
		untyped d[f].goto(frame);
	}
	#end
}
