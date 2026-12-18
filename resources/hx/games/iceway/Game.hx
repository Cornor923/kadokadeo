package iceway;

import haxe.io.UInt16Array;
import common_haxe_avm1.display.ASprite;
import iceway.Entity.EntityKind;
import iceway.PathGenerator.LevelPath;

using iceway.GridCellTools;
using iceway.GridTools;

// Iceway (Arkadeo, Motion Twin, 600 x 480 at 30 frames/s, shown 600 x 460 like on Arkadeo), its League: the girl slides
// on the ice until something stops her; she must reach her little brother, then take him home (he follows her) before the
// end of the time. Every level done gives points (more with the time left), a bonus without reset, a bonus for the
// shortest path, and 10 s; the levels get longer. The code is the original Game (Haxe 2, AS3) on the AS3 display list of the
// lib (arkadeo); this class is also the game KadoKadeo creates, steps and records (the arrows, Enter, the mouse and its
// left button) instead of the Arkadeo loader (AKApi).
//
// What changes from the original, and why:
//  - the LvUP campaign (GM_PROGRESSION: 3 levels of a difficulty given by the campaign, setProgression) and the in-game
//    prizes of Arkadeo (getInGamePrizeTokens: popKdo, grabToken, gfx.Kado) are not ported: the League has neither;
//    AKApi.getLevel() of the League is 1 (a board of 10 x 10, the tutorial of the first level);
//  - the inputs: the arrows and Enter (AKApi.isDown / isToggled) polled at each frame of the game; the mouse and its left
//    button polled at each step of KadoKadeo and recorded: the squares of the path under the mouse are shown in a replay too
//    (the original: only in a live game), the CLICKs of the original are made again from the recorded button (the reset
//    button, a square of a path, the bubbles), their AKApi events played in the next frame of the game like the original's;
//    a square of a path is clicked by the button released over it (a finger shows the path where it touches the ice, and
//    lifted moves the girl there), the reset button by the button pressed and released over it like Flash;
//    AKApi.isClicked (a click skips the screens between the levels): the button pressed in the game;
//  - the intro of the first level waits for a click (the choice of the player of the port: the original went on after 10 s);
//    a key (the arrows, ZQSD, Enter, Space) skips the screens like a click (asked by the player of the port: the original
//    only took a click);
//  - the random: the seed of the game (AKApi.getSeed) is drawn from the seed of KadoKadeo, the mt.Rand of the original
//    (the levels and the pictures of their decor) is kept on it; the effects (the snow, the dust) on the random of the
//    effects (Seed.*Vfx);
//  - no low quality (AKApi.getPerf): the snow of a fast machine (getPerf 0.8, the value of the Arkadeo HTML5 port);
//  - the reflections of the characters and of the trees (Reflection: a BitmapData of the clip drawn at every update under a
//    gradient mask) are drawn by the asset pipeline, one picture per frame; the debug code of the original (traces,
//    standalone) is not ported;
//  - kept from the Arkadeo HTML5 port (comments "(Arkadeo HTML5 port)" in the code): one path shown (to the square under
//    the mouse, none over the character), no "oups" when the girl reaches her brother, the reflection of the girl over the
//    others, the generation of a level 3 frames after the screen that hides it.
@:expose('GameIceWay')
class Game extends Sprite implements kado.GameInterface {
	public static inline var DM_REFLECT = 0;
	public static inline var DM_BACKGROUND = 1;
	public static inline var DM_GROUND = 2;
	public static inline var DM_GAME = 3;
	public static inline var DM_FX = 4;
	public static inline var DM_UI = 5;

	public static inline var AK_EVENT_RESET_LEVEL = 0;
	public static inline var AK_EVENT_MOVE_DIR = 1;

	// ZQSD / WASD are the arrows; a finger on a touch screen is the mouse
	public static var KEY_ALIASES = KeyboardManager.ALIASES_MOVE;

	public static var me:Game;

	// (AKApi.const: the protected numbers of Arkadeo)
	public static var GAME_TIMER_SECOND = 30;
	public static var GAME_PROGRESSION_TIMER = 120 * GAME_TIMER_SECOND;
	public static var GAME_LEAGUE_TIMER = 60 * GAME_TIMER_SECOND;
	static var LEAGUE_SECOND_INC = 10;
	public static var GAME_MAX_TIMER = 200 * GAME_TIMER_SECOND;
	public static var GAME_LEVEL_POINTS = 1000;
	public static var GAME_BONUS_NO_RESET = 300;
	public static var GAME_BONUS_BEST_PATH = 500;

