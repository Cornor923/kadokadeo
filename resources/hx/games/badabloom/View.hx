package badabloom;

import badabloom.Game;
import mt.kiroukou.fx.BezierMove;
import mt.kiroukou.motion.Tween;

// A board: the island, the roots, the trees, the points of the squares, the clock (and the points of the board, that the
// status bar of Arkadeo showed). The bitmaps of the original, drawn at the size of the squares, are pictures of the sheet
// (one per size of square: "root57", "root50"...).
class View extends Sprite {
	static inline var DP_GRID = 0;
	static inline var DP_FLOORFX = 1;
	static inline var DP_PATH = 2;
	static inline var DP_FLOWERS = 3;
	static inline var DP_SCORE = 4;
	static inline var DP_TREES = 5;
	static inline var DP_PARTICLES = 6;
	static inline var DP_UI = 7;

	static inline var GFX_TILE_SIZE = 50;

	// the labels of gfx.Roots2, in the order of the pictures "root<size>"
	static var ROOTS = ["b", "l", "t", "r", "bt", "lr", "br", "bl", "lt", "rt", "blrt", "blr", "blt", "lrt", "brt"];

	// the left strip, beside the island (stage pixels): the points of the board, at the height of the clock on the right
	static inline var SCORE_X = 46;
	static inline var SCORE_Y = 390;

	// where the score of KadoKadeo is, in its bar under the game (the original: (430, -40), in the bar of Arkadeo)
	static inline var KK_SCORE_X = 560;
	static inline var KK_SCORE_Y = 482;

	var gfxPathMap:Map<String, Null<String>>;
	var gfxRootMap:Map<String, Bitmap>;
	var gfxCrossMap:Map<String, Flower>;
	var gfxTriggerMap:Map<String, Sprite>;
	var gfxScoreMap:Map<String, ScoreField>;
	var gfxBonus:Sprite;

	var depthManager:DepthManager;
	var data:Array<Array<NodeData>>;

	var gfxChrono:TextField;
	var gfxAlarm:Bitmap;
	var gfxHalo:Bitmap;
	var chronoX:Float;
	var chronoY:Float;
	var gfxBoardScore:TextField;
	var shownScore:Int = -1;

	var disposed = false;

	public function new(gridData:Array<Array<NodeData>>) {
		super();

		gfxPathMap = new Map();
		gfxRootMap = new Map();
		gfxCrossMap = new Map();
		gfxTriggerMap = new Map();
		gfxScoreMap = new Map();

		var gfxRoot = new Sprite();
		addChild(gfxRoot);
		depthManager = new DepthManager(gfxRoot);
		data = gridData;

		x = Std.int(.5 * (Cs.VIEW_WIDTH - tile() * Game.GRID_WMAX));
		y = Cs.PADDING_TOP;

		initPathGFX();
		initChrono();
		initBoardScore();
	}

	static inline function tile():Int {
		return Game.TILE_SIZE;
	}

	static inline function tileScale():Float {
		return Game.TILE_SIZE / GFX_TILE_SIZE;
	}

	static inline function key(x:Int, y:Int):String {
		return x + "_" + y;
	}

	inline function getAt(x:Int, y:Int):NodeData {
		return (x < 0 || x >= Game.GRID_WMAX || y < 0 || y >= Game.GRID_HMAX) ? null : data[y][x];
	}

	// a picture of the size of the squares, on the square (i, j)
	function tileBitmap(anim:String, frame:Int, i:Int, j:Int):Bitmap {
		var b = new Bitmap(anim + tile(), frame);
		b.x = i * tile();
		b.y = j * tile();
		return b;
	}

	public function dispose() {
		if (disposed)
			return;
		disposed = true;
		detach();
		node.destroy({children: true});
	}

	// ---------------------------------------------------------------- the clock, the points of the board
	// gfx.Chrono on the right of the island, its text in the middle of its frame (it moved with the size of the squares)
	function initChrono() {
		var left = Cs.VIEW_WIDTH - 193, top = Cs.VIEW_HEIGHT - 110;
		var frame = new Bitmap("chrono");
		frame.x = left;
		frame.y = top;
		depthManager.add(frame, DP_UI);

		chronoX = Std.int(left + Data.CHRONO_W / 2);
		chronoY = Std.int(top + Data.CHRONO_H / 2);
		gfxAlarm = createHalo("alarm");
		gfxHalo = createHalo("halo");

		gfxChrono = createText("cooper20", 0xFFFFCC, chronoX, chronoY - 14);
		depthManager.add(gfxChrono, DP_UI);
	}

