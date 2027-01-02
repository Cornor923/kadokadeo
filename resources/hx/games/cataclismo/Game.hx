package cataclismo;

import haxe.io.UInt16Array;
import common_haxe_avm1.display.ASprite;
import mt.deepnight.Tweenie;

// Cataclismo (Arkadeo, Motion Twin, 600 x 460 at 40 frames/s), its League: 4 rings of 12 cells around a dial, turned with
// the mouse. 4 pieces of the same colour on a spoke make a line; a round asks for 2 to 6 lines at once before the end of
// its time (shorter and shorter), the lava comes in its last third. A line gives 10 points and up to 20 for the time left,
// a line more than asked 100, an emptied board 300. The code is the original (Haxe 2, AS3) on the AS3 display list of the
// lib (arkadeo); this class is the game KadoKadeo creates, steps and records (the mouse) instead of the Arkadeo loader
// (AKApi).
//
// What changes from the original, and why:
//  - the LvUP campaign (its levels, its tutorial, the arrows of fx.Pointer) and the in-game prizes of Arkadeo (pk0 ... pk3
//    in the pieces, freezing the time) are not ported: the League has neither;
//  - the clicks: the events MOUSE_DOWN / MOUSE_UP of the stage are the left button polled at each step of KadoKadeo and
//    played at the start of the next frame, at the exact position of the click (MouseManager.exactClicks; the original took
//    the one of its last frame, up to 25 ms before: a touch has none); a ring held is kept when the mouse goes out of the
//    game, and it is drawn under the mouse at each display (ui.Held);
//  - the rings under the mouse follow the pieces drawn (Level.RADIUS_0 ... 2), and the ring turned stays lit;
//  - a round never draws a board without the lines it asks for (LevelGenerator.generate, range);
//  - a click on a ring held by a stone shakes it and leaves the lines being made alone (the original stopped them);
//  - the elements that shake come back to their place (fx.Vibrate, Level.shake), and the board after a round;
//  - the random: Seed.random for the boards, Seed.randVfx for the effects;
//  - the 40 frames/s of the SWF on the 32 steps/s of KadoKadeo: 5 frames of the game every 4 steps, shown interpolated
//    (arkadeo.Flash);
//  - the pictures: the pieces, the lava in its glow, the numbers of the dial are drawn by the asset pipeline (no Cacheable,
//    no filter while playing, see ui).
@:expose('GameCataclismo')
class Game extends Sprite implements kado.GameInterface {
	public static inline var W = 600;
	public static inline var H = 460;

	public static var me:Game;

	#if debug
	// the test modes of the harness (modes/cataclismo.js): the first round, the longest time of a round, one move to make it
	public static var TEST = {level: 1, maxTime: 0, solved: false};
	#end

	public var tweener:Tweenie;

	var fxm:mt.fx.Manager;
	var level:Level;

	// ---------------------------------------------------------------- the port
	var gameRoot:ASprite;
	var gameMask:pixi.core.graphics.Graphics;
	var held:cataclismo.ui.Held;
	var isReplay:Bool;
	var frameAcc:Int;
	var frameCount:Int;
	var over:Bool;
	var pressed:Bool;
	var released:Bool;
	var cursor:String;
	var onPointerDown:Dynamic->Void;