	// AKApi.getLevel() of the League (the choice of the player of the port: a board of 10 x 10)
	static inline var AK_LEVEL = 1;

	public var delayer:mt.deepnight.Delayer;
	public var dm(default, null):DepthManager;
	public var rand(default, null):mt.Rand;
	public var player:InteractiveEntity;
	public var boy:Entity;
	public var grid:Grid<GridCell>;
	public var step:GameStep;
	public var boyFound:Bool;
	public var gameLevel:Int;
	public var reflectsToUpdate:List<Reflection>;
	public var control:Control;
	public var allEntities(default, null):Array<Entity>;
	public var intEntities(default, null):Array<InteractiveEntity>;
	public var tiles(default, null):iceway.anim.TilesManager;

	var timer:Int;
	var mcTimer:iceway.gfx.Timer;
	var frame:Int = 0;

	public var gameContainer:Sprite;
	public var container:Sprite;

	var counter:Int;
	var resetCount:Int;
	var started:Bool;
	var _cinematic:mt.deepnight.Cinematic;
	var _path:LevelPath;
	var fxManager:mt.fx.Manager;
	var transition:Null<iceway.seq.Transition>;
	var button:iceway.gfx.Button2;

	public var levelInfos(default, null):{
		_score:Int,
		_bonusPerfect:Int,
		_bonusReset:Int,
		_nextLevel:Int
	};

	// ---------------------------------------------------------------- KadoKadeo
	public static inline var FPS = 30;
	static inline var STEPS_PER_SECOND = 32;
	// the game area of Arkadeo (the 480 px of the stage shown from the top, 460: the bar of KadoKadeo under it)
	public static inline var AREA_H = 460;

	public var isReplay(default, null):Bool;
	public var frameCount(default, null):Int;
	public var over(default, null):Bool;

	var frameAcc:Int;
	var gameRoot:ASprite;
	var gameMask:pixi.core.graphics.Graphics;
	var onPointerDown:Dynamic->Void;
	// the AKApi event queue
	var events:Array<Int>;
	// the left button: its state at the last step, pressed in the game since then (isClicked), pressed in the game and not
	// released yet, pressed over the reset button
	var mouseWas:Bool;
	var clicked:Bool;
	var pressedIn:Bool;
	var pressedButton:Bool;
	var lastMx:Float;
	var lastMy:Float;
	// Enter at the last frame of the game (isToggled)
	var enterWas:Bool;
	// the keys down at the last frame of the game (isSkipped: one pressed since then)
	var keysWas:Int;

	public function new(mc:ASprite, ?isReplay:Bool = false) {
		super();
		this.isReplay = isReplay;

		var keys = new UInt16Array(SKIP_KEYS.length);
		for (i in 0...SKIP_KEYS.length)
			keys[i] = SKIP_KEYS[i];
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
		frameAcc = FPS;
		frameCount = 0;
		over = false;
		events = [];
		// (a button held when the game starts is not a press of the game)
		mouseWas = true;
		clicked = false;
		pressedIn = false;
		pressedButton = false;
		lastMx = lastMy = -1;
		enterWas = true;
		keysWas = -1;

		// pixel art: the sheet drawn without smoothing
		for (s in findSheets())
			s.baseTexture.scaleMode = 0;
		Tex.init("/iceway");
		Clip.init(Data.clips);
		TextField.init(Data.fonts);

		gameRoot = mc;
		mc.addChild(node);
		// the game area of Arkadeo (600 x 460): what goes out of it is not drawn (under the bar of KadoKadeo)
		gameMask = new pixi.core.graphics.Graphics();
		gameMask.beginFill(0xFFFFFF);
		gameMask.drawRect(0, 0, Lib.STAGE_WIDTH, AREA_H);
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

		allEntities = [];
		intEntities = [];
		reflectsToUpdate = new List();
		started = false;
		gameLevel = 0;
		levelInfos = cast {};
		fxManager = new mt.fx.Manager();
		delayer = new mt.deepnight.Delayer();
		//
		// (AKApi.getSeed: a seed of KadoKadeo)
		rand = new mt.Rand(Seed.random(0x3FFFFFFF));
		//
		tiles = new iceway.anim.TilesManager();
		//
		container = new Sprite();
		gameContainer = new Sprite();
		dm = new DepthManager(gameContainer);
		container.addChild(gameContainer);
		//
		button = new iceway.gfx.Button2();
		button.x = Lib.STAGE_WIDTH / 2 - button.bwidth / 2;
		button.y = Lib.STAGE_HEIGHT - 2 * button.bheight + 30;
		container.addChild(button);
		//
		mcTimer = new iceway.gfx.Timer();
		mcTimer.y = button.y + button.bheight - iceway.gfx.Timer.HEIGHT + 3;
		mcTimer.x = button.x + iceway.gfx.Timer.WIDTH - 20;
		container.addChild(mcTimer);
		//
		control = new Control(this);
		control.init();
		//
		addChild(container);

		setStep(STransition);

		warmShaders();
		Flash.display(this, 1);
	}