	// the GradientGlowFilter of the clock, one picture (at half size) per strength
	function createHalo(anim:String):Bitmap {
		var b = new Bitmap(anim);
		b.x = chronoX;
		b.y = chronoY;
		b.scaleX = b.scaleY = 2;
		b.visible = false;
		depthManager.add(b, DP_UI);
		return b;
	}

	function initBoardScore() {
		var label = createText("cooper14", 0xFFFFCC, SCORE_X - x, SCORE_Y - y);
		label.text = Lang.board;
		depthManager.add(label, DP_UI);
		gfxBoardScore = createText("cooper20", 0xFFFFCC, SCORE_X - x, SCORE_Y - y + 18);
		depthManager.add(gfxBoardScore, DP_UI);
	}

	// a text centred on x
	function createText(font:String, color:Int, x:Float, y:Float):TextField {
		var tf = new TextField(font);
		tf.setWidth(0);
		tf.setAlign("center");
		tf.textColor = color;
		tf.x = Std.int(x);
		tf.y = Std.int(y);
		return tf;
	}

	public function setBoardScore(v:Int) {
		if (v == shownScore)
			return;
		shownScore = v;
		gfxBoardScore.text = Std.string(v);
	}

	// ---------------------------------------------------------------- the effects of the end of a board
	// a thing that flies along a curve from the top left of a square; it stays where it arrives
	function fly(gfx:Bitmap, fromX:Float, fromY:Float, toX:Float, toY:Float, ?onEnd:Void->Void) {
		var from = new Point(fromX, fromY);
		var to = new Point(toX, toY);
		var t0 = new Point(MLib.frandRange(0, Cs.VIEW_WIDTH), MLib.frandRange(to.y, from.y));
		var t1 = new Point(MLib.frandRange(0, Cs.VIEW_WIDTH), MLib.frandRange(to.y, from.y));
		var fx = new BezierMove(gfx, {p: from, t: t0}, {p: to, t: t1});
		fx.update(0);
		Tween.tween(this, MLib.randRange(25, 80)).onUpdate(function(t, k) fx.update(t.getInterpolation())).start().onComplete(function(t) {
			if (onEnd != null)
				onEnd();
		});
		depthManager.add(gfx, DP_PARTICLES);
	}

	public function bonusUnlocked(bonus:Bonus) {
		Fx.whiteBlink([gfxBonus], 20);
		for (i in 0...5) {
			var gfx = new Bitmap("firefly");
			gfx.scaleX = gfx.scaleY = 2;
			gfx.blendMode = ADD;
			fly(gfx, bonus.x * tile(), bonus.y * tile(), chronoX, chronoY, function() Fx.gradientRadiate(gfxHalo, 8));
		}
	}

	public function scoreExplosion() {
		for (k in gfxScoreMap.keys()) {
			var tf = gfxScoreMap.get(k);
			if (tf == null || !tf.unlocked)
				continue;

			var s = k.split("_");
			var rx = Std.parseInt(s[0]) * tile();
			var ry = Std.parseInt(s[1]) * tile();

			Game.me.delayer.addFrame(function() {
				var explosion = new MovieClip(Data.POW);
				explosion.scaleX = explosion.scaleY = tileScale();
				explosion.x = rx + tile() / 2;
				explosion.y = ry + tile() / 2;
				Game.me.delayer.addFrame(function() {
					explosion.detach();
					explosion.dispose();
				}, 19);
				depthManager.add(explosion, DP_PARTICLES);
			}, Seed.randomVfx(20));

			tf.detach();

			for (i in 0...3)
				fly(new Bitmap("firefly"), rx, ry, KK_SCORE_X - x, KK_SCORE_Y - y);
		}
	}

	// ---------------------------------------------------------------- the squares
	function initPathGFX() {
		for (j in 0...Game.GRID_HMAX)
			for (i in 0...Game.GRID_WMAX) {
				var node = getAt(i, j);
				if (node != null && node.points != null) {
					var tf = new ScoreField(node.points);
					tf.setAt(i, j);
					depthManager.add(tf, DP_SCORE);
					gfxScoreMap.set(key(i, j), tf);
				}
			}
	}

