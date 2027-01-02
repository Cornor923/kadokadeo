package cataclismo;

import mt.bumdum9.Lib.Col;
import mt.deepnight.Tweenie;
import cataclismo.fx.ExtraBonus;
import cataclismo.fx.Pointer;
import cataclismo.fx.Vibrate;
import cataclismo.ui.Center;
import cataclismo.ui.Lava;
import cataclismo.ui.Tip;

enum GStep {
	GInit;
	GShake;
	GPlay;
}

typedef Matrix = Array<Array<Item>>;

/**
 * LEVEL: the board (4 rings of 12 cells), the rounds and the mouse
 */
class Level extends Sprite {
	// DM plans
	public static inline var DM_BACKGROUND = 1;
	public static inline var DM_BLOCKS = 2;
	public static inline var DM_LIGHT = 3;
	public static inline var DM_CENTER = 4;
	public static inline var DM_FX = 6;

	public static inline var CENTER_X = 300;
	public static inline var CENTER_Y = 230;
	public static var ANGLE = (Math.PI * 2) / 12;
	public static inline var SHAKE_ANIM_DURATION = 20;
	public static inline var COLORS_NUM = 5;

	// the rings under the mouse: their outer radius, measured on the pieces (the original had 80, 125 and 170). Beyond the
	// third one a click takes the outer ring; the mouse lights it up to MAX_RADIUS
	static inline var RADIUS_0 = 83;
	static inline var RADIUS_1 = 127;
	static inline var RADIUS_2 = 170;
	static inline var MAX_RADIUS = 240;

	// zero, violet, jade, rouge, or, blanc
	public static var COLORS_VAL = [0, 0x3D2E8D, 0x11A994, 0xB00800, 0xFFCC00, 0xAAAAAA];

	public static inline var EXTRALINE_PTS = 100;
	public static inline var CATACLISMO_PTS = 300;

	// the serpent fades 500 ms after the end of its anger (haxe.Timer.delay), at 40 frames/s
	static inline var SERPENT_SLEEP = 20;

	public var dm:DepthManager;
	public var items:Matrix;

	public var levelNum(default, null):Int;
	public var round(default, null):Int;
	public var roundObjective(default, null):Int;
	public var roundTimer(default, null):Int;
	public var roundDuration(default, null):Int;
	public var step(default, null):GStep;
	public var isDragging(default, null):Bool;

	// drag n drop
	var dragSelect:Int; // cycle selected, -1 = none
	var dragAngle:Float;
	var noOnRelease:Bool;

	var _mouseX:Float = 0;
	var _mouseY:Float = 0;

	var centerItem:Center;
	var serpent:MovieClip;
	var serpentState:Bool;
	var serpentSleep:Int;
	var lava:Lava;
	var tip:Tip;
	var withoutSix:Bool;

	// stuff to clean when cancel move
	var fxs:Array<mt.fx.Fx>;
	var lights:Array<MovieClip>;

	public function new() {
		super();
		dm = new DepthManager(this);
		step = GInit;
		roundTimer = 0;
		noOnRelease = false;
		isDragging = false;
		dragSelect = -1;
		dragAngle = 0;
		round = 1;
		serpentState = false;
		serpentSleep = -1;
		fxs = [];
		lights = [];

		// BG
		dm.add(new Bitmap("bg"), DM_BACKGROUND);

		// lava
		lava = new Lava();
		dm.add(lava, DM_BACKGROUND);

		/*center*/
		centerItem = new Center();
		centerItem.resetPos();
		dm.add(centerItem, DM_CENTER);

		serpent = new MovieClip(Data.SERPENT);
		serpent.x = CENTER_X;
		serpent.y = CENTER_Y;
		serpent.alpha = 0;
		dm.add(serpent, DM_CENTER);

		/* Build level */
		levelNum = #if debug Game.TEST.level #else 1 #end;
		withoutSix = Seed.random(3) == 0;
		roundDuration = getRoundDuration();
		newBoard();
		redraw();

		step = GPlay;
	}

	function newBoard() {
		var lg = new LevelGenerator(levelNum, withoutSix);
		items = lg.generate();
		roundObjective = lg.linesNum;
		centerItem.setNumber(roundObjective);
		randomize();
	}