	// rand.random of the original (the generators take it as a function)
	public function random(n:Int):Int {
		return rand.random(n);
	}

	public function getLevel() {
		// (GM_LEAGUE)
		return MLib.clamp(gameLevel * 5, 5, 35);
	}

	function initGame() {
		var offsetY = 30;
		if (AK_LEVEL == 1) {
			Lib.setGridSize(10, 10);
			gameContainer.x = .5 * (Lib.STAGE_WIDTH - Lib.WIDTH);
			gameContainer.y = 2 * offsetY;
		} else if (AK_LEVEL <= 3) {
			Lib.setGridSize(12, 10);
			gameContainer.x = .5 * (Lib.STAGE_WIDTH - Lib.WIDTH);
			gameContainer.y = 2 * offsetY;
		} else if (getLevel() < 10) {
			Lib.setGridSize(14, 10);
			gameContainer.x = .5 * (Lib.STAGE_WIDTH - Lib.WIDTH);
			gameContainer.y = 2 * offsetY;
		} else {
			Lib.setGridSize(16, 12);
			gameContainer.x = .5 * (Lib.STAGE_WIDTH - Lib.WIDTH);
			gameContainer.y = offsetY;
		}
		//
		setStep(SProcessing);
		//
		Skinner.drawBackground();
		Skinner.drawGrid();
		Fx.initSnow();
	}

	function generateLevel() {
		cleanLevel();
		// (GM_LEAGUE)
		var level = getLevel();
		var error = if (level > 15) Std.int(0.1 * level) else 0;
		initLevel(level, error);
	}

	function cleanLevel() {
		for (e in allEntities)
			e.dispose();
		allEntities = [];
		intEntities = [];
		//
		if (grid != null)
			grid.iter(function(cell:GridCell) cell.dispose());
	}

	function cleanGame() {
		PopupManager.get().free();
		Particle.clearAll();
		//
		if (dm != null)
			dm.destroy();
		// (the flakes of the snow destroyed: their timelines stop)
		MovieClip.all = [];
		//
		for (e in allEntities)
			e.dispose();
		allEntities = [];
		intEntities = [];
		//
		if (grid != null)
			grid.iter(function(cell:GridCell) cell.dispose());
	}

	public function setStep(step:GameStep) {
		this.step = step;
		switch (step) {
			case SInitGame:
				if (!started) {
					// (GM_LEAGUE)
					timer = GAME_LEAGUE_TIMER;
				}
				cleanGame();
				initGame();

			case SProcessing:
				generateLevel();

			case SLevelInit:
				PopupManager.get().free();
				control.reset();
				control.lock();
				counter = 0;
				resetCount = 0;
				boyFound = false;
				if (AK_LEVEL < 4 && gameLevel == 0) {
					_cinematic = new mt.deepnight.Cinematic();
					_cinematic.create({
						end("onInteractive");
						if (gameLevel == 0)
							player.talk(Lang.TutoStep_1) > 3000;
						if (gameLevel == 0)
							player.talk(Lang.TutoStep_2) > 3000;
						if (gameLevel == 0)
							this.boy.talk(Lang.BoyCry) > 3000;
						end("foundHome");
						if (gameLevel == 0)
							player.talk(Lang.Home);
					});
				}

				started = true;
				if (transition != null)
					transition.levelInit();
				else
					setStep(SInteractive);

			case SInteractive:
				if (_cinematic != null)
					_cinematic.signal("onInteractive");
				// (the original unlocked the controls only in a live game: they are the recorded mouse here)
				control.unlock();

			case SAnim:
				if (control.selectedEntity == player)
					counter++;
				control.lock();
				control.selectedEntity.hideArrows();
				iceway.gfx.Selection.cleanAll();

			case STransition:
				transition = new iceway.seq.Transition();
				transition.onHidden = Game.me.setStep.bind(SInitGame);
				transition.onFinish = Game.me.setStep.bind(SInteractive);
				transition.init();

			case SGameOver:
				if (_cinematic != null)
					_cinematic.skip();
				// (GM_LEAGUE)
				if (timer > 0) {
					player.gfx.libGroup = "win";
					player.gfx.setFrame(0);
					boy.gfx.libGroup = "down";
					boy.gfx.setFrame(0);
					//
					gameLevel++;
					// score basé sur le temps
					levelInfos._score = Std.int(gameLevel * (timer + GAME_LEVEL_POINTS));
					// Bonus si pas de reset !
					if (resetCount == 0)
						levelInfos._bonusReset = gameLevel * GAME_BONUS_NO_RESET;
					else
						levelInfos._bonusReset = 0;
					// bonus de chemin parfait !
					if (MLib.iabs(counter - _path.length) == 0)
						levelInfos._bonusPerfect = gameLevel * GAME_BONUS_BEST_PATH;
					else
						levelInfos._bonusPerfect = 0;
					//
					levelInfos._nextLevel = getLevel();
					//
					addScore(levelInfos._score);
					addScore(levelInfos._bonusReset);
					addScore(levelInfos._bonusPerfect);
					//
					timer = timer + (LEAGUE_SECOND_INC * GAME_TIMER_SECOND);
					//
					setStep(STransition);
				} else {
					gameOver();
					setStep(SFinish);
				}
			case SFinish: // nothing....
		}
	}

