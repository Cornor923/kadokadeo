package cataclismo.ui;

// A text field of the symbols of the original (gfx.ScorePointer, gfx.Bonus, gfx.Tip) with the black outline of its
// placement (GlowFilter(0, 1, 3, 3, 20)): the text and its outline drawn once into one picture, so that it fades as a whole
// like in Flash. Drawn at 2 px per Flash pixel, each different text once per game.
class Label extends Bitmap {
	static inline var RES = 2;

	static var cache:Map<String, BitmapData> = new Map();

	// font: "rocks" | "arial" (Data.fonts); field: its place in the symbol (Data); align: which part of the text is at field.x
	public function new(font:String, str:String, field:{x:Float, y:Float, w:Float, size:Float, color:Int}, align:String) {
		super();
		var tf = new TextField(font);
		tf.textColor = field.color;
		tf.multiline = tf.wordWrap = align == "center";
		// (sizes of the glyphs: 70 px for rocks, 32 px for arial)
		var k = field.size * RES / (font == "rocks" ? 70 : 32);
		tf.width = field.w * RES / k + 4;
		tf.text = str;
		// (the centred text: its box is as wide as its longest line)
		tf.setWidth(tf.textWidth + 4);
		tf.setAlign(align);

		var pad = 6;
		var w = tf.textWidth * k;
		var key = font + ":" + field.size + ":" + field.color + ":" + str;
		var bd = cache.get(key);
		if (bd == null) {
			bd = new BitmapData(Math.ceil(w) + pad * 2, Math.ceil(tf.textHeight * k) + pad * 2, true, 0);
			// (the 2 px gutter of a field)
			var m = new Matrix();
			m.scale(k, k);
			m.translate(pad - 2 * k, pad - 2 * k);
			bd.draw(tf, m);
			bd.applyFilter(bd, bd.rect, new Point(0, 0), new GlowFilter(0, 1, 3 * RES, 3 * RES, 20));
			cache.set(key, bd);
		}
		bitmapData = bd;
		scaleX = scaleY = 1 / RES;
		x = field.x - (pad + (align == "right" ? w : (align == "center" ? w / 2 : 0))) / RES;
		y = field.y - pad / RES;
	}

	public static function reset() {
		for (bd in cache)
			bd.dispose();
		cache = new Map();
	}
}
