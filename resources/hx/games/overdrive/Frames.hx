package overdrive;

import pixi.core.textures.Texture;

// The frames of the atlases by their name (anim.FrameManager of the original): the pictures of the sheets of the game
class Frames {
	static var names:Map<String, Bool> = null;
	static var parts:Map<String, Texture> = new Map();

	public static function init(sheets:Array<Dynamic>) {
		names = new Map();
		parts = new Map();
		for (s in sheets)
			for (n in Reflect.fields(s.textures))
				names.set(n, true);
	}

	public static inline function has(name:String):Bool {
		return names.exists(name + ".png");
	}

	public static inline function get(name:String):Texture {
		return Tex.one(name);
	}

	// the part of a picture used as a texture of the ground
	public static function part(name:String, x:Int, y:Int, w:Int, h:Int):Texture {
		var k = name + ":" + x + ":" + y;
		var t = parts.get(k);
		if (t == null) {
			t = BitmapData.subTexture(get(name), new Rectangle(x, y, w, h));
			parts.set(k, t);
		}
		return t;
	}

	// a frame drawn into a picture, centred on (x, y); at whole pixels, like Flash without smoothing
	public static function draw(target:BitmapData, name:String, x:Float, y:Float) {
		var t = get(name);
		target.drawFrame(t, Math.round(x - t.orig.width / 2), Math.round(y - t.orig.height / 2));
	}

	// the same in MULTIPLY, centred
	public static function multiply(target:BitmapData, name:String, x:Float, y:Float) {
		var t = get(name);
		var m = new Matrix();
		m.translate(Math.round(x - t.orig.width / 2), Math.round(y - t.orig.height / 2));
		target.draw(BitmapData.fromTexture(t), m, null, BlendMode.MULTIPLY);
	}
}