	function popHelper(helpCell:GridCell) {
		var e = new InteractiveEntity(EntityKind.EK_Dog, tiles.dogTiles.getSprite("down"), helpCell);
		var r = new Reflection(e.gfx, 0.35, 150, 0, -13);
		r.x = e.gfx.x;
		r.y = e.gfx.y;
		dm.add(r, DM_REFLECT);
		reflectsToUpdate.add(r);
		//
		allEntities.push(e);
		intEntities.push(e);
		//
		e.sync();
		dm.add(e.gfx, DM_GAME);
	}

	public function onMoveEnd(entity:Entity) {
		if (this.step == SGameOver)
			return;
		if (_cinematic != null) {
			_cinematic.signal("moveEnd");
		}

		if (player == entity && player.cell.flags.has(Boy) && !boyFound) {
			boyFound = true;
			player.follower = boy;
			if (_cinematic != null)
				_cinematic.signal("foundBrother");
			player.talk(Lang.GirlFoundBrother, 3);
		}

		if (player == entity && boyFound && player.cell.flags.has(Home)) {
			if (_cinematic != null)
				_cinematic.signal("foundHome");
		} else if (boy == entity && boyFound && boy.cell.flags.has(Home)) {
			setStep(SGameOver);
		} else {
			setStep(SInteractive);
		}
	}

	// the update of the original Game (one frame at 30 frames/s, update(render = true))
	public function updateGame() {
		var timeUpdate = true;
		if (transition != null && !transition.dead)
			timeUpdate = false;
		switch (step) {
			case SProcessing:
				generateLevel();
			case SInteractive:
				control.update();
				if (KeyboardManager.isDown(KeyboardManager.LEFT)) {
					control.useKeyboard = true;
					move(control.selectedEntity, MLeft);
				} else if (KeyboardManager.isDown(KeyboardManager.RIGHT)) {
					control.useKeyboard = true;
					move(control.selectedEntity, MRight);
				} else if (KeyboardManager.isDown(KeyboardManager.UP)) {
					control.useKeyboard = true;
					move(control.selectedEntity, MUp);
				} else if (KeyboardManager.isDown(KeyboardManager.DOWN)) {
					control.useKeyboard = true;
					move(control.selectedEntity, MDown);
				} else if (isToggled(KeyboardManager.ENTER)) {
					emitEvent(AK_EVENT_RESET_LEVEL);
				}
			case STransition:
				timeUpdate = false;
			case SAnim, SGameOver, SInitGame, SLevelInit, SFinish:
		}
		//
		var e = getEvent();
		if (e != null) {
			switch (e) {
				case AK_EVENT_RESET_LEVEL:
					{
						resetLevel();
					}
				case AK_EVENT_MOVE_DIR:
					{
						var entity = allEntities[getEvent()];
						move(cast entity, Lib.MOVES_DIRS[getEvent()]);
					}
			}
		}
		//
		fxManager.update();
		delayer.update();
		if (_cinematic != null)
			_cinematic.update();
		//
		// (the wind of the snow: an effect)
		Particle.WINDX = Fx.windForce * Math.cos(frame * 0.001);
		//
		PopupManager.get().syncAll();
		DSprite.updateAll(1.0);
		Particle.update(1.0);
		for (r in reflectsToUpdate) {
			r.visible = r.mcRef.visible;
			r.x = r.mcRef.x;
			r.y = r.mcRef.y;
			r.scaleX = r.mcRef.scaleX;
			r.update();
		}
		// (Arkadeo HTML5 port) the reflection of the girl over the others of its plane (her brother's on the same square)
		if (player != null && player.gfx != null)
			for (r in reflectsToUpdate)
				if (r.mcRef == player.gfx)
					dm.over(r);
		dm.ysort(DM_GAME);
		//
		if (started && timeUpdate) {
			for (e in allEntities) {
				e.update();
			}

			timer--;
			mcTimer._text.text = Std.int(timer / GAME_TIMER_SECOND) + "s";
			if (timer % GAME_TIMER_SECOND == 0) // update display
			{
				Fx.windForce += 0.06;
				Particle.WINDY += 0.1;
			}

			if (timer == 0) {
				setStep(SGameOver);
				return;
			}
			frame++;
		}
	}

