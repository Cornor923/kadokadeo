package iceway.gfx;

// The text fields of a screen of gfx.swf (IntroScreen, ScoreScreen: their DefineEditText measured by the asset pipeline,
// Data.meta().fields): the font of the field (an embedded font of game.swf), its box, colour and alignment, the default
// text of the field when the code does not set one. A field with filters on its placement (the titles, the label of the
// intro: inner drop shadows and glows) is drawn once with them into a bitmap when its text is set (the original screens
// are cacheAsBitmap: drawn once too)
class Screen extends Sprite {
	var fields:Map<String, TextField> = new Map();
	var defs:Dynamic;

	public function new(cls:String, ?texts:Dynamic) {
		super();
		defs = Reflect.field(Data.meta().fields, cls);
		var names = Reflect.fields(defs);
		names.sort((a, b) -> Std.int(Reflect.field(defs, a).depth - Reflect.field(defs, b).depth));
		for (n in names) {
			var d:Dynamic = Reflect.field(defs, n);
			var tf = new TextField(d.font);
			tf.defaultTextFormat = new TextFormat(null, null, d.color);
			tf.embedFonts = true;
			tf.multiline = true;
			tf.wordWrap = true;
			tf.width = d.w;
			tf.height = d.h;
			tf.setWidth(d.w);
			tf.setAlign(d.align);
			// (the placement of the field, then its box from (bounds.x, bounds.y))
			tf.scaleX = d.sx;
			tf.scaleY = d.sy;
			tf.x = d.x + d.bx * d.sx;
			tf.y = d.y + d.by * d.sy;
			addChild(tf);
			fields.set(n, tf);
			if (texts != null && Reflect.hasField(texts, n))
				setText(n, Reflect.field(texts, n));
		}
	}

	public function field(n:String):TextField {
		return fields.get(n);
	}

	public function setText(n:String, s:String) {
		var tf = fields.get(n);
		tf.text = s;
		var flts:Array<Array<Float>> = Reflect.field(defs, n).filters;
		if (flts != null && flts.length > 0)
			bake(n, tf, Reflect.field(defs, n), flts);
	}

	// the field and its filters (in their order: each one filters what the previous ones gave) drawn into a bitmap, shown
	// in its place
	function bake(n:String, tf:TextField, d:Dynamic, flts:Array<Array<Float>>) {
		var old:Bitmap = Reflect.field(baked, n);
		if (old != null)
			removeChild(old);
		var m = 0.0;
		var filters:Array<BitmapFilter> = [];
		for (f in flts) {
			if (f[0] == 0) {
				filters.push(new GlowFilter(Std.int(f[1]), f[2], f[3], f[4], f[5], Std.int(f[6]), f[7] == 1));
				if (f[7] != 1)
					m += Math.max(f[3], f[4]) * 0.5 + 1;
			} else {
				filters.push(new DropShadowFilter(f[1], f[2], Std.int(f[3]), f[4], f[5], f[6], f[7], Std.int(f[8]), f[9] == 1));
				if (f[9] != 1)
					m += f[1] + Math.max(f[5], f[6]) * 0.5 + 1;
			}
		}
		var pad = Std.int(Math.ceil(m)) + 2;
		var w = Std.int(Math.ceil(d.w)) + pad * 2;
		var h = Std.int(Math.ceil(Math.max(d.h, tf.textHeight + 4))) + pad * 2;
		var bd = new BitmapData(w, h, true, 0);
		var mat = new Matrix();
		mat.translate(pad, pad);
		tf.visible = true;
		bd.draw(tf, mat);
		for (f in filters)
			bd.applyFilter(bd, bd.rect, new Point(0, 0), f);
		var bmp = new Bitmap(null, 1, bd);
		bmp.x = tf.x - pad * tf.scaleX;
		bmp.y = tf.y - pad * tf.scaleY;
		bmp.scaleX = tf.scaleX;
		bmp.scaleY = tf.scaleY;
		addChildAt(bmp, getChildIndex(tf));
		tf.visible = false;
		Reflect.setField(baked, n, bmp);
	}

	var baked:Dynamic = {};
}
