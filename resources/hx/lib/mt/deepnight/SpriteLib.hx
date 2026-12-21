package mt.deepnight;

#if flash
import Texture;

/** SPRITE ********************************************************************************************/
class DSprite extends flash.display.Sprite {
	public static var ALL:List<DSprite> = new List();

	public var lib:Null<SpriteLib>;
	public var libGroup:Null<String>;
	public var frame:Int;

	var pt0:flash.geom.Point;

	public var centerX:Float;
	public var centerY:Float;

	var animStep:Int;
	var animCpt:Float;
	var animId:Null<String>;
	var anim:Null<SpriteAnimation>;
	var animPlays:Int;

	public var onEndAnim:Null<Void->Void>;
	public var onLoopAnim:Null<Void->Void>;
	public var fl_killOnEndPlay:Bool;
	public var defaultAnim:Null<String>;

	var fl_update:Bool;

	public function new(?l:SpriteLib, ?g:String, ?frame = 0) {
		super();
		lib = l;
		libGroup = g;
		if (lib != null) {
			centerX = lib.defaultCenterX;
			centerY = lib.defaultCenterY;
		} else
			centerX = centerY = 0;
		animCpt = 0;
		fl_killOnEndPlay = false;
		pt0 = new flash.geom.Point(0, 0);
		cacheAsBitmap = false;
		setFrame(frame);
	}

	public override function toString() {
		return "DSprite " + libGroup + "[" + frame + "]";
	}

	public function changeSource(lib:SpriteLib, libGroup:String, ?frame = 0) {
		this.lib = lib;
		this.libGroup = libGroup;
		setFrame(frame);
	}

	public inline function setFrame(f) {
		frame = f;
		redraw();
	}

	public inline function setCenter(cx, cy) {
		centerX = cx;
		centerY = cy;
		redraw();
	}

	public inline function redraw() {
		graphics.clear();
		if (libGroup != null) {
			lib.drawIntoGraphics(graphics, libGroup, frame, centerX, centerY);
			graphics.endFill();
		}
	}

	public inline function getFrame() {
		return frame;
	}

	public inline function totalFrames() {
		return lib.getGroup(libGroup).length;
	}

	inline function startUpdates() {
		if (!fl_update)
			ALL.push(this);
		fl_update = true;
	}

	inline function stopUpdates() {
		if (fl_update)
			ALL.remove(this);
		fl_update = false;
	}

	inline public function destroy() {
		if (parent != null)
			parent.removeChild(this);
		stopUpdates();
	}

	public function stopAnim(frame:Int) {
		anim = null;
		animId = null;
		setFrame(frame);
		stopUpdates();
		if (defaultAnim != null)
			playAnim(defaultAnim);
	}

	public function playAnim(id:String, ?plays = 999999) {
		if (id == animId)
			return;
		animId = id;
		animCpt = 0;
		animStep = 0;
		animPlays = plays;
		anim = lib.getAnim(id);
		startUpdates();
		setFrame(anim.frames[0]);
	}

	public inline function offsetAnimFrame() {
		animStep = Std.random(anim.frames.length);
	}

	public inline function isPlaying(id) {
		return animId == id;
	}

	public inline function hasAnim() {
		return animId != null;
	}

	public inline function nextAnimFrame() {
		animCpt = 9999999;
		updateAnim();
	}

	inline function getStepDuration() {
		return anim == null ? 0 : (animStep < anim.durations.length ? anim.durations[animStep] : anim.durations[anim.durations.length - 1]);
	}

	function updateAnim(?tmod = 1.0) { // requis seulement en cas d'anim
		if (anim == null)
			return;
		animCpt += tmod;

		var duration = getStepDuration();
		do {
			if (animCpt > duration) {
				animCpt -= duration;
				if (animStep + 1 >= anim.frames.length) {
					animStep = 0;
					animPlays--;
					if (animPlays <= 0) {
						if (fl_killOnEndPlay)
							destroy();
						else
							stopAnim(0);
						if (onEndAnim != null) {
							var cb = onEndAnim;
							onEndAnim = null;
							cb();
						}
					} else {
						setFrame(anim.frames[0]);
						if (onLoopAnim != null)
							onLoopAnim();
					}
				} else {
					animStep++;
					setFrame(anim.frames[animStep]);
				}
			}
			duration = getStepDuration();
		} while (anim != null && animCpt > duration);
	}