	public function move(entity:InteractiveEntity, dir:MoveDir) {
		if (grid.isValidMove(entity.cell, dir, true) == false)
			return;
		var dest = grid.getEntityMoveTarget(entity.cell, dir);
		entity.move(dir, dest);
		setStep(SAnim);
	}

	function resetLevel() {
		resetCount++;
		if (boyFound) {
			player.follower.cell = player.follower.origin;
			player.cell = player.follower.cell;
			player.reset();
			if (player.follower != null)
				player.follower.reset();
			player.sync();
			if (player.follower != null)
				player.follower.sync();
		} else {
			player.cell = player.origin;
			player.reset();
			player.sync();
		}

		var h = getHelper();
		if (h != null) {
			h.cell = h.origin;
			h.reset();
			h.sync();
		}

		control.reset();
		control.unlock();
		control.giveEntityFocus(player);
		setStep(SInteractive);
	}

	function getHelper() {
		for (e in intEntities) {
			if (e.kind == EK_Dog) {
				return e;
			}
		}
		return null;
	}

	function initLevel(level:Int, error:Int = 0) {
		PathGenerator.grid = grid = LevelGenerator.generate(level, (level <= 7) ? true : false);
		_path = PathGenerator.computePath(level, error);

		if (_path == null) {
			grid.iter(function(c) c.dispose());
			grid = null;
			return;
		}
		// GIRL
		player = new InteractiveEntity(EntityKind.EK_Girl, tiles.girlTiles.getSprite("down"), _path.girl);
		player.speed = 8;
		var r = new Reflection(player.gfx, 0.35, 150, 0, -24);
		r.x = player.gfx.x;
		r.y = player.gfx.y;
		dm.add(r, DM_REFLECT);
		reflectsToUpdate.add(r);
		//
		allEntities.push(player);
		intEntities.push(player);
		// BOY
		boy = new Entity(EntityKind.EK_Boy, Game.me.tiles.boyTiles.getSpriteAnimated("cry", "cry_anim"), _path.boy);
		boy.cell.flags.set(Boy);
		boy.speed = player.speed - 1;
		allEntities.push(boy);
		var r = new Reflection(boy.gfx, 0.35, 150, 0, -22);
		r.x = boy.gfx.x;
		r.y = boy.gfx.y;
		dm.add(r, DM_REFLECT);
		reflectsToUpdate.add(r);
		//
		_path.girl.flags = haxe.EnumFlags.ofInt(0);
		_path.girl.flags.set(Girl);
		_path.boy.flags = haxe.EnumFlags.ofInt(0);
		_path.boy.flags.set(Boy);
		// HOME
		var home = _path.home;
		home.flags.set(Home);
		Skinner.skinLevel();
		//
		if (_path.helpers.length > 0) {
			for (h in _path.helpers) {
				popHelper(h);
			}
		}
		//
		for (e in allEntities) {
			e.sync();
			dm.add(e.gfx, DM_GAME);
		}
		// (the in-game prizes of Arkadeo: popKdo, none in KadoKadeo)
		//
		dm.ysort(DM_GROUND);
		dm.ysort(DM_GAME);
		//
		setStep(SLevelInit);
	}

	// ---------------------------------------------------------------- AKApi
	public inline function emitEvent(e:Int) {
		events.push(e);
	}

	public inline function getEvent():Null<Int> {
		return events.length > 0 ? events.shift() : null;
	}

