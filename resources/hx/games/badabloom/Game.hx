package badabloom;

import haxe.io.UInt16Array;
import common_haxe_avm1.display.ASprite;
import mt.deepnight.Delayer;
import mt.deepnight.Tweenie;
import mt.kiroukou.motion.Tween;

typedef Bonus = {x:Int, y:Int};

enum Dirs {
	NONE;
	UP;
	DOWN;
	RIGHT;
	LEFT;
}

enum GameState {
	TRANSITION;
	PLAY;
	INIT;
	WAIT;
}

typedef Trigger = {
	var x:Int;
	var y:Int;
	var type:Int;
	@:optional var path:Path;
	var name:String;
}

typedef Path = {
	var trigger:Trigger;
	var triggerA:Trigger;
	var triggerB:Trigger;
	var dirs:Array<Dirs>;
	var lastDir:Dirs;
	var lastX:Int;
	var lastY:Int;
	var currentX:Int;
	var currentY:Int;
	var completed:Bool;
}

typedef NodeData = {
	var left:Null<Path>;
	var right:Null<Path>;
	var top:Null<Path>;
	var bottom:Null<Path>;
	var points:Null<Int>;
}

// Bad a Bloom (Arkadeo, Motion Twin, 600 x 480 at 30 frames/s, shown 600 x 460 like on Arkadeo), its League: the player
// draws, with the mouse held, a root between the two trees of each colour. The squares crossed by the roots give their
// points, a crossing 1000 or 5000, as many boards as possible in 2 minutes. The code is the original Game on the AS3
// display list of the lib (arkadeo); this class is also the game KadoKadeo creates, steps and records (the mouse and its
// left button) instead of the Arkadeo loader (AKApi).
//
// What changes from the original, and why:
//  - the LvUP campaign (GM_PROGRESSION: its goals, its lives, the bonus LEVEL, the two tutorial boards) and the in-game
//    prizes of Arkadeo (getInGamePrizeTokens, gfx.Kado) are not ported: the League has neither;
//  - the inputs: the mouse and its left button polled at each step of KadoKadeo and recorded, the events of the original
//    (EVT_SELECT, EVT_MOVE, EVT_CANCEL_MOVE) made again from them in a replay and played, like AKApi's, at the next frame of
//    the game. A press is kept until the next frame with its place (a short tap of a finger), a press in the first quarter
//    of the first column or row is not lost any more (View.resetMouseGridPos), the events left when a board is cleared are
//    dropped (a cancel left for the next board stopped the original);
//  - the random: each board on a seed of its own drawn from KadoKadeo's when it is made (the original: the seed of the game
//    + the number of the board); the effects (the clouds, the leaves, the fireflies) on the random of the effects (Seed.*Vfx);
//  - the generator always ends (LevelGenerator, from the HTML5 port of the player who asked for this one);
//  - the status bar of Arkadeo is not there: the points of the board being played are on the left of the island. The text
//    of the clock is in the middle of its frame whatever the size of the squares; the fireflies of the points fly to the
//    score of KadoKadeo;
//  - the points of the squares not crossed yet are light instead of dark (View.ScoreField, the choice of the same HTML5
//    port).
@:expose('GameBadaBloom')
class Game extends Sprite implements kado.GameInterface {
	static inline var EVT_MOVE = 0;
	static inline var EVT_CANCEL_MOVE = 1;
	static inline var EVT_SELECT = 2;

	public static var GRID_WMAX:Int;
	public static var GRID_HMAX:Int;
	public static var TILE_SIZE:Int;
	public static var me:Game;

	public var pathMap:Map<Int, Path>;

	var triggers:Map<String, Trigger>;

	public var rand(default, null):mt.Rand;
	public var state(default, null):GameState;
	public var tweenie(default, null):Tweenie;
	public var delayer(default, null):Delayer;

	var bonus:Array<Bonus>;
	var gridData:Array<Array<NodeData>>;
	var currentPath:Null<Path>;
	var lastPath:Null<Path>;
	var score:Int;
	var view:View;
	// the sky and the boards, under gfx.Render
	var scene:Sprite;
	var background:BackgroundView;

	public var gamelevel(default, null):Int;

	var time:Int;
	var wait:Int;
	var frame:Int;

	// ---------------------------------------------------------------- KadoKadeo
	static inline var STEPS_PER_SECOND = 32;
	// the game area of Arkadeo (the 480 px of the stage shown from the top, 460: the bar of KadoKadeo under it)
	static inline var AREA_H = 460;