	public function removeScoreAt(x:Int, y:Int) {
		var tf = gfxScoreMap.get(key(x, y));
		if (tf != null)
			tf.detach();
		gfxScoreMap.remove(key(x, y));
	}

	public function drawGrid() {
		for (i in 0...Game.GRID_HMAX + 1)
			for (j in -1...Game.GRID_WMAX + 1) {
				if (getAt(j, i) != null) {
					depthManager.add(tileBitmap("grass", 1, j, i), DP_GRID);
					continue;
				}
				var top = getAt(j, i - 1);
				var left = getAt(j - 1, i);
				var right = getAt(j + 1, i);
				if (top == null && left == null && right == null)
					continue;
				var frame = if (getAt(j - 1, i - 1) != null && getAt(j + 1, i - 1) != null) 2;
					else if (getAt(j - 1, i - 1) == null && top != null) 1;
					else if (getAt(j - 1, i + 1) == null && top != null) 3;
					else if (left == null) 4;
					else 5;
				depthManager.add(tileBitmap("cliff", frame, j, i), DP_GRID);
			}
	}

	// a picture in a Sprite (its colour transform), whose y is the top of the bitmap of the original: DepthManager.ysort
	function addTree(pic:Bitmap, top:Float):Sprite {
		var s = new Sprite();
		s.x = pic.x;
		s.y = pic.y + top;
		pic.x = 0;
		pic.y = -top;
		s.addChild(pic);
		depthManager.add(s, DP_TREES);
		depthManager.ysort(DP_TREES);
		return s;
	}

	public function drawBonus(bonus:Bonus) {
		gfxBonus = addTree(tileBitmap("clock", 1, bonus.x, bonus.y), tile() / 2 + Data.CLOCK_TOP * tileScale());
	}

	public function drawTrigger(t:Trigger) {
		var pic = tileBitmap("tree", 1 + t.type, t.x, t.y);
		gfxTriggerMap.set(t.name, addTree(pic, tile() / 2 + 10 + Data.TREE_TOP[t.type] * tileScale()));
	}

	public function drawHighlight(x:Int, y:Int) {
		var fx = new MovieClip(Data.LIGHT);
		fx.scaleX = fx.scaleY = tileScale();
		fx.x = x * tile();
		fx.y = y * tile();
		fx.blendMode = ADD;
		depthManager.add(fx, DP_FLOORFX);
		Game.me.delayer.addFrame(function() {
			fx.detach();
			fx.dispose();
		}, 15);
	}

	// ---------------------------------------------------------------- the paths
	function createLeaf(type:Int, scale:Float):MovieClip {
		var gfx = new MovieClip(Data.LEAF);
		gfx.scaleX = gfx.scaleY = scale;
		gfx.gotoAndStop(1 + type);
		return gfx;
	}

	function addLeaf(p:Particle, gfx:MovieClip) {
		p.addChild(gfx);
		p.onKill = gfx.dispose;
		depthManager.add(p, DP_PARTICLES);
	}

	public function onPathCompleted(path:Path) {
		// the two trees linked: a white flash
		var mcA = gfxTriggerMap.get(path.triggerA.name);
		var mcB = gfxTriggerMap.get(path.triggerB.name);
		Fx.whiteBlink([mcA, mcB], 20);

		var mc = path.trigger == path.triggerA ? mcB : mcA;
		var ox = mc.x;
		var offset = 2;
		mc.x -= offset;
		var side = -1.0;
		Tween.tween(this, 15).onUpdate(function(_, _) mc.x += offset * (side *= -1)).onComplete(function(t) mc.x = ox).start();

		// and leaves
		for (i in 0...15) {
			var gfx = createLeaf(path.trigger.type, MLib.frandRange(0.1, 1.0) * tileScale());
			gfx.rotation = MLib.randRange(0, 180);

			var p = new Particle((path.currentX + .5) * tile(), path.currentY * tile());
			p.life = 100000;
			p.delay = MLib.randRange(0, 15);
			p.dx = MLib.frandRangeSym(1.2);
			p.dy = MLib.frandRange(0, -0.2);
			p.gy = MLib.frandRange(0.01, 0.1);
			p.fl_wind = false;

			p.groundY = (path.currentY + 1) * tile();
			p.bounce = 0.0;
			p.onBounce = function() {
				p.life = 15;
				p.dx = p.dy = p.dr = p.gx = p.gy = 0.0;
				MovieClip.stopAllIn(gfx);
			};
			addLeaf(p, gfx);
		}
	}

