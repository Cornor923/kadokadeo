package animoz;

import common_haxe_avm1.display.ASprite;
import haxe.io.UInt16Array;
import animoz.Square.SquareButton;

// Animoz (Arkadeo, Motion Twin, 600 x 460 at 30 frames/s), its League: animals on a board of 8 x 8. The player moves an
// animal along the free squares to another square; 4 animals of a kind in a line (3 pandas, frogs that touch each other)
// escape for 100 points and 100 more by animal beyond the 4th; then the animals of the queue jump on the board. Each
// animal has a power (the card at the bottom right shows it under the mouse). The game ends when the board is full
// without a combo. The code is the original Game (Haxe 2, AS3) on the AS3 display list of the lib (arkadeo); this class
// is also the game KadoKadeo creates, steps and records (the mouse) instead of the Arkadeo loader (AKApi).
//
// What changes from the original, and why:
//  - the LvUP campaign (its objectives, the choice of an animal: ChooseBallType, Exit, saveState) and the in-game prizes
//    of Arkadeo (PKPop, fx.PK) are not ported: the League has neither;
//  - the inputs: the buttons of the squares (MBut: CLICK, MOUSE_OVER, MOUSE_OUT) are found under the mouse at each step
//    of KadoKadeo (pollMouse): over and out are played at once, a CLICK is the left button pressed and released over
//    the same button, its event (AKApi.emitEvent) read by the next frame of the game; the mouse is recorded, so a replay
//    makes the same events and shows the same hovers and cards (the original made no button and no card in a replay);
//  - the random: the gameplay draws (Game.random, the shuffles, where an escape lands, the speed of an animal going
//    back: the next steps wait for them) are the gameplay random of KadoKadeo (Seed.random), the others (the particles,
//    the ambient animations) its random of the effects (Seed.randomVfx); getPerf 1, isLowQuality false;
//  - the sorts of the gameplay (the first fill, the escapes) are haxe.ds.ArraySort: the same order in every engine;
//  - mt.kiroukou's signals onSquareSelected / onMoveCancelled are lists of listeners played in the order they were
//    bound, a listener bound during a dispatch not called by it (the list was read by its index);
//  - the 30 frames/s of the SWF on the 32 steps/s of KadoKadeo: 15 frames of the game every 16 steps, shown interpolated
//    (arkadeo.Flash);
//  - the bitmaps of the original: gfx.Bg drawn once (Game.initBg) is a picture of the asset pipeline; the plasma (red at
//    25 % over the game, faded by 16 a frame: only the first 4 frames show it, nothing draws in it in the League) is a
//    red rectangle fading the same; the blood (stains drawn, MULTIPLY, faded after the last drop) stays a BitmapData;
//    the layer of the shadows (BlendMode.LAYER at 25 %) is drawn at 25 % through a colour matrix: the shadows that cross
//    do not darken each other.
@:expose('GameAnimoz')
class Game extends Sprite implements kado.GameInterface {
	public static inline var DP_BG = 0;
	public static inline var DP_BLOOD = 1;
	public static inline var DP_SHADE = 2;
	public static inline var DP_GROUND = 3;
	public static inline var DP_ENTS = 4;
	public static inline var DP_PLASMA = 5;
	public static inline var DP_ENTS_FLY = 6;
	public static inline var DP_FX = 7;
	public static inline var DP_FG = 8;
	public static inline var DP_INTER = 9;
	public static inline var DP_UI = 10;

	static inline var AK_EVENT_SQUARE_SELECTED = 0;
	static inline var AK_EVENT_MOVE_CANCELLED = 1;

	public static inline var XMAX = 8;
	public static inline var YMAX = 8;
	public static inline var CX = (Cs.WIDTH - (XMAX * Cs.SQ)) >> 1;
	public static inline var CY = (Cs.HEIGHT - (YMAX * Cs.SQ)) >> 1;

	public var gtimer:Int;
	public var bloodsafe:Int;
	public var turns:Int;
	public var forceZSort:Bool;

	public var shadeLayer:Sprite;