	public var isReplay(default, null):Bool;
	public var frameCount(default, null):Int;
	public var over(default, null):Bool;

	var frameAcc:Int;
	var gameMask:pixi.core.graphics.Graphics;
	var onPointerDown:Dynamic->Void;
	// the AKApi event queue
	var events:Array<Int>;
	// the left button: its state at the last step, held since a press in the game (AKApi.isClicked), the place of a press
	// since the last frame
	var mouseWas:Bool;
	var held:Bool;
	var press:Null<{x:Float, y:Float}>;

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
		frameAcc = Cs.FPS;
		frameCount = 0;
		over = false;
		events = [];
		// (a button held when the game starts is not a press of the game)
		mouseWas = true;
		held = false;
		press = null;

		Tex.init("/badabloom");
		Clip.init(Data.clips);
		TextField.init(Data.fonts);

		mc.addChild(node);
		// the game area of Arkadeo (600 x 460): what goes out of it is not drawn (under the bar of KadoKadeo)
		gameMask = new pixi.core.graphics.Graphics();
		gameMask.beginFill(0xFFFFFF);
		gameMask.drawRect(0, 0, Cs.VIEW_WIDTH, AREA_H);
		gameMask.endFill();
		mc.addChild(gameMask);
		node.mask = gameMask;

		// the mouse stays with the game while the button is held: a root can be drawn out of the game and back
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
		rand = new mt.Rand(0);
		tweenie = new Tweenie();
		delayer = new Delayer();
		initApp();