	public static inline function updateAll(?tmod = 1.0) {
		var all = ALL;
		for (s in all)
			s.updateAnim(tmod);
	}
}

/** LIBRARY ********************************************************************************************/
typedef SpriteAnimation = {frames:Array<Int>, durations:Array<Int>};

class SpriteLib {
	public var bmp:BitmapData;

	var groups:Hash<Array<flash.geom.Rectangle>>;
	var anims:Hash<SpriteAnimation>;
	var lastGroup:Null<String>;
	var frameRandDraw:Hash<Array<Int>>;

	public var defaultCenterX:Float;
	public var defaultCenterY:Float;

	var sliceUnitX:Int;
	var sliceUnitY:Int;

	public function new(bd:BitmapData) {
		bmp = bd;
		groups = new Hash();
		anims = new Hash();
		frameRandDraw = new Hash();
		lastGroup = null;
		defaultCenterX = 0.5;
		defaultCenterY = 1;
		setUnit(1);
	}

	public function setUnit(ux:Int, ?uy:Null<Int>) {
		sliceUnitX = ux;
		sliceUnitY = if (uy == null) ux else uy;
	}

	public function setDefaultCenter(cx, cy) {
		defaultCenterX = cx;
		defaultCenterY = cy;
	}

	public inline function getGroup(?k:String) {
		if (k == null) {
			k = lastGroup;
			if (lastGroup == null)
				throw "No group selected previously";
		}
		return if (groups.exists(k)) groups.get(k); else throw "Unknown group " + k;
	}

	public inline function getGroups() {
		return groups;
	}

	public inline function getAnim(id) {
		return anims.get(id);
	}

	public inline function getAnimDuration(id) {
		var a = getAnim(id);
		var d = 0;
		for (f in 0...a.frames.length)
			d += f >= a.durations.length ? a.durations[a.durations.length - 1] : a.durations[f];
		return d;
	}

	public inline function setGroup(k:String) {
		lastGroup = k;
		if (!groups.exists(k))
			groups.set(k, new Array());
		return getGroup();
	}

	public function setAnim(animId:String, ?baseFrame:Int, frames:Array<Int>, durations:Array<Int>) {
		var frames = frames.copy();
		var durations = durations.copy();
		if (baseFrame != null)
			for (i in 0...frames.length)
				frames[i] += baseFrame;
		anims.set(animId, {
			frames: frames,
			durations: durations,
		});
	}

	public inline function setWeights(?k:String, weights:Array<Int>) {
		if (k == null)
			k = lastGroup;
		if (!frameRandDraw.exists(k))
			frameRandDraw.set(k, new Array());

		var a = frameRandDraw.get(k);
		for (f in 0...weights.length)
			for (i in 0...weights[f])
				a.push(f);
	}

	public inline function getRectangle(k:String, ?frame = 0) {
		return getGroup(k)[frame];
	}

	public inline function getRandomFrame(k:String, ?randFunc:Int->Int) {
		if (randFunc == null)
			randFunc = Std.random;

		return if (frameRandDraw.exists(k)) {
			var a = frameRandDraw.get(k);
			a[randFunc(a.length)];
		} else randFunc(countFrames(k));
	}

	public inline function countFrames(k:String) {
		return getGroup(k).length;
	}

	public inline function exists(k, ?frame = 0) {
		if (!groups.exists(k))
			return false;
		else if (frame >= getGroup(k).length)
			return false;
		else
			return true;
	}

	public inline function getSprite(k:String, ?frame = 0):DSprite {
		return new DSprite(this, k, frame);
	}

	public inline function getSpriteAnimated(k:String, animId:String, ?plays = 9999999):DSprite {
		var s = new DSprite(this, k);
		s.playAnim(animId, plays);
		return s;
	}

