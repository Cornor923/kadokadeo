package overdrive.ui;

// A text centred on its position: in the font of the game (its glyphs drawn at each size used, Art.fonts), or in a font of the
// system
class EmbedText extends Sprite {
	public function new(txt:String, color:Int, size:Int, embed:Bool = true) {
		super();
		var tf:TextField;
		if (embed) {
			tf = new TextField("zeph" + size);
			tf.textColor = color;
			tf.text = txt;
			// (2 px of gutter around the text, like Flash: here in the pixels of the glyphs)
			tf.x = -tf.textWidth / 2 - 2;
			tf.y = 2 * Art.HUD_SCALE - 2;
			scaleX = scaleY = 1 / Art.HUD_SCALE;
		} else {
			tf = new TextField();
			tf.defaultTextFormat = new TextFormat("Arial", size, color);
			tf.text = txt;
			tf.x = -Math.round(tf.textWidth / 2);
		}
		addChild(tf);
	}
}