	function displayTip(text:String) {
		if (tip != null)
			tip.detach();
		tip = new Tip(text);
		dm.add(tip, DM_FX);
		new mt.fx.Flash(tip);
		tip.x = CENTER_X;
		tip.y = CENTER_Y + 30;
	}

	function removeTip() {
		if (tip != null) {
			var t = tip;
			var fx = new mt.fx.Vanish(t, 10, 10, true);
			fx.onFinish = function() {
				if (tip == t)
					tip = null;
			}
		}
	}

	/**
	 * round duration in frames
	 */
	function getRoundDuration():Int {
		#if debug
		if (Game.TEST.maxTime > 0)
			return Game.TEST.maxTime;
		#end
		if (levelNum == 1)
			return 5000;
		var dur = 200 + Math.floor(800 * (1 - levelNum / 20));
		if (dur < 100)
			dur = 100;
		return dur;
	}

	function check() {
		var lines = checkLines();

		if (lines.length > 0 && lines.length < roundObjective) {
			for (id in lines)
				for (x in 0...4)
					shake(items[x][id], 5);
			if (levelNum < 4) {
				displayTip(Text.more_lines);
				FTimer.delay(removeTip, 50);
			}
		}

		/* LINES ! */
		if (lines.length > 0 && lines.length >= roundObjective) {
			step = GShake;

			/*flash*/
			for (id in lines) {
				for (i in 0...4) {
					FTimer.delay(function() {
						new mt.fx.Flash(items[i][id].mc);
					}, i + 1);
					fxs.push(new Vibrate(items[i][id].mc, 3, 3, 100, 'out', CENTER_X, CENTER_Y));
				}
			}

			doSerpent(true);

			/*after SHAKE_ANIM_DURATION*/
			FTimer.delay(function() {
				for (id in lines) {
					for (cycle in 0...4) {
						var item = items[cycle][id];
						/*light FX*/
						if (cycle == 0) {
							FTimer.delay(function() {
								doLight(item);
							}, item.id * 2);
						}

						FTimer.delay(function() {
							step = GInit; // lock moves from now
							explode(item);

							/*pop points*/
							if (item.cycle == 2) {
								var pos = getPosAt(item.cycle, item.id);
								new Pointer(getScore(), dm, pos.x, pos.y);
							}

							/*sparkles*/
							for (i in 0...7)
								doSparkles(item, i);
						}, (item.id * 2) + 20);
					}
				}
			}, SHAKE_ANIM_DURATION);

			/* next round */
			FTimer.delay(function() {
				nextRound(lines);
			}, SHAKE_ANIM_DURATION + 60);
		}
	}

	function nextRound(lines:Array<Int>) {
		// clean
		for (id in lines)
			for (cycle in 0...4)
				items[cycle][id].init(Item.TYPE_EMPTY, 0, id, cycle);
		lava.setMasque(1);

		dm.clear(DM_FX);
		clearLights();

		centerItem.resetPos();
		serpent.x = CENTER_X;
		serpent.y = CENTER_Y;

		Game.me.addScore(lines.length * getScore());

		if (isCataclismo(lines)) {
			doCataclismo();
		} else if (lines.length > roundObjective) {
			/*extra lines*/
			doExtraLines(lines.length - roundObjective);
		}

		levelNum++;
		roundDuration = getRoundDuration();
		round++;

		var old = [for (cycle in 0...4) for (id in 0...12) items[cycle][id].mc];
		newBoard();
		appear(old);

		FTimer.delay(function() {
			step = GPlay;
		}, 4 * 12 + 12);

		roundTimer = 0;
		// (the shake of the last third: the original kept its last offset until the next one)
		x = y = 0;
		doSerpent(false);
	}

	/**
	 * score par ligne faites
	 */
	function getScore():Int {
		return 10 + Math.round((1 - roundTimer / roundDuration) * 20);
	}

	// (the pieces come back to their place: the original kept the offset of a shake started during another one)
	function shake(item:Item, d:Int) {
		item.mc.x = CENTER_X;
		item.mc.y = CENTER_Y;
		new mt.fx.Shake(item.mc, d, d);
	}

	/*explode items*/
	function explode(item:Item) {
		var part = new mt.fx.Part<MovieClip>(item.mc);
		part.vx = 40 * Math.cos((item.id - 2) * ANGLE);
		part.vy = 40 * Math.sin((item.id - 2) * ANGLE);
		part.frict = 0.95;
		part.weight = 1 * Math.pow(item.cycle + 1, 2);
		part.onBounceGround = part.kill;
		part.setGround(480, 0.9, 0.9);
	}