	public function onCross(x:Int, y:Int, score:Int) {
		var flower = new Flower(score == Cs.COMPLEX_COMBO ? 1 : 0);
		flower.scaleX = flower.scaleY = tileScale();
		flower.x = x * tile();
		flower.y = y * tile();
		removeCross(x, y);
		gfxCrossMap.set(key(x, y), flower);
		depthManager.add(flower, DP_FLOWERS);

		var tf = new Bitmap("cross", score == Cs.COMPLEX_COMBO ? 2 : 1);
		tf.x = Std.int((x + .5) * tile());
		tf.y = Std.int((y + .5) * tile() - 21);
		depthManager.add(tf, DP_SCORE);
		Game.me.tweenie.create(tf, "y", tf.y - 50, 1000);
		Game.me.tweenie.create(tf, "alpha", 0.1, 2000).onEnd = function() tf.detach();
	}

	function removeCross(x:Int, y:Int) {
		var gfx = gfxCrossMap.get(key(x, y));
		if (gfx != null)
			gfx.dispose();
		gfxCrossMap.remove(key(x, y));
	}

	// the roots of a square: the label of gfx.Roots2 (its sides, in the order b, l, r, t)
	static function getFrameFromState(node:NodeData):Null<String> {
		var s = (node.bottom != null ? "b" : "") + (node.left != null ? "l" : "") + (node.right != null ? "r" : "") + (node.top != null ? "t" : "");
		return s == "" ? null : s;
	}

	public function updatePathGfx() {
		for (j in 0...Game.GRID_HMAX)
			for (i in 0...Game.GRID_WMAX) {
				var node = getAt(i, j);
				if (node == null)
					continue;
				var k = key(i, j);
				var nodeLabel = getFrameFromState(node);
				var currentLabel = gfxPathMap.get(k);
				if (nodeLabel == currentLabel)
					continue;
				if (currentLabel == "blrt")
					removeCross(i, j);
				gfxPathMap.set(k, nodeLabel);

				var root = gfxRootMap.get(k);
				if (root == null) {
					root = tileBitmap("root", 1, i, j);
					gfxRootMap.set(k, root);
					depthManager.add(root, DP_PATH);
				}
				root.visible = nodeLabel != null;
				if (nodeLabel != null)
					root.setAnim("root" + tile(), 1 + ROOTS.indexOf(nodeLabel));

				var score = gfxScoreMap.get(k);
				if (score != null) {
					if (nodeLabel != null)
						score.unlock();
					else
						score.lock();
				}
			}
	}

	// ---------------------------------------------------------------- the slides between two boards
	public function fadeIn(cb:Void->Void) {
		var ox = x;
		x = 1000;
		Game.me.tweenie.create(this, "x", ox, 1000).onEnd = cb;
	}

	// (the original slid a bitmap of the board: nothing moves on it any more)
	public function fadeOut(cb:Void->Void) {
		for (p in Particle.ALL)
			p.onKill = null;
		Particle.ALL = [];
		for (m in MovieClip.all.copy())
			if (isIn(m))
				m.dispose();
		Game.me.tweenie.create(this, "x", -1000, 1000).onEnd = cb;
	}

	function isIn(o:DisplayObject):Bool {
		var p = o;
		while (p != null) {
			if (p == this)
				return true;
			p = p.parent;
		}
		return false;
	}

	// ---------------------------------------------------------------- the mouse
	var tmpGridPos:{x:Int, y:Int};

	// (the original put the position at (-1, -1): a press in the first quarter of the first column or row was lost)
	public function resetMouseGridPos() {
		tmpGridPos = null;
	}

	// the square of a press
	public function pressGridPos(mx:Float, my:Float):{x:Int, y:Int} {
		tmpGridPos = null;
		return getMouseGridPos(mx, my);
	}

	// the square under the mouse (stage pixels), left when the mouse is a quarter of a square out of it
	public function getMouseGridPos(mx:Float, my:Float):{x:Int, y:Int} {
		var tx = (mx - x) / tile();
		var ty = (my - y) / tile();
		if (tmpGridPos == null)
			tmpGridPos = {x: Std.int(tx), y: Std.int(ty)};

		var sensivity = 0.25;
		var dx = tx - tmpGridPos.x;
		var dy = ty - tmpGridPos.y;
		if (dx >= (1 + sensivity) || dx <= sensivity)
			tmpGridPos.x = Std.int(tx);
		if (dy >= (1 + sensivity) || dy <= sensivity)
			tmpGridPos.y = Std.int(ty);
		return tmpGridPos;
	}