	public inline function getSpriteRandom(k:String, ?randFunc:Int->Int):DSprite {
		return getSprite(k, getRandomFrame(k, randFunc));
	}

	public inline function getMC(k:String, ?frame = 0, ?centerX, ?centerY):flash.display.MovieClip {
		var mc = new flash.display.MovieClip();
		drawIntoGraphics(mc.graphics, k, frame, centerX, centerY);
		return mc;
	}

	public inline function drawIntoGraphics(g:flash.display.Graphics, k:String, ?frame = 0, ?centerX, ?centerY) {
		if (centerX == null)
			centerX = defaultCenterX;
		if (centerY == null)
			centerY = defaultCenterY;
		var rect = getRectangle(k, frame);
		var m = new Matrix();
		m.translate(Std.int(-rect.x - centerX * rect.width), Std.int(-rect.y - centerY * rect.height));
		g.beginBitmapFill(bmp, m, false, false);
		g.drawRect(Std.int(-centerX * rect.width), Std.int(-centerY * rect.height), rect.width, rect.height);
		g.endFill();
	}

	public inline function drawIntoBitmap(bd:Texture, x:Int, y:Int, k:String, ?frame = 0, ?centerX, ?centerY) {
		if (centerX == null)
			centerX = defaultCenterX;
		if (centerY == null)
			centerY = defaultCenterY;
		var r = getRectangle(k, frame);
		bd.copyPixels(bmp, r, new flash.geom.Point(x - Std.int(r.width * centerX), y - Std.int(r.height * centerY)), true);
	}

	public function getBitmapData(k:String, ?frame = 0, ?padding = 0) {
		var r = getRectangle(k, frame);
		var bd = new BitmapData(Std.int(r.width + padding * 2), Std.int(r.height + padding * 2), true, 0x0);
		drawIntoBitmap(bd, padding, padding, k, frame, 0, 0);
		return bd;
	}

	public inline function paintIntoBitmap(k:String, ?idx:Null<Int> = 0, bd:BitmapData, pt:flash.geom.Point) {
		bd.copyPixels(bmp, getGroup(k)[idx], pt, true);
	}

	public function slice(?group:String, x:Int, y:Int, w:Int, h:Int, ?repeatX = 1, ?repeatY = 1) {
		var g = if (group == null) getGroup() else setGroup(group);
		for (iy in 0...repeatY)
			for (ix in 0...repeatX)
				g.push(new flash.geom.Rectangle(x + ix * w, y + iy * h, w, h));
	}

	public function sliceUnit(?group:String, xu:Int, yu:Int, ?repeatX = 1, ?repeatY = 1) {
		var g = if (group == null) getGroup() else setGroup(group);
		for (iy in 0...repeatY)
			for (ix in 0...repeatX)
				g.push(new flash.geom.Rectangle(xu * sliceUnitX + ix * sliceUnitX, yu * sliceUnitY + iy * sliceUnitY, sliceUnitX, sliceUnitY));
	}

	public function sliceUnitCustom(?group:String, xu:Int, yu:Int, w:Int, h:Int, ?repeatX = 1, ?repeatY = 1) {
		var g = if (group == null) getGroup() else setGroup(group);
		for (iy in 0...repeatY)
			for (ix in 0...repeatX)
				g.push(new flash.geom.Rectangle(xu * sliceUnitX + ix * w, yu * sliceUnitY + iy * h, w, h));
	}

	public function sliceWithMultipleKeys(keys:Array<String>, x:Int, y:Int, w:Int, h:Int, ?repeatX = 1, ?repeatY = 1) {
		if (keys.length != repeatX * repeatY)
			throw "Invalid number of keys";
		for (iy in 0...repeatY)
			for (ix in 0...repeatX) {
				var k = keys.shift();
				setGroup(k);
				getGroup().push(new flash.geom.Rectangle(x + ix * w, y + iy * h, w, h));
			}
	}
}