	function doLight(item:Item) {
		var light = new MovieClip(Data.LIGHT);
		dm.add(light, DM_LIGHT);
		light.x = CENTER_X;
		light.y = CENTER_Y;
		light.blendMode = BlendMode.ADD;
		new mt.fx.Blink(light, 100, 1, 1);
		light.rotation = (item.id + 1) * (360 / 12);
		light.transform.colorTransform = colorOf(item);
		lights.push(light);
	}

	function clearLights() {
		for (mc in lights) {
			mc.detach();
			mc.dispose();
		}
		lights = [];
	}

	function colorOf(item:Item):ColorTransform {
		var c = Col.colToObj(COLORS_VAL[item.color]);
		return new ColorTransform(c.r / 256, c.g / 256, c.b / 256);
	}

	function doSparkles(item:Item, i:Int) {
		var star = new MovieClip(Data.STAR);
		star.blendMode = BlendMode.ADD;
		dm.addTop(star);
		var s = new mt.fx.Part<MovieClip>(star);
		s.vx = 15 * Math.cos((item.id - 2) * ANGLE) + (Seed.randomVfx(10) - 5);
		s.vy = 15 * Math.sin((item.id - 2) * ANGLE) + (Seed.randomVfx(10) - 5);
		s.setPos(CENTER_X + (s.vx * 3), CENTER_Y + (s.vy * 3));
		s.weight = Seed.randVfx() + 0.2;
		s.setScale(Seed.randVfx() + 0.1);
		s.onBounceGround = s.kill;
		s.onFinish = star.dispose;
		s.setGround(480, 0.9, 0.9);

		if (i % 10 < 6)
			star.transform.colorTransform = colorOf(item);
	}

	function doExtraLines(b:Int) {
		var extra = b * EXTRALINE_PTS;
		new ExtraBonus(dm, CENTER_X + 20, CENTER_Y - 50, "Extra Lines", "+" + extra + "Pts");
		Game.me.addScore(extra);
	}

	function doCataclismo() {
		// (the font of the original has no "!": "Cataclismo !" was shown without it)
		var c = new ExtraBonus(dm, CENTER_X + 20, CENTER_Y - 50, "Cataclismo", "+" + CATACLISMO_PTS + "Pts");
		c.mc.scaleX = c.mc.scaleY = 1.4;

		new Vibrate(c.mc, 8, 8, 40, 'in', c.mc.x, c.mc.y);
		new mt.fx.Flash(c.mc);

		Game.me.addScore(CATACLISMO_PTS);
	}

	/**
	 * compte lignes de meme couleur
	 */
	public function checkLines(?matrix:Matrix):Array<Int> {
		if (matrix == null)
			matrix = items;
		var lines = [];
		for (id in 0...12) {
			var first = matrix[0][id];
			var same = true;
			for (cycle in 0...4) {
				var i = matrix[cycle][id];
				if (i.type != Item.TYPE_NORMAL || i.color != first.color)
					same = false;
			}
			if (same)
				lines.push(id);
		}
		return lines;
	}

	function getPosAt(cycle:Int, id:Int):{x:Float, y:Float} {
		var rayon = 50 + (cycle * 45);
		var angle = (id - 2) * (Math.PI * 2 / 12);
		return {x: CENTER_X + (rayon * Math.cos(angle)), y: CENTER_Y + (rayon * Math.sin(angle))};
	}

	function doSerpent(on = true) {
		if (serpentState == on)
			return;

		var tweener = Game.me.tweener;
		if (on) {
			new Vibrate(serpent, 4, 4, 100, 'in', CENTER_X, CENTER_Y);
			new Vibrate(centerItem, 4, 4, 100, 'in', CENTER_X, CENTER_Y);
			serpent.play();
			// (woken up again before it fell asleep: it stays)
			serpentSleep = -1;
			tweener.create(serpent, 'alpha', 1, TEaseIn, 200);
			tweener.create(serpent, 'scaleX', 1, TEaseIn, 300);
			tweener.create(serpent, 'scaleY', 1, TEaseIn, 300);
			tweener.create(centerItem.bar, 'alpha', 0);
		} else {
			serpent.stop();
			serpentSleep = SERPENT_SLEEP;

			tweener.create(serpent, 'scaleX', 0.7, TEaseIn, 600);
			tweener.create(serpent, 'scaleY', 0.7, TEaseIn, 600);
			tweener.create(centerItem.bar, 'alpha', 1);
		}
		serpentState = on;
	}