	// ---------------------------------------------------------------- one frame of the game
	var lastAlarm:Int = 0;
	var alarmFrame:Int = -1;

	public function update(pathRedraw:Bool) {
		if (pathRedraw)
			updatePathGfx();
		updateChrono();

		// the leaves of the paths being drawn
		if (Game.me.getGameFrame() % 6 != 0)
			return;
		for (path in Game.me.pathMap) {
			if (path.completed)
				continue;
			var cx = path.currentX;
			var cy = path.currentY;
			if (cx < 0 || cy < 0 || (cx == path.trigger.x && cy == path.trigger.y))
				continue;

			var p = new Particle((cx + .5) * tile(), (cy + .5) * tile());
			p.dx = MLib.frandRangeSym(0.8);
			p.dy = MLib.frandRangeSym(0.8);
			p.dr = MLib.frandRangeSym(8);
			addLeaf(p, createLeaf(path.trigger.type, tileScale()));
		}
	}

	function updateChrono() {
		var total = Std.int(Game.me.getTime() / Cs.FPS);
		var minutes = Std.int(total / 60);
		var seconds = total % 60;
		var text = StringTools.lpad(Std.string(minutes), "0", 2) + ":" + StringTools.lpad(Std.string(seconds), "0", 2);
		if (gfxChrono.text != text) {
			gfxChrono.text = text;
			// (given to the glyphs, new with each text)
			gfxChrono.blendMode = gfxChrono.blendMode;
		}

		// the last 15 seconds: a red glow at each second, that fades (the strength 10 of its filter, - 0.5 per frame)
		if (minutes > 0 || seconds > 15)
			return;
		if (seconds != lastAlarm) {
			if (seconds == 15) {
				gfxChrono.blendMode = ADD;
				gfxAlarm.blendMode = ADD;
			}
			alarmFrame = 0;
			lastAlarm = seconds;
		} else if (alarmFrame >= 0)
			alarmFrame++;
		gfxAlarm.visible = alarmFrame >= 0 && alarmFrame < 20;
		if (gfxAlarm.visible)
			gfxAlarm.setAnim("alarm", 1 + alarmFrame);
	}
}

// gfx.Flower: the pink flower (0) or the golden one (1) opens, its particles turned at random
class Flower extends Sprite {
	var petals:MovieClip;
	var pollen:MovieClip;

	public function new(kind:Int) {
		super();
		petals = new MovieClip(kind == 1 ? Data.ROSE_DOREE : Data.ROSE);
		petals.y = Data.FLOWER_Y;
		addChild(petals);
		var at = Data.POLLEN_AT[kind];
		pollen = new MovieClip(Data.POLLEN);
		pollen.x = at[0];
		pollen.y = Data.FLOWER_Y + at[1];
		pollen.rotation = Seed.randVfx() * 360;
		addChild(pollen);
		Game.me.delayer.addFrame(removePollen, at[2]);
	}

	function removePollen() {
		pollen.detach();
		pollen.dispose();
	}

	public function dispose() {
		detach();
		petals.dispose();
		pollen.dispose();
	}
}

// The points of a square: dark until a path crosses it, then lit and higher
class ScoreField extends Sprite {
	public var unlocked(default, null) = false;

	var pic:Bitmap;
	var frame:Int;
	var lockedY:Float;

	public function new(score:Int) {
		super();
		frame = MLib.clamp(Std.int(score / Cs.GRID_POINTS_COEF), 1, 10);
		pic = new Bitmap("points", frame);
		addChild(pic);
		alpha = 0.8;
	}

	public function setAt(i:Int, j:Int) {
		x = Std.int((i + .5) * Game.TILE_SIZE);
		lockedY = y = (j + .5) * Game.TILE_SIZE;
	}

	public function unlock() {
		pic.setAnim("pointsOn", frame);
		unlocked = true;
		Game.me.tweenie.create(this, "y", lockedY - 0.75 * Game.TILE_SIZE, 500);
	}

	public function lock() {
		pic.setAnim("points", frame);
		unlocked = false;
		Game.me.tweenie.create(this, "y", lockedY, 500);
	}
}