#elseif (js && !macro)
/**
 * (arkadeo, the AS3 games) DSprite on the AS3 display list of arkadeo: a Sprite and its child Bitmap `bmp` showing a frame
 * of the sheet, where the original drew the frame into its graphics (a bitmap fill of the frame at the centre, whole
 * pixels). The frame is a texture cut from the picture of the sheet, the same texture for every sprite showing it
 * (SpriteLib.getTexture). ALL is a List like the original's: the anims advance in updateAll.
 */
class DSprite extends arkadeo.Sprite {
	public static var ALL:List<DSprite> = new List();

	public var lib:Null<SpriteLib>;
	public var libGroup:Null<String>;
	public var frame:Int;

	public var centerX:Float;
	public var centerY:Float;

	var bmp:arkadeo.Bitmap;
	// (SpriteLib.bakeColours) the colour transform drawn in the frame instead of a filter (applyColour)
	var bakedColour:Null<arkadeo.ColorTransform>;

	var animStep:Int;
	var animCpt:Float;
	var animId:Null<String>;
	var anim:Null<SpriteAnimation>;
	var animPlays:Int;

	public var onEndAnim:Null<Void->Void>;
	public var onLoopAnim:Null<Void->Void>;
	public var fl_killOnEndPlay:Bool;
	public var defaultAnim:Null<String>;

	var fl_update:Bool;

	public function new(?l:SpriteLib, ?g:String, ?frame = 0) {
		super();
		lib = l;
		libGroup = g;
		bmp = new arkadeo.Bitmap();
		addChild(bmp);
		if (lib != null) {
			centerX = lib.defaultCenterX;
			centerY = lib.defaultCenterY;
		} else
			centerX = centerY = 0;
		animCpt = 0;
		animStep = 0;
		animPlays = 0;
		fl_update = false;
		fl_killOnEndPlay = false;
		setFrame(frame);
	}

	public function toString() {
		return "DSprite " + libGroup + "[" + frame + "]";
	}

	public function changeSource(lib:SpriteLib, libGroup:String, ?frame = 0) {
		this.lib = lib;
		this.libGroup = libGroup;
		setFrame(frame);
	}

	public inline function setFrame(f) {
		frame = f;
		redraw();
	}

	public inline function setCenter(cx, cy) {
		centerX = cx;
		centerY = cy;
		redraw();
	}

	// (drawIntoGraphics: the frame at (Std.int(-centerX * width), Std.int(-centerY * height)))
	public function redraw() {
		if (libGroup == null) {
			bmp.setTexture(pixi.core.textures.Texture.EMPTY, 0, 0);
			return;
		}
		var r = lib.getRectangle(libGroup, frame);
		var t:Dynamic = bakedColour != null ? lib.getColourTexture(libGroup, frame, bakedColour) : lib.getTexture(libGroup, frame);
		// (no room left for the colours of the sheet: the filter)
		if (t == null) {
			applyColour();
			return;
		}
		bmp.setTexture(t, r.width, r.height);
		bmp.x = Std.int(-centerX * r.width);
		bmp.y = Std.int(-centerY * r.height);
	}

	// A colour transform with colour offsets is a ColorMatrixFilter (DisplayObject.applyColour): a filter pass for each
	// sprite at each display, a new filter at each change (Battle Sheep: mt.fx.Radiate at every frame on the hundreds of
	// animals leaving a skating rink or a drinking trough). With SpriteLib.bakeColours, the frame drawn once through the
	// same filter into a texture of the SpriteLib, shared by every sprite showing that frame in that colour: the same
	// pixels, and the sprites drawn in one batch. Kept as a filter when the sprite shows more than its frame (another
	// child, filters, a blend mode), its colour on them all, or while it is shown faded (the filter colours the frame drawn
	// with its alpha: a colour above white stays brighter, the animals fading out at the end of a level): its alpha, the
	// one of the previous Flash frame and the one shown at the previous step (the displays between them interpolate).
	override function applyColour() {
		bakedColour = null;
		if (bakes()) {
			bakedColour = ct;
			node.tint = 0xFFFFFF;
			if (ctFilter != null) {
				ctFilter = null;
				pixiFilters();
			}
		} else
			super.applyColour();
		redraw();
	}