	public function new(mc:ASprite, ?isReplay:Bool = false) {
		super();
		this.isReplay = isReplay;
		var buttons = new UInt16Array(1);
		buttons[0] = MouseManager.BUTTON_LEFT;
		KadoKadeoManager.kkm.replay.init({
			recordedKeys: new UInt16Array(0),
			recordInputs: true,
			recordEvents: false,
			recordMousePosition: true,
			recordedMouseButtons: buttons,
		});
		MouseManager.exactClicks = true;

		resetStatics();
		frameAcc = 0;
		frameCount = 0;
		over = false;
		pressed = false;
		released = false;
		cursor = "";
		Tex.init("/cataclismo");
		Clip.init(Data.clips);
		TextField.init(Data.fonts);

		gameRoot = mc;
		mc.addChild(node);
		// the game area of Arkadeo (600 x 460): what goes out of it is not drawn (under the bar of KadoKadeo)
		gameMask = new pixi.core.graphics.Graphics();
		gameMask.beginFill(0xFFFFFF);
		gameMask.drawRect(0, 0, W, H);
		gameMask.endFill();
		mc.addChild(gameMask);
		node.mask = gameMask;

		// the mouse stays with the game while the button is held (Flash kept it out of the stage)
		if (!isReplay) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null) {
				onPointerDown = function(e:Dynamic) {
					try {
						canvas.setPointerCapture(e.pointerId);
					} catch (_:Dynamic) {}
				};
				canvas.addEventListener("pointerdown", onPointerDown);
			}
		}

		// ---- the constructor of the original
		me = this;
		tweener = new Tweenie();
		fxm = new mt.fx.Manager();
		level = new Level();
		addChild(level);
		if (!isReplay) {
			held = new cataclismo.ui.Held(level);
			mc.addChild(held);
		}

		warmShaders();
		Flash.display(this, 1);
	}

	// one frame of the original (Game.update, called by the Arkadeo loader at each frame), the clicks before it
	function updateGame() {
		level.input(Math.max(0, MouseManager.getX()), Math.max(0, MouseManager.getY()), pressed, released);
		pressed = released = false;

		FTimer.update();
		level.update();
		fxm.update();
		tweener.update();
	}

	// ---------------------------------------------------------------- KadoKadeo step: 5 frames of the game every 4 steps
	public function update(delta:Float) {
		pollMouse();
		frameAcc += 5;
		while (frameAcc >= 4) {
			frameAcc -= 4;
			flashFrame();
		}
		Flash.display(this, frameAcc / 4);
	}

	// one Flash frame: the playheads advance, the game (enterFrame), then the frame scripts of the timelines
	function flashFrame() {
		Flash.frameStart(this);
		MovieClip.tickAll();
		updateGame();
		Clip.runPending();
		frameCount++;
		Flash.frameEnd(this);
		#if debug
		untyped js.Browser.window.__cataclismo = endState();
		#end
	}

	// the left button: pressed over the game (not over the bar of KadoKadeo), released anywhere
	function pollMouse() {
		var inside = MouseManager.getX() < W && MouseManager.getY() < H;
		if (MouseManager.isButtonJustPressed(MouseManager.BUTTON_LEFT) && inside)
			pressed = true;
		if (MouseManager.isButtonJustReleased(MouseManager.BUTTON_LEFT))
			released = true;
		showCursor(over ? "" : (level.isDragging ? "grabbing" : (inside ? "grab" : "")));
	}

	// the hand of the browser over the board (Mouse.cursor of the original)
	function showCursor(c:String) {
		if (isReplay || c == cursor)
			return;
		cursor = c;
		var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
		if (canvas != null && canvas.style != null)
			canvas.style.cursor = c;
	}

	#if debug
	// the state compared between a game and its replay (test bots)
	public function endState():Dynamic {
		return {
			frame: frameCount,
			score: KadoKadeoManager.kkm.score.get(),
			level: level.levelNum,
			objective: level.roundObjective,
			timer: level.roundTimer,
			duration: level.roundDuration,
			step: Std.string(level.step),
			drag: level.isDragging,
			cells: [for (ring in level.items) for (i in ring) i.type * 10 + i.color],
			over: over,
		};
	}
	#end

	// AKApi.addScore
	public function addScore(n:Int) {
		if (over)
			return;
		KadoKadeoManager.kkm.addScore(n);
	}

	// AKApi.gameOver
	public function endGame() {
		if (over)
			return;
		over = true;
		showCursor("");
		#if debug
		untyped js.Browser.window.__over = endState();
		#end
		KadoKadeoManager.kkm.gameOver({});
	}

	// the shaders of the filters used during the game, compiled now (a freeze of 10-80 ms otherwise)
	function warmShaders() {
		var renderer:Dynamic = KadoKadeoManager.kkm.renderer;
		var holder = new pixi.core.display.Container();
		var fl:Array<BitmapFilter> = [
			new GlowFilter(0, 1, 6, 6, 20),
			new ColorMatrixFilter(new mt.flash.ColorMatrix().matrix)
		];
		for (f in fl) {
			var d = new Shape();
			d.graphics.beginFill(0xFFFFFF);
			d.graphics.drawRect(0, 0, 8, 8);
			d.graphics.endFill();
			d.filters = [f];
			holder.addChild(d.node);
		}
		var rt:Dynamic = (cast pixi.core.textures.RenderTexture : Dynamic).create({width: 32, height: 32});
		renderer.render(holder, {renderTexture: rt, clear: true});
		holder.destroy({children: true});
		rt.destroy(true);
	}

	public function destroy():Void {
		showCursor("");
		if (onPointerDown != null) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null)
				canvas.removeEventListener("pointerdown", onPointerDown);
			onPointerDown = null;
		}
		over = true;
		resetStatics();
		node.mask = null;
		if (gameMask.parent != null)
			gameMask.parent.removeChild(gameMask);
		gameMask.destroy();
		if (held != null) {
			if (held.parent != null)
				held.parent.removeChild(held);
			held.destroy();
			held = null;
		}
		if (node.parent != null)
			node.parent.removeChild(node);
		node.destroy({children: true});
	}

	// statics of the game: one page plays several games and replays
	static function resetStatics() {
		Flash.reset();
		mt.fx.Fx.DEFAULT_MANAGER = null;
		FTimer.clear();
		cataclismo.ui.Label.reset();
		me = null;
	}
}
