package iceway.gfx;

// The speech bubble of an entity: gfx.Bubble stretched to 100 px wide and to the height of the text (its pictures for 1 to 4
// lines drawn by the asset pipeline), the text in the font _PixelSquare 10 of game.swf. The CLICK and MOUSE_OVER of the
// original hide it: Game.pollInputs (hitTest)
class Popup extends Sprite {
	var _bubble:Bitmap;
	var _text:TextField;
	var lines:Int = 1;

	public var entity(default, null):Entity;
	public var container(default, null):Sprite;

	static inline var TEXT_OFFSET_X = 10;
	static inline var TEXT_OFFSET_Y = 5;

	public function new() {
		super();
		container = new Sprite();
		addChild(container);
		_bubble = new Bitmap("Bubble", 1);
		container.addChild(_bubble);

		var tf = new TextFormat("_PixelSquare", 10, 0);
		_text = new TextField("pixel10");
		_text.defaultTextFormat = tf;
		container.addChild(_text);
		_text.x = TEXT_OFFSET_X;
		_text.y = TEXT_OFFSET_Y;

		_text.embedFonts = true;
		_text.mouseEnabled = false;
		_text.selectable = false;
		_text.width = 95;
		_text.multiline = true;
		_text.wordWrap = true;
		_text.autoSize = "left";
	}

	public function setText(msg:String) {
		_text.text = msg;
		_text.setTextFormat(_text.defaultTextFormat);
		resize();
	}

	public function attach(ent:Entity) {
		Game.me.dm.add(this, Game.DM_UI);
		entity = ent;
		sync();
	}

	// the size of the original Popup: the bounds of the stretched bubble and of the text field (x from the bubble to the
	// right of the 95 px field, y the height of the bubble)
	inline function popupWidth():Float {
		var b = Data.meta().bubble;
		return TEXT_OFFSET_X + 95 - b.x0 * 100 / (b.x1 - b.x0);
	}

	inline function popupHeight():Float {
		return _text.textHeight + 20;
	}

	public function sync() {
		if (entity == null)
			return;
		var root = Game.me.dm.getMC();
		var b = entity.hitBounds();
		x = MLib.fclamp(b.left + 5, -root.x, Lib.STAGE_WIDTH - popupWidth() - root.x);
		y = MLib.fclamp(b.top - popupHeight(), -root.y, Lib.STAGE_HEIGHT - popupHeight() - root.y);
	}

	// _text.height = _text.textHeight; _bubble.height = _text.height + 20 (the picture of the bubble for that many lines)
	public function resize() {
		var b = Data.meta().bubble;
		lines = Math.round(_text.textHeight / b.line);
		if (lines < 1)
			lines = 1;
		_bubble.setAnim("Bubble", lines > 4 ? 4 : lines);
		// (more than 4 lines: the picture of 4 stretched)
		_bubble.scaleY = lines > 4 ? (_text.textHeight + 20) / (4 * b.line + 20) : 1;
	}

	// (the hit test of the original: the bubble)
	public function hitTest(px:Float, py:Float):Bool {
		var b = Data.meta().bubble;
		var sx = 100 / (b.x1 - b.x0);
		var sy = popupHeight() / (b.y1 - b.y0);
		return px >= x + b.x0 * sx && px < x + b.x1 * sx && py >= y + b.y0 * sy && py < y + b.y1 * sy;
	}

	public function isVisible() {
		return visible;
	}

	// (show() of the original: the name of the display of arkadeo)
	public function showBubble() {
		visible = true;
		alpha = 1.;
	}

	public function hide() {
		PopupManager.get().freePopup(this);
		visible = false;
	}

	function clean() {
		if (this.parent != null)
			this.parent.removeChild(this);
	}
}