	function bakes():Bool {
		var c = ct;
		return lib != null && lib.bakeColours && !lib.coloursFull && c != null && (c.redOffset != 0 || c.greenOffset != 0 || c.blueOffset != 0)
			&& valpha >= 1 && oalpha >= 1 && node._curState.alpha >= 1 && children.length == 1 && flts.length == 0
			&& blend == arkadeo.BlendMode.NORMAL;
	}

	// (the colour drawn again when it changes between the frame and the filter)
	inline function checkBake() {
		if (bakes() != (bakedColour != null))
			applyColour();
	}

	override function set_alpha(v:Float) {
		super.set_alpha(v);
		checkBake();
		return v;
	}

	override public function addChildAt(o:arkadeo.DisplayObject, i:Int):arkadeo.DisplayObject {
		super.addChildAt(o, i);
		checkBake();
		return o;
	}

	override function set_filters(f:Array<arkadeo.BitmapFilter>) {
		super.set_filters(f);
		checkBake();
		return f;
	}

	override function set_blendMode(b:arkadeo.BlendMode) {
		super.set_blendMode(b);
		checkBake();
		return b;
	}

	public inline function getFrame() {
		return frame;
	}

	public inline function totalFrames() {
		return lib.getGroup(libGroup).length;
	}

	inline function startUpdates() {
		if (!fl_update)
			ALL.push(this);
		fl_update = true;
	}

	inline function stopUpdates() {
		if (fl_update)
			ALL.remove(this);
		fl_update = false;
	}

	public function destroy() {
		if (parent != null)
			parent.removeChild(this);
		stopUpdates();
	}

	public function stopAnim(frame:Int) {
		anim = null;
		animId = null;
		setFrame(frame);
		stopUpdates();
		if (defaultAnim != null)
			playAnim(defaultAnim);
	}

	public function playAnim(id:String, ?plays = 999999) {
		if (id == animId)
			return;
		animId = id;
		animCpt = 0;
		animStep = 0;
		animPlays = plays;
		anim = lib.getAnim(id);
		startUpdates();
		setFrame(anim.frames[0]);
	}

	// (visual random: the effects random of KadoKadeo)
	public inline function offsetAnimFrame() {
		animStep = kado.Seed.randomVfx(anim.frames.length);
	}

	public inline function isPlaying(id) {
		return animId == id;
	}

	public inline function hasAnim() {
		return animId != null;
	}

	public inline function nextAnimFrame() {
		animCpt = 9999999;
		updateAnim();
	}

	inline function getStepDuration() {
		return anim == null ? 0 : (animStep < anim.durations.length ? anim.durations[animStep] : anim.durations[anim.durations.length - 1]);
	}

	function updateAnim(?tmod = 1.0) {
		if (anim == null)
			return;
		animCpt += tmod;

		var duration = getStepDuration();
		do {
			if (animCpt > duration) {
				animCpt -= duration;
				if (animStep + 1 >= anim.frames.length) {
					animStep = 0;
					animPlays--;
					if (animPlays <= 0) {
						if (fl_killOnEndPlay)
							destroy();
						else
							stopAnim(0);
						if (onEndAnim != null) {
							var cb = onEndAnim;
							onEndAnim = null;
							cb();
						}
					} else {
						setFrame(anim.frames[0]);
						if (onLoopAnim != null)
							onLoopAnim();
					}
				} else {
					animStep++;
					setFrame(anim.frames[animStep]);
				}
			}
			duration = getStepDuration();
		} while (anim != null && animCpt > duration);
	}

	public static function updateAll(?tmod = 1.0) {
		for (s in ALL)
			s.updateAnim(tmod);
	}
}

/** LIBRARY ********************************************************************************************/
typedef SpriteAnimation = {frames:Array<Int>, durations:Array<Int>};

/**
 * (arkadeo) the sheet: a picture of the spritesheet of the game (a texture of arkadeo.Tex) or an arkadeo.BitmapData, cut
 * by the slices of the game into textures made once per frame (getTexture)
 */