	function cycleHasStone(c:Int):Bool {
		return items[c].exists(function(i) return i.type == Item.TYPE_STONE);
	}

	/**
	 * moves cycles randomly
	 */
	function randomize() {
		#if debug
		if (Game.TEST.solved) {
			applyRotation([0, 0, 0, 1], items);
			return;
		}
		#end
		var m = [0, 0, 0, 0];
		for (c in 0...4) {
			if (cycleHasStone(c))
				continue;
			m[c] = Seed.random(12) - 6;
		}

		var tries = 0;
		while (checkLines(applyRotation(m, copy(items))).length > 0 && tries < 50) {
			tries++;
			// try another move
			var c = Seed.random(4);
			if (cycleHasStone(c))
				continue;
			m[c] = Seed.random(12) - 6;
		}

		applyRotation(m, items);
	}

	/**
	 * apply rotation to an item matrix
	 */
	function applyRotation(moves:Array<Int>, matrix:Matrix):Matrix {
		for (cycle in 0...4) {
			if (moves[cycle] == 0)
				continue;
			var original = matrix[cycle].copy();
			for (id in 0...12) {
				var n = (12 + id + moves[cycle]) % 12;
				matrix[cycle][n] = original[id];
				matrix[cycle][n].id = n;
			}
		}
		return matrix;
	}

	/**
	 * redraw items
	 * @param	?_cycle		only cycle X
	 */
	function redraw(?_cycle:Int) {
		for (cycle in 0...4) {
			if (_cycle != null && _cycle != cycle)
				continue;
			for (id in 0...12) {
				var item = items[cycle][id];
				item.render();
				dm.add(item.mc, DM_BLOCKS);
			}
		}
	}

	// redraw(null, null, true, oldMcs) of the original: the new board, one cell after the other, each with a flash
	function appear(oldMcs:Array<cataclismo.ui.Piece>) {
		for (cycle in 0...4) {
			for (id in 0...12) {
				var item = items[cycle][id];
				FTimer.delay(function() {
					// remove old clips
					oldMcs[cycle * 12 + id].detach();

					item.render();
					dm.add(item.mc, DM_BLOCKS);

					new mt.fx.Flash(item.mc);
				}, cycle * 12 + id);
			}
		}
	}

	/**
	 * copy a matrix
	 */
	function copy(input:Matrix):Matrix {
		return [
			for (row in input) [
				for (i in row) {
					var it = new Item();
					it.init(i.type, i.color, i.id, i.cycle, i.protected);
					it;
				}
			]
		];
	}

	// before each frame: the mouse in the game, its left button pressed / released since the last one, in this order (both
	// between two frames: a click)
	public function input(mx:Float, my:Float, pressed:Bool, released:Bool) {
		// (this.mouseX of the original: the shake of the level counts)
		_mouseX = mx - x;
		_mouseY = my - y;

		// released then pressed again between two frames
		if (released && dragSelect > -1) {
			onRelease();
			released = false;
		}
		if (pressed)
			onClick();
		if (released)
			onRelease();
	}

	public function update() {
		lava.tick();
		if (serpentSleep >= 0 && serpentSleep-- == 0)
			Game.me.tweener.create(serpent, 'alpha', 0, TEaseIn, 600);

		/*drag*/
		if (dragSelect > -1 && (step == GPlay || step == GShake)) {
			// a = angle en degrés de la souris
			var a = getMouseAngle();
			for (id in 0...12)
				items[dragSelect][id].mc.rotation = (id * (360 / 12)) + (dragAngle - a);
		}

		/*cycle highlight*/
		if (step == GPlay || step == GShake) {
			var c = getCycle();
			for (cycle in 0...4)
				for (item in items[cycle])
					item.mc.setHighlight(cycle == c);
		}

		/*round*/
		if (step == GPlay) {
			roundTimer++;
			centerItem.setProgress(roundTimer / roundDuration);
			if (roundTimer > roundDuration) {
				// lose
				gameOver();
				step = GInit;
			}

			// lava progress
			if (roundTimer > (roundDuration / 3 * 2)) {
				var progress = (roundTimer - (roundDuration / 3 * 2)) / (roundDuration / 3);
				lava.setMasque(Math.ceil(progress * 10));

				var shakeX = roundTimer % 5 - 2;
				var shakeY = roundTimer % 3 - 1;

				x = shakeX * progress;
				y = shakeY * progress;
			}
		}
	}

