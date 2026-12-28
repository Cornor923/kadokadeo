package iceway.gfx;

// gfx.Timer of gfx.swf (its frame) and the text field of the seconds the original added (_PixelSquareBold 24)
class Timer extends Sprite {
	static inline var TEXT_OFFSET_X = 38;
	static inline var TEXT_OFFSET_Y = 10;

	public var _text:TextField;

	public function new() {
		super();
		var bg = new MovieClip("Timer");
		bg.dispose();
		addChild(bg);
		setField();
	}

	function setField() {
		var tf = new TextFormat("_PixelSquareBold", 24, 0);
		tf.color = 0x2C898B;
		_text = new TextField("pixelBold24");
		_text.defaultTextFormat = tf;
		addChild(_text);

		_text.x = TEXT_OFFSET_X;
		_text.y = TEXT_OFFSET_Y;

		_text.embedFonts = true;
		_text.mouseEnabled = false;
		_text.selectable = false;
		_text.width = 50;
		_text.height = 30;
		// (autoSize RIGHT: the text ends at the right of the 50 px field)
		_text.autoSize = "right";
		_text.setWidth(50);
		_text.setAlign("right");
	}

	// (the size of the frame: the bounds of gfx.Timer)
	public static inline var WIDTH = 92;
	public static inline var HEIGHT = 46;
}
