package cataclismo.ui;

// gfx.Center: the dial in the middle of the board, the lines to make and the time of the round (its red ring, shown by a
// mask that opens like a clock)
class Center extends Sprite {
	public var bar(default, null):MovieClip;

	var number:Bitmap;
	var mcmask:Sprite;

	public function new() {
		super();
		addChild(half(new Bitmap("center")));
		bar = new MovieClip(Data.BAR);
		addChild(bar);
		number = half(new Bitmap("num"));
		addChild(number);
		mcmask = new Sprite();
		addChild(mcmask);
		setProgress(0);
		bar.mask = mcmask;
	}

	// (the pictures are drawn at 2 px per Flash pixel)
	static function half(b:Bitmap):Bitmap {
		b.scaleX = b.scaleY = 0.5;
		return b;
	}

	// _txt.text: a round asks for 2 to 6 lines, one digit
	public function setNumber(n:Int) {
		number.setAnim("num", n + 1);
	}

	/**
	 * set bar value from 0 to 1
	 */
	public function setProgress(ratio:Float) {
		var g = mcmask.graphics;
		var r = 62;
		var a = -Math.PI / 2 + ratio * 2 * Math.PI;

		g.clear();
		g.beginFill(0);
		g.moveTo(0, 0);
		g.lineTo(0, -r);
		g.lineTo(r, -r);
		if (ratio >= 0.25)
			g.lineTo(r, r);
		if (ratio >= 0.50)
			g.lineTo(-r, r);
		if (ratio >= 0.75)
			g.lineTo(-r, -r);
		g.lineTo(Math.cos(a) * r, Math.sin(a) * r);
		g.lineTo(0, 0);
		g.endFill();
	}

	public function resetPos() {
		x = Level.CENTER_X;
		y = Level.CENTER_Y;
	}
}