	public var squares:Array<Square>;
	public var balls:Array<animoz.ent.Ball>;
	public var ents:Array<Ent>;
	public var pool:Array<BallType>;

	public var queue:Queue;
	public var blood:BitmapData;
	public var rules:RoundRules;
	public var extraRound:Array<RoundRules>;

	public var fxm:mt.fx.Manager;
	public var dm:DepthManager;

	public static var me:Game;

	public var infosPanel:animoz.seq.ShowBallInfo;

	// ---------------------------------------------------------------- the port
	static inline var FPS = 30;
	static inline var STEPS_PER_SECOND = 32;

	var gameRoot:ASprite;
	var gameMask:pixi.core.graphics.Graphics;
	var isReplay:Bool;
	var frameAcc:Int;
	var frameCount:Int;
	var over:Bool;
	var onPointerDown:Dynamic->Void;
	// AKApi.emitEvent / getEvent
	var events:Array<Int>;
	// the signals onSquareSelected / onMoveCancelled
	var squareListeners:Array<Square->Void>;
	var cancelListeners:Array<Void->Void>;
	// the button under the mouse (its square) and the one the left button was pressed over
	var hovered:Null<Square>;
	var hoveredBut:Null<SquareButton>;
	var pressedBut:Null<SquareButton>;
	// the plasma: its alpha (0 to 255)
	var plasma:Shape;
	var plasmaAlpha:Int;
	var bloodBmp:Bitmap;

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

		resetStatics();
		// the animals, their pieces and the particles are made at (0, 0) and placed in the frame that made them
		Flash.snapFirstMove = true;
		frameAcc = FPS;
		frameCount = 0;
		over = false;
		events = [];
		squareListeners = [];
		cancelListeners = [];
		Tex.init("/animoz");
		Clip.init(Data.clips);
		TextField.init(Data.fonts);

		gameRoot = mc;
		mc.addChild(node);
		// the game area of Arkadeo (600 x 460): what goes out of it is not drawn (under the bar of KadoKadeo)
		gameMask = new pixi.core.graphics.Graphics();
		gameMask.beginFill(0xFFFFFF);
		gameMask.drawRect(0, 0, Cs.WIDTH, Cs.HEIGHT);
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

		fxm = new mt.fx.Manager();
		mt.fx.Fx.DEFAULT_MANAGER = fxm;
		dm = new DepthManager(this);
		gtimer = 0;
		bloodsafe = 0;
		forceZSort = false;

		turns = 0;
		balls = [];
		ents = [];
		initBg();
		initGrid();

		// SHADE (BlendMode.LAYER, alpha 0.25: the shadows drawn black, the layer at 25 % in one picture)
		shadeLayer = new Sprite();
		shadeLayer.filters = [new ColorMatrixFilter([1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0.25, 0])];
		dm.add(shadeLayer, DP_SHADE);

		// QUEUE
		queue = new Queue();
		dm.add(queue, DP_INTER);

		// PLASMA (new BMD(Cs.WIDTH, Cs.HEIGHT, true, 0x40FF0000))
		plasma = new Shape();
		plasma.graphics.beginFill(0xFF0000);
		plasma.graphics.drawRect(0, 0, Cs.WIDTH, Cs.HEIGHT);
		plasma.graphics.endFill();
		plasmaAlpha = 0x40;
		plasma.alpha = plasmaAlpha / 255;
		dm.add(plasma, DP_PLASMA);

		// BLOOD
		blood = new BitmapData(Cs.WIDTH, Cs.HEIGHT, true, 0);
		bloodBmp = new Bitmap(null, 1, blood);
		bloodBmp.blendMode = BlendMode.MULTIPLY;
		dm.add(bloodBmp, DP_BLOOD);

		// GM_LEAGUE: two animals with a power (not the hippo nor the cheetah) and one without
		var all = animoz.ent.Ball.DATA.copy();
		for (p in Cs.RUN_POOL)
			all.remove(p);
		for (p in Cs.DISABLED_POOL)
			all.remove(p);
		shuffle(all);
		pool = all.splice(0, 2);
		var run = Cs.RUN_POOL.copy();
		shuffle(run);
		pool.unshift(run[0]);

