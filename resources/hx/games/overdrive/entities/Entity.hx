package overdrive.entities;

import overdrive.ui.Fx;

// What lives on the road: a Bitmap (its frame changed by its name: anim.FrameManager of the original), its shadow, a speed,
// the squares of 8 px it covers in the grid of the collisions
class Entity extends Sprite {
	public var type:ObjectType;

	public var w:Int;
	public var h:Int;
	public var dx:Float;
	public var dy:Float;

	var floatx:Float;
	var floaty:Float;

	public var protection:Int;
	public var maxHealth(default, set):Float;
	public var health(default, set):Float;
	public var colliding:Bool;
	public var layer:Int;
	public var dead:Bool;
	public var ctrlLock:Int;
	public var spinning:Int;

	var fading:Bool;

	public var currentFrameName(default, null):String;
	public var offset(default, null):IntPoint;
	public var shakeOffset:IntPoint;
	public var bmp:Bitmap;
	public var bmpAdd:Bitmap;

	var loop:Bool;
	var repeatFrame:Int;
	var repeatCount:Int;

	public var needGroundType:Bool;

	// the picture made by the entity, not a frame changed by getFrameName
	var useCustomBD:Bool;
	// the size of its first picture, the one of the entity (the BitmapData of the original kept it for the next frames)
	var bmpW:Int;
	var bmpH:Int;

	var data(get, never):AnimData;

	public var version(default, null):Int;

	public function new(type:ObjectType) {
		super();
		this.type = type;
		useCustomBD = false;
		w = 32;
		h = 64;
		dx = dy = floatx = floaty = 0;
		layer = Level.VEHICLES_DEPTH;
		needGroundType = false;
		colliding = true;
		protection = 0;
		dead = false;
		ctrlLock = 0;
		spinning = 0;
		fading = false;
		maxHealth = 1;
		currentFrameName = null;
		bmpW = bmpH = 0;
		bmp = new Bitmap();
		addChild(bmp);
		offset = new IntPoint();
		shakeOffset = new IntPoint();
		loop = false;
		repeatFrame = repeatCount = 0;
		kcx = kcy = 0;
		version = 0;
		if (data != null) {
			version = Game.random(data.versions);
			setShadow(data.shadowName + (data.name == "struck" && version == 1 ? "1" : "0") + "_shadow", data.shadowOffset);
		}
	}

	public function update(?ground:GroundType) {
		if (ctrlLock > 0) {
			ctrlLock--;
			if (ctrlLock == 0)
				onCtrlUnlock();
		}
		if (spinning > 0) {
			spinning--;
			Fx.instance.tireOil(center.x, bottomRight.y - 8);
			rotation = spinning == 0 ? 0 : Game.random(10) - 5;
		}
		if (protection > 0)
			protection--;

		if (!useCustomBD) {
			var fc = getFrameName();
			if (!dead && fc.name != currentFrameName) {
				var flip = fc.flipped && (data == null || data.flippable);
				if (type == OHarley)
					flip = !flip;
				changeFrame(fc.name, flip);
			}
		}
		if (bmpW > 0) {
			w = bmpW;
			h = bmpH;
		}

		// whole pixels
		floatx += dx;
		floaty += dy;
		while (Math.abs(floatx) > 1) {
			var d = floatx > 0 ? 1 : -1;
			floatx -= d;
			x += d;
		}
		while (Math.abs(floaty) > 1) {
			var d = floaty > 0 ? 1 : -1;
			floaty -= d;
			y += d;
		}

		placeBmp(shakeOffset.x, shakeOffset.y);

		if (fading && !dead) {
			alpha *= 0.9;
			if (alpha < 0.05)
				Level.instance.killEntity(this);
		}
	}

	function onCtrlUnlock() {}

	public function loseControl(duration:Int) {
		ctrlLock = duration;
		spinning = duration;
		dx = Game.sign() * (Game.random(3) + 1);
	}

	function set_maxHealth(h:Float):Float {
		maxHealth = h;
		health = h;
		return h;
	}

	function set_health(h:Float):Float {
		return health = Math.max(Math.min(h, maxHealth), 0);
	}

	public function selfDestruct(dir:Int = 0) {
		health = 0;
		colliding = false;
		protection = 99999;
		dx = Game.SPEED * 0.5 * dir;
		dy = Game.SPEED;
		// burnt
		bmp.colorTransform = new ColorTransform(0.5, 0.5, 0.5);
		Level.instance.addExplosion(center.x, center.y, dx, dy, type == OHarley ? 0 : 1, true);
		fading = true;
		if (version == 666)
			Fx.instance.bossKill(center.x, center.y);
	}