class SpriteLib {
	var base:Dynamic;
	var groups:Map<String, Array<arkadeo.Rectangle>>;
	var anims:Map<String, SpriteAnimation>;
	var lastGroup:Null<String>;
	var frameRandDraw:Map<String, Array<Int>>;
	var textures:Map<String, Array<Dynamic>>;

	// the colour transforms with colour offsets of its sprites drawn in their frames (DSprite.applyColour), on pages of
	// COLOUR_PAGE x COLOUR_PAGE texels of the sheet, at most COLOUR_PAGES (then the filters again: coloursFull)
	public var bakeColours:Bool;
	public var coloursFull(default, null):Bool;

	static inline var COLOUR_PAGE = 512;
	static inline var COLOUR_PAGES = 8;

	var colours:Map<String, Dynamic>;
	var colourPages:Array<Dynamic>;
	var colourX:Int;
	var colourY:Int;
	var colourRow:Int;

	public var defaultCenterX:Float;
	public var defaultCenterY:Float;

	var sliceUnitX:Int;
	var sliceUnitY:Int;

	public function new(sheet:Dynamic) {
		base = Std.isOfType(sheet, arkadeo.BitmapData) ? (cast sheet : arkadeo.BitmapData).getTexture() : sheet;
		bakeColours = false;
		coloursFull = false;
		colours = new Map();
		colourPages = [];
		colourX = colourY = colourRow = 0;
		groups = new Map();
		anims = new Map();
		frameRandDraw = new Map();
		textures = new Map();
		lastGroup = null;
		defaultCenterX = 0.5;
		defaultCenterY = 1;
		setUnit(1);
	}

	public function setUnit(ux:Int, ?uy:Null<Int>) {
		sliceUnitX = ux;
		sliceUnitY = if (uy == null) ux else uy;
	}

	public function setDefaultCenter(cx, cy) {
		defaultCenterX = cx;
		defaultCenterY = cy;
	}

	public inline function getGroup(?k:String) {
		if (k == null) {
			k = lastGroup;
			if (lastGroup == null)
				throw "No group selected previously";
		}
		return if (groups.exists(k)) groups.get(k); else throw "Unknown group " + k;
	}

	public inline function getGroups() {
		return groups;
	}

	public inline function getAnim(id) {
		return anims.get(id);
	}

	public function getAnimDuration(id) {
		var a = getAnim(id);
		var d = 0;
		for (f in 0...a.frames.length)
			d += f >= a.durations.length ? a.durations[a.durations.length - 1] : a.durations[f];
		return d;
	}

	public inline function setGroup(k:String) {
		lastGroup = k;
		if (!groups.exists(k))
			groups.set(k, new Array());
		return getGroup();
	}

	public function setAnim(animId:String, ?baseFrame:Int, frames:Array<Int>, durations:Array<Int>) {
		var frames = frames.copy();
		var durations = durations.copy();
		if (baseFrame != null)
			for (i in 0...frames.length)
				frames[i] += baseFrame;
		anims.set(animId, {
			frames: frames,
			durations: durations,
		});
	}

	public function setWeights(?k:String, weights:Array<Int>) {
		if (k == null)
			k = lastGroup;
		if (!frameRandDraw.exists(k))
			frameRandDraw.set(k, new Array());

		var a = frameRandDraw.get(k);
		for (f in 0...weights.length)
			for (i in 0...weights[f])
				a.push(f);
	}

	public inline function getRectangle(k:String, ?frame = 0) {
		return getGroup(k)[frame];
	}

	// the texture of a frame (made once: every sprite showing this frame shares it)
	public function getTexture(k:String, ?frame = 0):Dynamic {
		var a = textures.get(k);
		if (a == null) {
			a = [];
			textures.set(k, a);
		}
		var t = a[frame];
		if (t == null) {
			var r = getGroup(k)[frame];
			t = r == null ? pixi.core.textures.Texture.EMPTY : sheetPart(r);
			a[frame] = t;
		}
		return t;
	}