		new animoz.seq.Play();

		infosPanel = new animoz.seq.ShowBallInfo();
		infosPanel.hide();

		#if debug
		// the kinds of animals, for the test modes (harness/modes/animoz.js)
		untyped js.Browser.window.__animozTypes = animoz.ent.Ball.DATA;
		#end
		warmShaders();
		Flash.display(this, 1);
	}

	function initBg() {
		// gfx.Bg drawn in a bitmap (the asset pipeline: "bg"), gfx.Foreground at the bottom, above the animals
		var bg = new Sprite();
		bg.addChild(new Bitmap("bg"));
		dm.add(bg, DP_BG);

		var fg = new Bitmap("fg");
		dm.add(fg, DP_FG);
	}

	public function emitSquareSelectedEvent(square:Square) {
		if (square != null) {
			emitEvent(AK_EVENT_SQUARE_SELECTED);
			emitEvent(square.getId());
		}
	}

	public function emitMoveCancelEvent() {
		emitEvent(AK_EVENT_MOVE_CANCELLED);
	}

	// UPDATE
	function updateGame() {
		gtimer++;
		for (e in ents.copy())
			e.update();

		fxm.update();

		var e = getEvent();
		while (e != null) {
			switch (e) {
				case AK_EVENT_SQUARE_SELECTED:
					var squareId = getEvent();
					dispatchOnSquareSelected(squares[squareId]);
				case AK_EVENT_MOVE_CANCELLED:
					dispatchOnMoveCancelled();
				default:
					throw "Unknown event : " + e;
			}
			//
			e = getEvent();
		}

		updatePlasma();
	}

	function updatePlasma() {
		if (plasma != null) {
			plasmaAlpha -= 16;
			if (plasmaAlpha <= 0) {
				plasma.parent.removeChild(plasma);
				plasma = null;
			} else {
				plasma.alpha = plasmaAlpha / 255;
			}
		}

		if (bloodsafe-- < 0 && bloodsafe > -60) {
			blood.colorTransform(blood.rect, new ColorTransform(1, 1, 1, 1, 0, 0, 0, -5));
		}
	}

	// GRID
	function initGrid() {
		squares = [];
		for (x in 0...XMAX) {
			for (y in 0...YMAX) {
				var sq = new Square(x, y);
				squares.push(sq);
			}
		}

		for (sq in squares) {
			for (d in Cs.DIR) {
				var nx = sq.x + d[0];
				var ny = sq.y + d[1];
				var nsq = getSquare(nx, ny);
				sq.dnei.push(nsq);
				if (nsq != null)
					sq.nei.push(nsq);
			}
		}
	}

	public function getSquare(x:Int, y:Int) {
		if (!isIn(x, y))
			return null;
		return squares[x * YMAX + y];
	}

	inline public function isIn(x:Int, y:Int) {
		return x >= 0 && x < XMAX && y >= 0 && y < YMAX;
	}

	public function getPos(px:Float, py:Float) {
		return {
			x: CX + px * Cs.SQ,
			y: CY + py * Cs.SQ,
		}
	}

	public function getRandomFreeSquare() {
		var a = [];
		for (sq in squares) {
			if (sq.isFree()) {
				a.push(sq);
			}
		}

		return a[random(a.length)];
	}

	public function getRandomBall() {
		return balls[Seed.randomVfx(balls.length)];
	}

	public function buildGrid() {
		// GRID
		var grid:Array<Array<animoz.ent.Ball>> = [];
		for (x in 0...XMAX)
			grid[x] = [];
		for (b in balls)
			grid[b.square.x][b.square.y] = b;
		return grid;
	}

	// COMBOS
	var stack:Array<animoz.ent.Ball>;

	public function buildCombos() {
		stack = [];
		for (b in balls) {
			b.score = 0;
			b.combos = [];
		}

		// FROGS
		var frogs = [];
		for (b in balls) {
			if (b.type == FROG) {
				frogs.push(b);
			}
		}

		for (b in frogs) {
			if (b.score > 0)
				continue;
			var a = expandFrogs(b);
			if (a.length < Cs.COMBO_MINIMUM) {
				for (ball in a)
					ball.score = 0;
			} else {
				b.combos.push(a);
			}
		}
		// GRID
		var grid = buildGrid();
		// FUNC
		function check(x:Int, y:Int) {
			var ball = grid[x][y];
			if (ball == null || ball.type == FROG) {
				endStack();
				return;
			}

			if (stack.length > 0 && ball.type != stack[0].type) {
				endStack();
				stack.push(ball);
				return;
			}
			stack.push(ball);
		}
		// VERTICAL
		for (x in 0...XMAX) {
			for (y in 0...YMAX) {
				check(x, y);
			}
			endStack();
		}
		// HORIZONTAL
		for (y in 0...YMAX) {
			for (x in 0...XMAX)
				check(x, y);
			endStack();
		}
		// CHECK MULTI COMBO
		for (b in balls) {
			if (b.combos.length == 0)
				continue;
			// update score
			var multiplicator = 1;
			var total = 0;
			for (combo in b.combos) {
				total += combo.length;
				for (ball in combo) {
					if (ball.square.bonus != null && ball.square.bonus.type == animoz.fx.Bonus.BONUS_POINTS_MULT) {
						multiplicator++;
					}
				}
			}
			total -= Cs.COMBO_MINIMUM;
			//
			if (b.type == ELEPHANT)
				multiplicator++;
			else if (b.type == PANDA)
				total++;
			//
			var score = multiplicator * (Cs.SCORE_BALL + total * Cs.SCORE_COMBO_INC);
			for (combo in b.combos)
				for (ball in combo)
					if (score > ball.score)
						ball.score = score;
		}
	}

	function endStack() {
		var min = Cs.COMBO_MINIMUM;
		if (stack.length > 0 && stack[0].type == PANDA) {
			min = 3;
		}

		if (stack.length >= min) {
			if (stack[0].type == SNAKE) {
				var all = balls.copy();
				for (b in stack)
					all.remove(b);

				if (stack[0].x == stack[1].x) {
					var x = stack[0].x;
					for (b in all)
						if (b.x == x && b.score == 0)
							b.score = -1;
				} else {
					var y = stack[0].y;
					for (b in all)
						if (b.y == y && b.score == 0)
							b.score = -1;
				}
			}

			// BUILD COMBO
			var score = Cs.SCORE_BALL + (stack.length - min) * Cs.SCORE_COMBO_INC;
			if (stack[0].type == ELEPHANT)
				score *= 2;
			for (b in stack) {
				b.score = score;
				b.combos.push(stack);
			}
		}
		stack = [];
	}

	function expandFrogs(frog:animoz.ent.Ball) {
		var all = [frog];
		frog.score = 1;
		for (nei in frog.square.nei) {
			var b = nei.getBall();
			if (b == null || b.type != FROG || b.score > 0)
				continue;
			all = all.concat(expandFrogs(b));
		}
		return all;
	}

	// STRUCT
	public function newTurn() {
		// (GM_PROGRESSION: the objective of the level reached)

		// LAST CHANCE: the board full, CheckCombo decides: a line (a hen landed in line with the wave) makes a combo and the
		// player plays again, otherwise the game is over. The game MUST end when the board is full (a combo excepted).
		if (this.getRandomFreeSquare() == null) {
			new animoz.seq.CheckCombo();
			return;
		}

		// QUEUE
		queue.next();

		// INIT
		rules = {notPlayable: [], blockEffect: []};
		extraRound = [];
		turns++;

		// BONUS
		var rnd = Cs.FREQ_BONUS;
		for (sq in squares)
			if (sq.bonus != null)
				rnd <<= 1;

		if (random(rnd) == 0) {
			var sq = getRandomFreeSquare();
			// [Fix New Animoz] no bonus on a square that holds one already: Bonus.new would replace it (square.bonus =
			// this), its picture left on the board for ever. isFree only says there is no animal on it. (no other random
			// draw)
			if (sq != null && sq.isFree() && sq.bonus == null)
				new animoz.fx.Bonus(sq);
		}

		// (INGAME PK: the prizes of Arkadeo)

		// NEW ROUND
		newRound();
	}

	public function newRound() {
		new animoz.seq.SelectBall();
	}

	public function endRound() {
		if (extraRound.length > 0) {
			rules = extraRound.shift();
			newRound();
		} else {
			new animoz.seq.CheckCombo();
		}
	}

	public function isEffectAvailable(bt:BallType) {
		for (e in rules.blockEffect)
			if (e == bt)
				return false;
		return true;
	}

	public function addExtraRound() {
		extraRound.push({notPlayable: [], blockEffect: []});
	}

	// FX
	public function incScore(score:Int, ?x:Float, ?y:Float) {
		addScore(score);
		if (x != null)
			new animoz.fx.Score(x, y, score);
	}

	public function fxAmbient() {
		if (Seed.randomVfx(balls.length) == 0) {
			var b = getRandomBall();
			if (b != null && b.isStanding())
				b.goto("ambiant");
		}
	}

	public function getPoolType() {
		return pool[random(pool.length)];
	}

	public function getDir(dx:Int, dy:Int) {
		if (dx == 1 && dy == 0)
			return 0;
		if (dx == 0 && dy == 1)
			return 1;
		if (dx == -1 && dy == 0)
			return 2;
		if (dx == 0 && dy == -1)
			return 3;
		return -1;
	}

	// RANDOM SEED (seed.random of the original)
	public function random(n:Int):Int {
		return Seed.random(n);
	}

	// Arr.shuffle(a, seed) / a.shuffle(seed.random) of the original, in place
	public function shuffle<A>(a:Array<A>) {
		var b = [];
		while (a.length > 0)
			b.push(a.pop());
		while (b.length > 0)
			a.insert(random(a.length + 1), b.pop());
	}

	// an mt.fx.Part of a clip of the library: the clip stops when the part ends (arkadeo.MovieClip.all)
	public static function part(mc:MovieClip):mt.fx.Part<MovieClip> {
		var p = new mt.fx.Part(mc);
		p.onFinish = mc.dispose;
		return p;
	}

	// ---------------------------------------------------------------- the signals
	public function bindOnSquareSelected(f:Square->Void) {
		squareListeners.push(f);
	}

	public function unbindOnSquareSelected(f:Square->Void) {
		squareListeners.remove(f);
	}

	function dispatchOnSquareSelected(sq:Square) {
		var i = 0;
		while (i < squareListeners.length) {
			var f = squareListeners[i];
			i++;
			f(sq);
		}
	}

	public function bindOnMoveCancelled(f:Void->Void) {
		cancelListeners.push(f);
	}

	public function unbindOnMoveCancelled(f:Void->Void) {
		cancelListeners.remove(f);
	}

	function dispatchOnMoveCancelled() {
		var i = 0;
		while (i < cancelListeners.length) {
			var f = cancelListeners[i];
			i++;
			f();
		}
	}

	// ---------------------------------------------------------------- the port
	// the mouse: mouseX / mouseY of the Game (at (0, 0) of the stage), as KadoKadeo records it (whole pixels, >= 0)
	public var mouseX(get, never):Float;
	public var mouseY(get, never):Float;

	inline function get_mouseX():Float
		return Math.max(0, MouseManager.getX());

	inline function get_mouseY():Float
		return Math.max(0, MouseManager.getY());

	function emitEvent(n:Int) {
		events.push(n);
	}

	// AKApi.getEvent: the events of a frame are read by the game in the order they were made
	function getEvent():Null<Int> {
		return events.length == 0 ? null : events.shift();
	}

	// the square whose button is under the mouse (the 40 x 40 buttons of the squares, plane DP_INTER: nothing the
	// League shows is above them but the card, outside the board)
	function squareUnderMouse():Null<Square> {
		var mx = mouseX - CX;
		var my = mouseY - CY;
		if (mx < 0 || my < 0 || mouseY >= Cs.HEIGHT)
			return null;
		var sq = getSquare(Std.int(mx / Cs.SQ), Std.int(my / Cs.SQ));
		return sq != null && sq.but != null ? sq : null;
	}

	// MBut: MOUSE_OUT of the button the mouse left (if it is still there), MOUSE_OVER of the one it came over, CLICK of
	// the button the left button was pressed and released over
	function pollMouse() {
		if (over)
			return;
		var sq = squareUnderMouse();
		var but = sq == null ? null : sq.but;
		if (but != hoveredBut) {
			var old = hovered, oldBut = hoveredBut;
			hovered = sq;
			hoveredBut = but;
			if (oldBut != null && old.but == oldBut)
				oldBut.out();
			if (but != null && sq.but == but)
				but.over();
		}
		var cur = hovered == null ? null : hovered.but;
		if (MouseManager.isButtonJustPressed(MouseManager.BUTTON_LEFT))
			pressedBut = cur;
		if (MouseManager.isButtonJustReleased(MouseManager.BUTTON_LEFT)) {
			if (pressedBut != null && pressedBut == cur)
				cur.act();
			pressedBut = null;
		}
	}

	public function getFrame():Int {
		return frameCount;
	}

	public function isReplayGame():Bool {
		return isReplay;
	}

	// ---------------------------------------------------------------- KadoKadeo step: 15 frames of the game every 16 steps
	public function update(delta:Float) {
		pollMouse();
		frameAcc += FPS;
		while (frameAcc >= STEPS_PER_SECOND) {
			frameAcc -= STEPS_PER_SECOND;
			flashFrame();
		}
		Flash.display(this, (frameAcc + STEPS_PER_SECOND - FPS) / STEPS_PER_SECOND);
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
		untyped js.Browser.window.__animoz = endState();
		#end
	}

	#if debug
	// the state compared between a game and its replay (test bots)
	public function endState():Dynamic {
		var cells = [];
		for (sq in squares) {
			var b = sq.getBall();
			cells.push(b == null ? (sq.ent != null ? -2 : -1) : Type.enumIndex(b.type));
		}
		return {
			frame: frameCount,
			score: KadoKadeoManager.kkm.score.get(),
			gtimer: gtimer,
			turns: turns,
			pool: [for (t in pool) Type.enumIndex(t)],
			queue: queue.balls.length,
			queueSize: queue.size,
			balls: balls.length,
			bonus: [for (sq in squares) sq.bonus == null ? -1 : sq.bonus.type],
			extra: extraRound == null ? 0 : extraRound.length,
			fx: fxm.fxs.length,
			cells: cells,
			// the squares with a button (a bot reads them: the animals it can take, then the squares it can go to)
			buts: [for (sq in squares) if (sq.but != null) sq.getId()],
			// the squares the animal taken can go to (SelectTarget: every square has a button, the others cancel)
			sel: [for (sq in squares) if (sq.selectable == 1) sq.getId()],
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

	// AKApi.gameOver(false): the League is never won
	public function endGame() {
		if (over)
			return;
		over = true;
		#if debug
		untyped js.Browser.window.__over = endState();
		#end
		KadoKadeoManager.kkm.gameOver({});
	}

	// the shaders of the filters used during the game, compiled now (a freeze of 10-80 ms otherwise)
	function warmShaders() {
		var renderer:Dynamic = KadoKadeoManager.kkm.renderer;
		if (renderer == null)
			return;
		var holder = new pixi.core.display.Container();
		var fl:Array<BitmapFilter> = [
			new GlowFilter(0xFFFFFF, 1, 4, 4, 8),
			new GlowFilter(0xFF0000, 1, 4, 4, 2, 1, true),
			new DropShadowFilter(2, 45, 0, 0.5),
			new DropShadowFilter(1, 90, 0xFFFFFF, 1, 1.2, 1.2, 1, 1, true),
			new ColorMatrixFilter([1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0.25, 0])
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
		if (onPointerDown != null) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null)
				canvas.removeEventListener("pointerdown", onPointerDown);
			onPointerDown = null;
		}
		over = true;
		blood.dispose();
		resetStatics();
		node.filters = null;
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
		mt.fx.Fx.DEFAULT_MANAGER = null;
		me = null;
	}
}