	public function destroy() {
		dead = true;
		node.destroy({children: true});
	}

	// ---------------------------------------------------------------- grid
	var klist:List<Int>;
	var kcx:Int;
	var kcy:Int;

	public function getKeys(xOffset:Int = 0, yOffset:Int = 0):List<Int> {
		var tx = (Std.int(x) + offset.x + xOffset) >> 3;
		var ty = (Std.int(y) + offset.y + yOffset) >> 3;
		if (klist == null)
			klist = new List<Int>();
		else {
			// (kcx, kcy: the last square of the list, like in the original)
			if (tx == kcx && ty == kcy)
				return klist;
			klist.clear();
		}
		for (i in 0...w >> 3)
			for (j in 0...h >> 3) {
				kcx = tx + i;
				kcy = ty + j;
				if (kcx >= 0 && kcy >= 0 && kcx < Level.gridSize.width && kcy < Level.gridSize.height)
					klist.add(kcx | kcy << Game.BIT_OFFSET);
			}
		return klist;
	}

	public function getScreenPos():Point {
		var p = new Point();
		var e:DisplayObject = this;
		while (e.parent != null) {
			p.x += e.x;
			p.y += e.y;
			e = e.parent;
		}
		return p;
	}

	// ---------------------------------------------------------------- pictures
	public function changeFrame(name:String, flipped:Bool = false) {
		currentFrameName = name;
		#if debug
		if (!Frames.has(name))
			trace("no frame " + name);
		#end
		var t = Frames.get(name);
		if (bmpW == 0) {
			bmpW = Std.int(t.orig.width);
			bmpH = Std.int(t.orig.height);
		}
		bmp.setTexture(t, bmpW, bmpH);
		var s = flipped ? -1 : 1;
		if (bmp.scaleX != s) {
			bmp.scaleX = s;
			// (turned at once: its corner goes to the other side)
			bmp.snap();
		}
		bmp.x = (flipped ? bmpW : 0) + offset.x;
	}

	// a picture that does not change
	function setPicture(name:String, w:Int, h:Int) {
		useCustomBD = true;
		bmp.setAnim(name);
		bmpW = this.w = w;
		bmpH = this.h = h;
	}

	function placeBmp(dx:Int, dy:Int) {
		bmp.x = (bmp.scaleX == -1 ? bmpW : 0) + offset.x + dx;
		bmp.y = offset.y + dy;
	}

	public function setOffset(p:IntPoint) {
		offset = p.clone();
		if (bmpAdd != null) {
			bmpAdd.x = offset.x;
			bmpAdd.y = offset.y;
		}
		placeBmp(0, 0);
	}

	function setShadow(name:String, p:IntPoint) {
		bmpAdd = new Bitmap(name);
		bmpAdd.blendMode = BlendMode.MULTIPLY;
		addChildAt(bmpAdd, 0);
		bmpAdd.x = p.x;
		bmpAdd.y = p.y;
	}

	// the number at the end of the frame shown, when it is a frame of `prefix`
	static function frameNumber(frame:String, prefix:String):Int {
		return frame != null && frame.length == prefix.length + 1 && StringTools.startsWith(frame, prefix) ? Std.parseInt(frame.charAt(prefix.length)) : -1;
	}

	// the frame after the one shown in the loop of `prefix` (0 when another animation was shown)
	function nextFrame(prefix:String):String {
		var n = frameNumber(currentFrameName, prefix) + 1;
		return prefix + (Frames.has(prefix + n) ? n : 0);
	}

	// the side of the vehicle by its speed: side<n>, or idle0
	function getFrameName():FrameChange {
		var r = MathEx.ratio(dx, 0, Game.SPEED * 0.3 * 0.6);
		var right = r > 0;
		var n = Math.round(Math.min(1, Math.abs(r)) * data.sideFrames);
		return {name: data.name + version + "_" + (n > 0 ? sideName(n - 1, right) : "idle0"), flipped: right};
	}

	function sideName(n:Int, right:Bool):String {
		return "side" + n + (data.flippable ? "" : right ? "_r" : "_l");
	}

	function get_data():AnimData {
		return Data.vehicle(type);
	}

	public var center(get, never):Point;

	function get_center():Point
		return new Point(x + w / 2 + offset.x, y + h / 2 + offset.y);

	public var topLeft(get, never):Point;

	function get_topLeft():Point
		return new Point(x + offset.x, y + offset.y);

	public var bottomRight(get, never):Point;

	function get_bottomRight():Point
		return new Point(x + w + offset.x, y + h + offset.y);
}

typedef FrameChange = {
	var name:String;
	var flipped:Bool;
}