		warmShaders();
		Flash.display(this, 1);
	}

	public function getGameFrame():Int {
		return frame;
	}

	public function getTime():Int {
		return time;
	}

	function initApp() {
		time = Cs.LEAGUE_DURATION;
		score = 0;
		frame = 0;
		gamelevel = 1;
		scene = new Sprite();
		addChild(scene);
		background = new BackgroundView();
		scene.addChild(background);
		init();
		state = INIT;
		// gfx.Render, over all the scene in the blend mode OVERLAY: a filter of the scene
		scene.filters = [];
		scene.node.filters = [cast new OverlayFilter(Tex.get("render")[0], Cs.VIEW_WIDTH, AREA_H)];
		addChild(new TopView());
	}

	function nextLevel() {
		KadoKadeoManager.kkm.addScore(score);
		score = 0;
		gamelevel++;
		triggers = null;
		pathMap = null;
		bonus = null;
		currentPath = lastPath = null;
		init();
	}

	function init() {
		pathMap = new Map();
		// (a seed of KadoKadeo: a board cannot be known before it is there)
		rand.initSeed(Seed.random(0x3FFFFFFF));
		initGridData();

		TILE_SIZE = Std.int((MLib.min(Cs.VIEW_WIDTH, Cs.VIEW_HEIGHT) - Cs.PADDING_BOTTOM - Cs.PADDING_TOP) / MLib.max(GRID_WMAX, GRID_HMAX));
		view = new View(gridData);
		view.drawGrid();
		view.setBoardScore(0);
		scene.addChildAt(view, 1);
	}

	function onMapClick(mx:Int, my:Int) {
		if (triggers.exists(mx + "_" + my)) {
			var trigger = triggers.get(mx + "_" + my);
			cleanPath(trigger.path);
			//
			view.updatePathGfx();
			//
			initDraw(trigger);
			updateUserScore();
		} else {
			var data = getAt(mx, my);
			if (data == null || (data.bottom == null && data.top == null && data.left == null && data.right == null))
				return;
			var path = if (data.left != null && !data.left.completed) data.left;
				else if (data.right != null && !data.right.completed) data.right;
				else if (data.top != null && !data.top.completed) data.top;
				else if (data.bottom != null && !data.bottom.completed) data.bottom;
				else if (data.left != null && data.left == lastPath) data.left;
				else if (data.right != null && data.right == lastPath) data.right;
				else if (data.top != null && data.top == lastPath) data.top;
				else if (data.bottom != null && data.bottom == lastPath) data.bottom;
				else if (data.left != null) data.left;
				else if (data.right != null) data.right;
				else if (data.top != null) data.top;
				else data.bottom;

			invalidatePathTo(path, mx, my);
			//
			view.updatePathGfx();
			//
			currentPath = path;
			updateUserScore();
		}
	}

	function updateUserScore() {
		score = 0;
		for (j in 0...GRID_HMAX)
			for (i in 0...GRID_WMAX) {
				var cell = getAt(i, j);
				if (cell == null)
					continue;
				if (cell.left != null && cell.right != null && cell.top != null && cell.bottom != null)
					score += cell.left != cell.top ? Cs.COMPLEX_COMBO : Cs.SIMPLE_COMBO;
				else if (cell.points != null && (cell.left != null || cell.right != null || cell.top != null || cell.bottom != null))
					score += cell.points;
			}
	}

	function onCrossRoad(x:Int, y:Int) {
		var node = getAt(x, y);
		view.onCross(x, y, node.left != node.top ? Cs.COMPLEX_COMBO : Cs.SIMPLE_COMBO);
		updateUserScore();
	}

	function initDraw(t:Trigger) {
		var path = pathMap.get(t.type);
		path.trigger = t;
		path.dirs = [NONE];
		path.lastX = -1;
		path.lastY = -1;
		path.lastDir = NONE;
		path.currentX = t.x;
		path.currentY = t.y;

		lastPath = currentPath;
		currentPath = path;
	}

	function initLevel() {
		var dropBonus = rand.random(12) == 0;
		var generator = new LevelGenerator(gridData);
		var levelInfos = generator.generate(gamelevel > 4 ? 3 : 2, dropBonus);
		triggers = levelInfos.triggers;
		pathMap = levelInfos.paths;
		bonus = levelInfos.bonus;

		for (trigger in triggers) {
			view.removeScoreAt(trigger.x, trigger.y);
			view.drawTrigger(trigger);
			getAt(trigger.x, trigger.y).points = 0;
		}
		for (b in bonus) {
			view.removeScoreAt(b.x, b.y);
			view.drawBonus(b);
			getAt(b.x, b.y).points = 0;
		}
	}

	function initGridData() {
		var l = gamelevel;
		GRID_HMAX = GRID_WMAX = if (l > 10) 11; else if (l > 8) 10; else if (l > 5) 9; else if (l > 1) 8; else 7;
		gridData = new GridGenerator(GRID_WMAX, GRID_HMAX).generate();
	}

	inline function getAt(x:Int, y:Int):NodeData {
		return (x < 0 || x >= GRID_WMAX || y < 0 || y >= GRID_HMAX) ? null : gridData[y][x];
	}

	function cleanPathNode(data:NodeData, dir:Dirs, path:Path) {
		switch (dir) {
			case NONE:
			case LEFT, RIGHT:
				if (data.left != null && data.left.trigger == path.trigger)
					data.left = null;
				if (data.right != null && data.right.trigger == path.trigger)
					data.right = null;
			case UP, DOWN:
				if (data.top != null && data.top.trigger == path.trigger)
					data.top = null;
				if (data.bottom != null && data.bottom.trigger == path.trigger)
					data.bottom = null;
		}
	}

	function cleanPath(p:Path) {
		p.completed = false;
		var x = p.trigger.x, y = p.trigger.y;
		for (d in p.dirs) {
			var data = getAt(x, y);
			cleanPathNode(data, LEFT, p);
			cleanPathNode(data, UP, p);
			switch (d) {
				case NONE:
				case LEFT:
					--x;
				case RIGHT:
					++x;
				case UP:
					--y;
				case DOWN:
					++y;
			}
		}
		cleanPathNode(getAt(x, y), p.lastDir, p);
	}

	function oppDir(dir:Dirs):Dirs {
		return switch (dir) {
			case NONE: NONE;
			case LEFT: RIGHT;
			case RIGHT: LEFT;
			case UP: DOWN;
			case DOWN: UP;
		}
	}

	function invalidatePathTo(p:Path, x:Int, y:Int) {
		while (p.currentX != x || p.currentY != y) {
			cleanPathNode(getAt(p.currentX, p.currentY), p.lastDir, p);
			p.currentX = p.lastX;
			p.currentY = p.lastY;
			cleanPathNode(getAt(p.currentX, p.currentY), oppDir(p.lastDir), p);
			p.dirs.pop();
			p.lastDir = p.dirs[p.dirs.length - 1];
			switch (p.lastDir) {
				case NONE:
				case LEFT:
					p.lastX = p.currentX + 1;
				case RIGHT:
					p.lastX = p.currentX - 1;
				case UP:
					p.lastY = p.currentY + 1;
				case DOWN:
					p.lastY = p.currentY - 1;
			}
		}
		var node = getAt(p.currentX, p.currentY);
		cleanPathNode(node, p.lastDir, p);
		switch (p.lastDir) {
			case NONE:
			case LEFT:
				node.right = p;
			case RIGHT:
				node.left = p;
			case UP:
				node.bottom = p;
			case DOWN:
				node.top = p;
		}
	}

	function invalidatePathLastMove(p:Path) {
		invalidatePathTo(p, p.lastX, p.lastY);
		updateUserScore();
	}

	// ---------------------------------------------------------------- the mouse
	var clickState:Bool = true;

	// the button polled at each step
	function pollInputs() {
		var down = MouseManager.isButtonDown(MouseManager.BUTTON_LEFT);
		if (down && !mouseWas) {
			var mx = mouseX(), my = mouseY();
			if (mx < Cs.VIEW_WIDTH && my < AREA_H) {
				held = true;
				press = {x: mx, y: my};
			}
		}
		if (!down)
			held = false;
		mouseWas = down;
	}

	// the mouse in the game area (canvas pixels: the game is drawn from (0, 0) of the canvas, one canvas pixel per Flash
	// pixel), as the replay records it: whole pixels, >= 0
	static inline function mouseX():Float
		return Math.max(0, Std.int(MouseManager.getX()));

	static inline function mouseY():Float
		return Math.max(0, Std.int(MouseManager.getY()));

	function releaseClick() {
		clickState = false;
		currentPath = null;
		view.resetMouseGridPos();
	}

	function handleInteractivity() {
		// (pressed again since the last frame)
		if (press != null && clickState)
			releaseClick();
		if (held || press != null) {
			if (!clickState) {
				var p = press != null ? view.pressGridPos(press.x, press.y) : view.getMouseGridPos(mouseX(), mouseY());
				if (p.x >= 0 && p.y >= 0) {
					events.push(EVT_SELECT);
					events.push(p.x);
					events.push(p.y);
				}
				clickState = true;
			}
		} else if (clickState)
			releaseClick();
	}

	// the square under the mouse becomes moves of the path
	function followMouse() {
		var path = currentPath;
		var mouse = view.getMouseGridPos(mouseX(), mouseY());
		if (mouse.x < 0 || mouse.y < 0 || (path.lastDir != NONE && mouse.x == path.currentX && mouse.y == path.currentY))
			return;
		if (mouse.x == path.lastX && mouse.y == path.lastY) {
			events.push(EVT_CANCEL_MOVE);
			return;
		}
		var cx = path.currentX;
		var cy = path.currentY;
		for (move in slope(cx, cy, mouse.x, mouse.y)) {
			if (!checkPathMove(cx, cy, move.x, move.y))
				break;
			events.push(EVT_MOVE);
			events.push(move.x);
			events.push(move.y);
			cx = move.x;
			cy = move.y;
		}
	}

	// ---------------------------------------------------------------- one frame of the game
	function updateGame() {
		frame++;
		background.updateFrame();
		tweenie.update();
		delayer.update();
		Tween.updateTweens(1.0);
		Particle.update();

		if (over)
			return;
		switch (state) {
			case WAIT:
				wait--;
				if (wait == 0) {
					view.fadeOut(view.dispose);
					nextLevel();
					view.fadeIn(function() state = INIT);
					state = TRANSITION;
				}

			case INIT:
				initLevel();
				state = PLAY;

			case PLAY:
				var pathRedraw = false;
				while (events.length > 0) {
					switch (events.shift()) {
						case EVT_MOVE:
							var mx = events.shift();
							var my = events.shift();
							applyPathMove(mx, my);
							pathRedraw = true;

						case EVT_CANCEL_MOVE:
							invalidatePathLastMove(currentPath);
							pathRedraw = true;

						case EVT_SELECT:
							var mx = events.shift();
							var my = events.shift();
							onMapClick(mx, my);
					}
				}
				//
				updateUserScore();
				view.setBoardScore(score);
				view.update(pathRedraw);
				//
				handleInteractivity();
				//
				if (currentPath != null)
					followMouse();
				//
				checkLevelCleared();
				//
				time--;
				if (time == 0)
					gameOver();

			case TRANSITION:
		}
	}

	function gameOver() {
		if (over)
			return;
		over = true;
		#if debug
		untyped js.Browser.window.__over = debugState();
		#end
		KadoKadeoManager.kkm.gameOver({});
	}

	function checkLevelCleared() {
		for (path in pathMap)
			if (!path.completed)
				return;
		state = WAIT;
		wait = Cs.WAIT_TIME;
		// (the next board does not know the path of these events)
		events = [];
		// we apply the different end-level effects
		for (b in bonus)
			if (isIntersection(b.x, b.y)) {
				time += Cs.BONUS_TIME;
				// a feedback
				view.bonusUnlocked(b);
			}
		view.scoreExplosion();
	}

	// the squares from one (left out) to another
	function slope(fromX:Int, fromY:Int, toX:Int, toY:Int):Array<{x:Int, y:Int}> {
		var l = [];
		var dx = MLib.iabs(fromX - toX);
		var dy = MLib.iabs(fromY - toY);
		// move
		var ix = MLib.sgn(toX - fromX);
		var iy = MLib.sgn(toY - fromY);
		//
		var x = fromX;
		var y = fromY;
		while (x != toX || y != toY) {
			if (dx > dy) {
				x += ix;
				dx--;
			} else {
				y += iy;
				dy--;
			}
			l.push({x: x, y: y});
		}
		return l;
	}

	static function dirOf(fromX:Int, fromY:Int, toX:Int, toY:Int):Dirs {
		return if (toX != fromX) (toX > fromX ? RIGHT : LEFT); else (toY > fromY ? DOWN : UP);
	}

	function applyPathMove(mx:Int, my:Int) {
		var cx = currentPath.currentX;
		var cy = currentPath.currentY;
		var dir = dirOf(cx, cy, mx, my);
		var from = getAt(cx, cy);
		var to = getAt(mx, my);
		switch (dir) {
			case NONE:
			case LEFT:
				from.left = currentPath;
				to.right = currentPath;
			case RIGHT:
				from.right = currentPath;
				to.left = currentPath;
			case UP:
				from.top = currentPath;
				to.bottom = currentPath;
			case DOWN:
				from.bottom = currentPath;
				to.top = currentPath;
		}
		//
		currentPath.dirs.push(dir);
		currentPath.lastDir = dir;
		currentPath.lastX = cx;
		currentPath.lastY = cy;
		currentPath.currentX = mx;
		currentPath.currentY = my;
		//
		view.drawHighlight(mx, my);
		//
		if (isIntersection(cx, cy))
			onCrossRoad(cx, cy);
		// check path finished
		if (triggers.exists(mx + "_" + my)) {
			var trigger = triggers.get(mx + "_" + my);
			if (trigger != currentPath.trigger && trigger.type == currentPath.trigger.type) {
				currentPath.completed = true;
				view.onPathCompleted(currentPath);
			}
		}
	}

	function checkPathMove(cx:Int, cy:Int, tx:Int, ty:Int):Bool {
		var data = getAt(tx, ty);
		if (data == null)
			return false;
		// we check if path was finished
		if (triggers.exists(cx + "_" + cy)) {
			var trigger = triggers.get(cx + "_" + cy);
			if (trigger != currentPath.trigger && trigger.type == currentPath.trigger.type)
				return false;
		}

		if (triggers.exists(tx + "_" + ty)) {
			var trigger = triggers.get(tx + "_" + ty);
			if (trigger.type != currentPath.trigger.type)
				return false;
			if (trigger == currentPath.trigger)
				return false;
		}

		return switch (dirOf(cx, cy, tx, ty)) {
			case LEFT, RIGHT: data.left == null && data.right == null;
			default: data.top == null && data.bottom == null;
		}
	}

	function isIntersection(mx:Int, my:Int):Bool {
		var current = getAt(mx, my);
		return current != null && current.left != null && current.right != null && current.top != null && current.bottom != null;
	}

	// ---------------------------------------------------------------- KadoKadeo step: 15 frames of the game every 16 steps
	// Shown 30/32 of a frame behind the last frame of the game (see arkadeo.Flash), ASprite interpolating between two steps
	public function update(delta:Float) {
		pollInputs();
		frameAcc += Cs.FPS;
		while (frameAcc >= STEPS_PER_SECOND) {
			frameAcc -= STEPS_PER_SECOND;
			Flash.frameStart(this);
			MovieClip.tickAll();
			updateGame();
			Clip.runPending();
			press = null;
			frameCount++;
			Flash.frameEnd(this);
		}
		Flash.display(this, (frameAcc + STEPS_PER_SECOND - Cs.FPS) / STEPS_PER_SECOND);
	}

	public function destroy():Void {
		if (onPointerDown != null) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null)
				canvas.removeEventListener("pointerdown", onPointerDown);
			onPointerDown = null;
		}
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
		Tween.resetAll();
		Particle.ALL = [];
		Particle.DEFAULT_SNAP_PIXELS = true;
		Particle.DEFAULT_BOUNDS = null;
		Particle.WINDX = 0;
		Particle.WINDY = 0;
		GRID_WMAX = GRID_HMAX = 7;
		TILE_SIZE = 57;
		me = null;
	}

	// the first use of a filter compiles its shader (a frozen frame of 10 to 80 ms): the white flash of the trees is drawn
	// once here; the sheet is uploaded to the GPU now too, not at the first picture of the game
	function warmShaders() {
		var renderer:Dynamic = KadoKadeoManager.kkm.renderer;
		var rt:Dynamic = (cast pixi.core.textures.RenderTexture : Dynamic).create({width: 32, height: 32});
		var holder = new pixi.core.display.Container();
		var s = new pixi.core.sprites.Sprite(pixi.core.textures.Texture.WHITE);
		s.x = s.y = 12;
		s.width = s.height = 8;
		s.filters = [new ColorMatrixFilter([1, 0, 0, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1, 0, 1, 0, 0, 0, 1, 0]).toPixi()];
		holder.addChild(s);
		renderer.render(holder, {renderTexture: rt, clear: true});
		holder.destroy({children: true});
		rt.destroy(true);
		renderer.texture.bind(Tex.get("background")[0].baseTexture);
	}

	#if debug
	// (test bots) what a player sees: the board, its trees, the paths, the time
	public function botState():Dynamic {
		var squares = [];
		if (gridData != null)
			for (row in gridData)
				for (n in row)
					squares.push({
						p: n.points == null ? 0 : n.points,
						h: n.left != null || n.right != null ? 1 : 0,
						v: n.top != null || n.bottom != null ? 1 : 0
					});
		return {
			state: Type.enumConstructor(state),
			over: over,
			frame: frameCount,
			w: GRID_WMAX,
			h: GRID_HMAX,
			tile: TILE_SIZE,
			ox: view.x,
			oy: view.y,
			squares: squares,
			trees: triggers == null ? [] : [for (t in triggers) {x: t.x, y: t.y, type: t.type}],
			paths: pathMap == null ? [] : [
				for (p in pathMap)
					{
						type: p.triggerA.type,
						completed: p.completed,
						from: [p.trigger.x, p.trigger.y],
						at: [p.currentX, p.currentY],
						length: p.dirs.length
					}
			],
			bonus: bonus == null ? [] : bonus,
			drawing: currentPath == null ? -1 : currentPath.trigger.type,
			level: gamelevel,
			score: score,
			time: time,
		};
	}

	// (test harness) the generator alone, for each board of the League: the tries that end with fewer trees than asked, the
	// time of the slowest
	public function testGenerate(count:Int, first:Int):Dynamic {
		var saved = {rand: rand, w: GRID_WMAX, h: GRID_HMAX};
		var out = [];
		rand = new mt.Rand(1);
		for (level in [1, 2, 5, 6, 9, 11]) {
			GRID_WMAX = GRID_HMAX = if (level > 10) 11; else if (level > 8) 10; else if (level > 5) 9; else if (level > 1) 8; else 7;
			var fewer = 0, worst = 0.0;
			for (i in first...first + count) {
				rand.initSeed(i * 7919 + level);
				var t0 = haxe.Timer.stamp();
				var infos = new LevelGenerator(new GridGenerator(GRID_WMAX, GRID_HMAX).generate()).generate(level > 4 ? 3 : 2, true);
				worst = Math.max(worst, haxe.Timer.stamp() - t0);
				if (Lambda.count(infos.triggers) != (level > 4 ? 6 : 4))
					fewer++;
			}
			out.push({level: level, fewer: fewer, worstMs: Math.round(worst * 1000)});
		}
		rand = saved.rand;
		GRID_WMAX = saved.w;
		GRID_HMAX = saved.h;
		return out;
	}

	// state compared between a game and its replay (test harness)
	public function debugState():Dynamic {
		var h = 0;
		if (gridData != null)
			for (row in gridData)
				for (n in row)
					h = (h * 31
						+ (n.points == null ? 0 : n.points)
						+ (n.left != null ? 1 : 0)
						+ (n.right != null ? 2 : 0)
						+ (n.top != null ? 4 : 0)
						+ (n.bottom != null ? 8 : 0)) | 0;
		return {
			frame: frameCount,
			score: KadoKadeoManager.kkm.score.get(),
			board: score,
			level: gamelevel,
			time: time,
			state: Type.enumConstructor(state),
			squares: h,
			drawing: currentPath == null ? -1 : currentPath.trigger.type,
			particles: Particle.ALL.length,
			seed: @:privateAccess rand.seed,
		};
	}
	#end
}