	// the frame k of the group through the colour transform c (its multipliers and offsets, the alpha apart: the matrix of
	// DisplayObject.applyColour), drawn by PIXI's ColorMatrixFilter at the resolution of the sheet into a page, at the place
	// of a frame of the same size: the same texture coordinates as the frame (sheetPart). Made once for every colour (the
	// colours of mt.fx.Radiate come back at each turn: the same key, to 1e-6); null when the pages are full
	public function getColourTexture(k:String, frame:Int, c:arkadeo.ColorTransform):Dynamic {
		var key = k + "/" + frame + "/" + colourKey(c.redMultiplier) + "/" + colourKey(c.greenMultiplier) + "/" + colourKey(c.blueMultiplier) + "/"
			+ colourKey(c.redOffset) + "/" + colourKey(c.greenOffset) + "/" + colourKey(c.blueOffset);
		var t = colours.get(key);
		if (t != null)
			return t;
		var src:Dynamic = getTexture(k, frame);
		var trim:Dynamic = src.trim;
		// (nothing drawn: an empty part of the sheet)
		if (trim == null || trim.width <= 0 || trim.height <= 0)
			return src;
		// (a texel between two frames)
		var w = Math.ceil(src.orig.width) + 1, h = Math.ceil(src.orig.height) + 1;
		if (w > COLOUR_PAGE || h > COLOUR_PAGE) {
			coloursFull = true;
			return null;
		}
		if (colourX + w > COLOUR_PAGE) {
			colourX = 0;
			colourY += colourRow;
			colourRow = 0;
		}
		if (colourPages.length == 0 || colourY + h > COLOUR_PAGE) {
			if (colourPages.length == COLOUR_PAGES) {
				coloursFull = true;
				return null;
			}
			var bt:Dynamic = src.baseTexture;
			colourPages.push(js.Syntax.code("PIXI.RenderTexture.create({width: {0}, height: {0}, scaleMode: {1}, resolution: {2}})", COLOUR_PAGE, bt.scaleMode,
				bt.resolution));
			colourX = colourY = colourRow = 0;
		}
		var page:Dynamic = colourPages[colourPages.length - 1];
		var f:Dynamic = new arkadeo.ColorMatrixFilter([
			c.redMultiplier, 0, 0, 0, c.redOffset,
			0, c.greenMultiplier, 0, 0, c.greenOffset,
			0, 0, c.blueMultiplier, 0, c.blueOffset,
			0, 0, 0, 1, 0
		]).toPixi();
		f.resolution = page.baseTexture.resolution;
		var s:Dynamic = js.Syntax.code("new PIXI.Sprite({0})", src);
		s.position.set(colourX, colourY);
		s.filters = [f];
		var renderer:Dynamic = kado.KadoKadeoManager.kkm.renderer;
		renderer.render(s, {renderTexture: page, clear: false});
		s.destroy();
		t = js.Syntax.code("new PIXI.Texture({0}.baseTexture, new PIXI.Rectangle({1} + {3}.x, {2} + {3}.y, {3}.width, {3}.height), {4}.orig.clone(), {3}.clone())",
			page, colourX, colourY, trim, src);
		colours.set(key, t);
		colourX += w;
		colourRow = Std.int(Math.max(colourRow, h));
		return t;
	}

	static inline function colourKey(v:Float):Float {
		return Math.round(v * 1e6);
	}

	// the pages of the colours (the end of the game)
	public function disposeColours() {
		for (p in colourPages)
			p.destroy(true);
		colourPages = [];
		colours = new Map();
		coloursFull = false;
		colourX = colourY = colourRow = 0;
	}