	// (the League is never won)
	function gameOver() {
		var nde = new MovieClip(Data.SERPENT);
		nde.scaleX = 4;
		nde.scaleY = 4;
		nde.x = CENTER_X;
		nde.y = CENTER_Y;
		// (blendMode ADD: the whole serpent added, not each of its parts: a filter that changes nothing draws it apart)
		var whole = new Sprite();
		whole.blendMode = BlendMode.ADD;
		whole.filters = [new ColorMatrixFilter(new mt.flash.ColorMatrix().matrix)];
		whole.addChild(nde);
		dm.add(whole, DM_FX);
		new mt.fx.Spawn(nde, 0.1, true, true);
		new mt.fx.FadeTo(this, 0.005, 0, 0xFF6600);

		FTimer.delay(Game.me.endGame, 80);
	}

	function onClick() {
		if (!(step == GPlay || step == GShake))
			return;

		var event = cycleAt(mouseRadius());

		// check if stone (the original stopped the lines being made first: they waited for another ring to be turned)
		if (cycleHasStone(event)) {
			for (i in items[event])
				shake(i, 2);
			noOnRelease = true;
			return;
		}

		isDragging = true;

		FTimer.clear();

		/*reset potential FXs*/
		doSerpent(false);
		clearLights();
		for (fx in fxs)
			if (!fx.dead)
				fx.kill();
		fxs = [];
		step = GPlay;

		dragSelect = event;
		dragAngle = getMouseAngle();
	}

	// pythagore
	function mouseRadius():Float {
		var xo = _mouseX - CENTER_X;
		var yo = _mouseY - CENTER_Y;
		return Math.sqrt(xo * xo + yo * yo);
	}

	static function cycleAt(rayon:Float):Int {
		return rayon < RADIUS_0 ? 0 : (rayon < RADIUS_1 ? 1 : (rayon < RADIUS_2 ? 2 : 3));
	}

	/**
	 * get current mouse angle in degrees
	 */
	function getMouseAngle():Float {
		return angleAt(_mouseX, _mouseY);
	}

	static function angleAt(mx:Float, my:Float):Float {
		return Math.atan2(mx - CENTER_X, my - CENTER_Y) * 180 / Math.PI;
	}

	// at each display (ui.Held): the ring held turned to where the mouse is now, its state (update) is not touched
	public function showHeld() {
		if (dragSelect < 0 || !(step == GPlay || step == GShake))
			return;
		var p = MouseManager.getPointer();
		var turn = dragAngle - angleAt(p.x - x, p.y - y);
		for (id in 0...12)
			items[dragSelect][id].mc.node.rotation = (id * (360 / 12) + turn) * Math.PI / 180;
	}

	function getCycle():Int {
		if (isDragging)
			return dragSelect; // si on est en train de dragger, on renvoit le cycle sélectionné

		var rayon = mouseRadius();
		return rayon < MAX_RADIUS ? cycleAt(rayon) : -1;
	}

	/**
	 * release drag n drop action
	 */
	function onRelease() {
		if (noOnRelease) {
			noOnRelease = false;
			return;
		}

		if (!(step == GPlay || step == GShake))
			return;

		isDragging = false;

		if (dragSelect < 0)
			return;

		removeTip();

		// rotate matrix
		var cycle = dragSelect;
		var offset = Math.round((dragAngle - getMouseAngle()) / (360 / 12));
		for (item in items[cycle])
			item.mc.detach();
		applyRotation([for (c in 0...4) c == cycle ? offset : 0], items);
		redraw(cycle);
		check();

		dragSelect = -1;
		dragAngle = 0;
	}

	/**
	 * check if the whole level has been cleared
	 */
	function isCataclismo(lines:Array<Int>):Bool {
		for (id in 0...12) {
			if (lines.has(id))
				continue;
			// check that other lines are empty
			for (cycle in 0...4)
				if (items[cycle][id].type != Item.TYPE_EMPTY)
					return false;
		}
		return true;
	}
}