	// AKApi.isToggled: pressed since the last frame of the game
	function isToggled(k:Int):Bool {
		return KeyboardManager.isDown(k) && !enterWas;
	}

	// AKApi.isClicked(Game.me): the button pressed in the game since the last frame
	public inline function isClicked():Bool {
		return clicked;
	}

	// the keys of the game (the arrows and Enter of the original, Space to skip a screen): the keys recorded
	static var SKIP_KEYS = [
		KeyboardManager.LEFT,
		KeyboardManager.RIGHT,
		KeyboardManager.UP,
		KeyboardManager.DOWN,
		KeyboardManager.ENTER,
		KeyboardManager.SPACE
	];

	static function keysDown():Int {
		var m = 0;
		for (i in 0...SKIP_KEYS.length)
			if (KeyboardManager.isDown(SKIP_KEYS[i]))
				m |= 1 << i;
		return m;
	}

	// a screen between the levels skipped: a click (AKApi.isClicked), or a key pressed since the last frame (asked by the
	// player of the port)
	public function isSkipped():Bool {
		return clicked || (keysDown() & ~keysWas) != 0;
	}

	public function addScore(v:Int) {
		if (over)
			return;
		KadoKadeoManager.kkm.addScore(v);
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

	// the mouse in the game area (canvas pixels: the game is drawn from (0, 0) of the canvas, one canvas pixel per Flash pixel;
	// the replay records it >= 0)
	public static inline function canvasMouseX():Float return Math.max(0, MouseManager.getX());

	public static inline function canvasMouseY():Float return Math.max(0, MouseManager.getY());

	// mc.mouseX / mouseY of the root of the level
	public inline function mouseX():Float return canvasMouseX() - gameContainer.x;

	public inline function mouseY():Float return canvasMouseY() - gameContainer.y;

	// the trigonometry that decides something, rounded to 1/65536 (the last bits of Math.cos may differ between browsers)
	public static inline function q(v:Float):Float return Math.round(v * 65536) / 65536;

	// the mouse events of the original, from the left button polled at each step: a press in the game (isClicked), the CLICK
	// of what is under the release (the reset button pressed and released over it, a bubble, a square of a path), the
	// MOUSE_OVER of a bubble (hidden), the over state of the reset button
	function pollInputs() {
		var down = MouseManager.isButtonDown(MouseManager.BUTTON_LEFT);
		var mx = canvasMouseX(), my = canvasMouseY();
		var inside = mx < Lib.STAGE_WIDTH && my < AREA_H;
		var reachable = inside && containerAt(mx, my);
		if (down && !mouseWas && inside) {
			clicked = true;
			pressedIn = true;
			pressedButton = reachable && button.hitTest(mx - container.x, my - container.y);
		}
		if (!down && mouseWas) {
			if (pressedIn && reachable)
				click(mx, my);
			pressedIn = false;
			pressedButton = false;
		}
		mouseWas = down;
		var moved = mx != lastMx || my != lastMy;
		lastMx = mx;
		lastMy = my;
		if (moved && reachable) {
			var p = PopupManager.get().hitAt(mx - container.x - gameContainer.x, my - container.y - gameContainer.y);
			if (p != null)
				p.hide();
		}
		button.setOver(reachable && button.hitTest(mx - container.x, my - container.y));
	}

	// what can be clicked is in the container of the game: not under the screens of a transition, in the circle that shows it
	function containerAt(mx:Float, my:Float):Bool {
		if (transition != null && transition.covers())
			return false;
		var c = iceway.seq.CircleTransition.current;
		return c == null || c.shows(mx, my);
	}

	function click(mx:Float, my:Float) {
		// (the reset button is over the level)
		if (pressedButton && button.hitTest(mx - container.x, my - container.y)) {
			emitEvent(AK_EVENT_RESET_LEVEL);
			return;
		}
		var lx = mx - container.x - gameContainer.x, ly = my - container.y - gameContainer.y;
		var p = PopupManager.get().hitAt(lx, ly);
		if (p != null) {
			p.hide();
			return;
		}
		var cb = iceway.gfx.Selection.hitAt(lx, ly);
		if (cb != null)
			cb();
	}

	// ---------------------------------------------------------------- KadoKadeo step: 15 frames of the game every 16 steps
	// Shown 30/32 of a frame behind the last frame of the game (see arkadeo.Flash), ASprite interpolating between two steps
	public function update(delta:Float) {
		pollInputs();
		frameAcc += FPS;
		while (frameAcc >= STEPS_PER_SECOND) {
			frameAcc -= STEPS_PER_SECOND;
			Flash.frameStart(this);
			MovieClip.tickAll();
			updateGame();
			Clip.runPending();
			clicked = false;
			enterWas = KeyboardManager.isDown(KeyboardManager.ENTER);
			keysWas = keysDown();
			frameCount++;
			Flash.frameEnd(this);
		}
		Flash.display(this, (frameAcc + STEPS_PER_SECOND - FPS) / STEPS_PER_SECOND);
	}

	public function destroy():Void {
		if (onPointerDown != null) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null)
				canvas.removeEventListener("pointerdown", onPointerDown);
			onPointerDown = null;
		}
		Particle.clearAll();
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
		// the display: the positions of the original in twips, the pictures at whole pixels when they move (pixel art), the
		// RenderTextures of the snapshots without smoothing, the lines of the texts broken like Flash
		Flash.reset();
		Flash.roundMoving = true;
		BitmapData.gpuScaleMode = 0;
		TextField.wrapWords = true;
		mt.fx.Fx.DEFAULT_MANAGER = null;
		Lib.reset();
		Entity.resetStatics();
		Fx.reset();
		PopupManager.reset();
		iceway.gfx.Selection.reset();
		iceway.seq.CircleTransition.current = null;
		DSprite.ALL = new List();
		Particle.ALL = [];
		Particle.DEFAULT_SNAP_PIXELS = true;
		Particle.DEFAULT_BOUNDS = null;
		Particle.WINDX = 0;
		Particle.WINDY = 0;
		me = null;
	}

	// the sheets of this game in the loader of KadoKadeo (the frame names of another game cannot collide)
	static function findSheets():Array<Dynamic> {
		var sheets = [];
		var res = untyped PIXI.Loader.shared.resources;
		for (k in Reflect.fields(res)) {
			var r = Reflect.field(res, k);
			var url:String = r.url != null ? r.url : k;
			if (r.spritesheet != null && url.indexOf("/iceway") >= 0)
				sheets.push(r.spritesheet);
		}
		return sheets;
	}

	// the first use of a filter compiles its shader (a frozen frame of 10 to 80 ms): the glow of the girl is drawn once here;
	// the sheet is uploaded to the GPU now too, not at the first picture of the game
	function warmShaders() {
		var renderer:Dynamic = KadoKadeoManager.kkm.renderer;
		var filters:Array<Dynamic> = [];
		var flts:Array<BitmapFilter> = [new GlowFilter(0xF7BC0A, 0.5, 8, 8, 4, 1, false), new GlowFilter(0x44B9EB, 0.5, 8, 8, 4, 1, false)];
		for (f in flts) {
			var p = f.toPixi();
			if (p != null)
				filters.push(p);
		}
		var rt:Dynamic = (cast pixi.core.textures.RenderTexture : Dynamic).create({width: 32, height: 32});
		for (f in filters) {
			var holder = new pixi.core.display.Container();
			var s = new pixi.core.sprites.Sprite(pixi.core.textures.Texture.WHITE);
			s.x = s.y = 12;
			s.width = s.height = 8;
			s.filters = [f];
			holder.addChild(s);
			renderer.render(holder, {renderTexture: rt, clear: true});
			holder.destroy({children: true});
		}
		rt.destroy(true);
		for (s in findSheets())
			renderer.texture.bind(s.baseTexture);
	}

	#if debug
	// (test bots) what the bot sees: the board (collision flags, blocks), the characters, the step
	@:privateAccess
	public function botState():Dynamic {
		if (grid == null || player == null)
			return {step: Type.enumIndex(step), frame: frameCount, over: over};
		var cells = [];
		for (y in 0...grid.length)
			for (x in 0...grid[y].length) {
				var c = grid[y][x];
				cells.push(c.collisionFlags.toInt() | (c.flags.has(Block) ? 16 : 0) | (c.flags.has(Lake) ? 32 : 0) | (c.flags.has(Home) ? 64 : 0));
			}
		return {
			step: Type.enumIndex(step),
			frame: frameCount,
			over: over,
			w: Lib.GRID_WMAX,
			h: Lib.GRID_HMAX,
			ox: container.x + gameContainer.x,
			oy: container.y + gameContainer.y,
			cells: cells,
			girl: [player.cell.x, player.cell.y],
			boy: [boy.cell.x, boy.cell.y],
			home: [_path.home.x, _path.home.y],
			boyFound: boyFound,
			moving: player.isMoving || boy.isMoving,
			timer: timer,
			level: gameLevel,
			pathLength: _path.length,
			counter: counter,
			resets: resetCount,
			button: [button.x, button.y],
			transition: transition != null && !transition.dead,
		};
	}

	// (test harness) the fewest slides of the girl from a square to another with the moves of the game (GridCellTools.
	// getMoveTarget: the girl is the only interactive entity, nothing else stops her), null when there is no way
	static function testSlides(g:Grid<GridCell>, from:GridCell, to:GridCell):Null<Int> {
		var dist = new Map<Int, Int>();
		dist.set(from.id, 0);
		var q = [from];
		while (q.length > 0) {
			var c = q.shift();
			if (c == to)
				return dist.get(c.id);
			for (m in Lib.MOVES_DIRS) {
				var t = g.getMoveTarget(c, m);
				if (!dist.exists(t.id)) {
					dist.set(t.id, dist.get(c.id) + 1);
					q.push(t);
				}
			}
		}
		return null;
	}

	// (test harness) the level being played: can it be done (the slides to the brother, then home), and its board in text
	// (# block, ~ lake, borders of each square | _ , G girl, B boy, H home)
	public function testLevel():Dynamic {
		if (grid == null || _path == null)
			return null;
		var rows = [];
		for (y in 0...grid.length) {
			var r = "";
			for (x in 0...grid[y].length) {
				var c = grid[y][x];
				var ch = c == _path.girl ? "G" : c == _path.boy ? "B" : c == _path.home ? "H" : c.flags.has(Block) ? "#" : c.flags.has(Lake) ? "~" : ".";
				r += (c.collisionFlags.has(CLeft) ? "|" : " ") + ch + (c.collisionFlags.has(CBottom) ? "_" : " ") + (c.collisionFlags.has(CTop) ? "^" : " ")
					+ (c.collisionFlags.has(CRight) ? "|" : " ");
			}
			rows.push(r);
		}
		return {
			level: gameLevel,
			difficulty: getLevel(),
			length: _path.length,
			toBoy: testSlides(grid, _path.girl, _path.boy),
			toHome: testSlides(grid, _path.boy, _path.home),
			girl: [_path.girl.x, _path.girl.y],
			boy: [_path.boy.x, _path.boy.y],
			home: [_path.home.x, _path.home.y],
			rows: rows,
		};
	}

	// (test harness) the generator alone, on a random of its own: for each difficulty, the attempts of initLevel until a path
	// long enough (computePath not null), and the time they took
	public function testGenerate(gridW:Int, gridH:Int, seed:Int, levels:Array<Int>, maxTries:Int):Dynamic {
		var saved = rand;
		var savedGrid = grid;
		Lib.setGridSize(gridW, gridH);
		rand = new mt.Rand(seed);
		var out = [];
		for (level in levels) {
			var error = if (level > 15) Std.int(0.1 * level) else 0;
			var t0 = haxe.Timer.stamp();
			var tries = 0, found = -1, worst = 0.0, solvable:Null<Bool> = null, slides:Null<Int> = null;
			while (tries < maxTries) {
				tries++;
				var t1 = haxe.Timer.stamp();
				var g = PathGenerator.grid = LevelGenerator.generate(level, level <= 7);
				var p = PathGenerator.computePath(level, error);
				worst = Math.max(worst, haxe.Timer.stamp() - t1);
				if (p != null) {
					found = p.length;
					var a = testSlides(g, p.girl, p.boy), b = testSlides(g, p.boy, p.home);
					solvable = a != null && b != null;
					slides = solvable ? a + b : null;
					break;
				}
			}
			out.push({level: level, tries: tries, length: found, solvable: solvable, slides: slides, ms: Math.round((haxe.Timer.stamp() - t0) * 1000), worstMs: Math.round(worst * 1000)});
		}
		rand = saved;
		grid = savedGrid;
		PathGenerator.grid = grid;
		return out;
	}

	// state compared between a game and its replay (test harness)
	public function debugState():Dynamic {
		var h = 0;
		for (e in allEntities)
			h = (h * 31 + Math.round(e.gfx.x * 100) * 7 + Math.round(e.gfx.y * 100)) | 0;
		return {
			frame: frameCount,
			score: KadoKadeoManager.kkm.score.get(),
			level: gameLevel,
			timer: timer,
			step: Type.enumIndex(step),
			counter: counter,
			resets: resetCount,
			entities: h,
			seed: @:privateAccess rand.seed,
		};
	}
	#end
}