	// the part r of the sheet (in the space of its original frame: the trim of a packed frame kept, nothing where the
	// packer cut transparent pixels away), pulled in by 1/64 of a texel on every side: the slices of a sheet touch each
	// other, the next one is never read at a screen scale of 125 or 150 %
	function sheetPart(r:arkadeo.Rectangle):Dynamic {
		var t = base, e = 1 / 64;
		var trimX:Float = t.trim != null ? t.trim.x : 0.0, trimY:Float = t.trim != null ? t.trim.y : 0.0;
		var x0 = Math.max(r.x, trimX), y0 = Math.max(r.y, trimY);
		var x1 = Math.min(r.x + r.width, trimX + t.frame.width), y1 = Math.min(r.y + r.height, trimY + t.frame.height);
		var orig = js.Syntax.code("new PIXI.Rectangle(0, 0, {0}, {1})", r.width, r.height);
		if (x1 <= x0 || y1 <= y0)
			return js.Syntax.code("new PIXI.Texture({0}.baseTexture, new PIXI.Rectangle({0}.frame.x, {0}.frame.y, 1, 1), {1}, new PIXI.Rectangle(0, 0, 0, 0))", t,
				orig);
		var w = x1 - x0 - 2 * e, h = y1 - y0 - 2 * e;
		var frame = js.Syntax.code("new PIXI.Rectangle({0}, {1}, {2}, {3})", t.frame.x + x0 - trimX + e, t.frame.y + y0 - trimY + e, w, h);
		var trim = js.Syntax.code("new PIXI.Rectangle({0}, {1}, {2}, {3})", x0 - r.x + e, y0 - r.y + e, w, h);
		return js.Syntax.code("new PIXI.Texture({0}.baseTexture, {1}, {2}, {3})", t, frame, orig, trim);
	}

	// (visual random by default: the effects random of KadoKadeo)
	public function getRandomFrame(k:String, ?randFunc:Int->Int) {
		if (randFunc == null)
			randFunc = kado.Seed.randomVfx;

		return if (frameRandDraw.exists(k)) {
			var a = frameRandDraw.get(k);
			a[randFunc(a.length)];
		} else randFunc(countFrames(k));
	}

	public inline function countFrames(k:String) {
		return getGroup(k).length;
	}

	public function exists(k, ?frame = 0) {
		if (!groups.exists(k))
			return false;
		else if (frame >= getGroup(k).length)
			return false;
		else
			return true;
	}

	public inline function getSprite(k:String, ?frame = 0):DSprite {
		return new DSprite(this, k, frame);
	}

	public inline function getSpriteAnimated(k:String, animId:String, ?plays = 9999999):DSprite {
		var s = new DSprite(this, k);
		s.playAnim(animId, plays);
		return s;
	}

	public inline function getSpriteRandom(k:String, ?randFunc:Int->Int):DSprite {
		return getSprite(k, getRandomFrame(k, randFunc));
	}

	public function slice(?group:String, x:Int, y:Int, w:Int, h:Int, ?repeatX = 1, ?repeatY = 1) {
		var g = if (group == null) getGroup() else setGroup(group);
		for (iy in 0...repeatY)
			for (ix in 0...repeatX)
				g.push(new arkadeo.Rectangle(x + ix * w, y + iy * h, w, h));
	}

	public function sliceUnit(?group:String, xu:Int, yu:Int, ?repeatX = 1, ?repeatY = 1) {
		var g = if (group == null) getGroup() else setGroup(group);
		for (iy in 0...repeatY)
			for (ix in 0...repeatX)
				g.push(new arkadeo.Rectangle(xu * sliceUnitX + ix * sliceUnitX, yu * sliceUnitY + iy * sliceUnitY, sliceUnitX, sliceUnitY));
	}

	public function sliceUnitCustom(?group:String, xu:Int, yu:Int, w:Int, h:Int, ?repeatX = 1, ?repeatY = 1) {
		var g = if (group == null) getGroup() else setGroup(group);
		for (iy in 0...repeatY)
			for (ix in 0...repeatX)
				g.push(new arkadeo.Rectangle(xu * sliceUnitX + ix * w, yu * sliceUnitY + iy * h, w, h));
	}

	public function sliceWithMultipleKeys(keys:Array<String>, x:Int, y:Int, w:Int, h:Int, ?repeatX = 1, ?repeatY = 1) {
		if (keys.length != repeatX * repeatY)
			throw "Invalid number of keys";
		for (iy in 0...repeatY)
			for (ix in 0...repeatX) {
				var k = keys.shift();
				setGroup(k);
				getGroup().push(new arkadeo.Rectangle(x + ix * w, y + iy * h, w, h));
			}
	}
}
#end
