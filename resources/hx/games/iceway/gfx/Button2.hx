package iceway.gfx;

// gfx.Button2 of gfx.swf, a SimpleButton (the reset button): the picture of its up state, of its over state while the mouse
// is over its hit area (the down state is the over one). Its CLICK is made by Game.pollInputs (hitTest)
class Button2 extends Sprite {
	var pic:Bitmap;
	var over:Bool = false;

	public function new() {
		super();
		pic = new Bitmap("Button2", 1);
		addChild(pic);
	}

	public var bwidth(get, never):Float;
	public var bheight(get, never):Float;

	inline function get_bwidth():Float
		return Data.meta().button2.w;

	inline function get_bheight():Float
		return Data.meta().button2.h;

	// (the point in the parent of the button)
	public function hitTest(px:Float, py:Float):Bool {
		var h:Array<Float> = Data.meta().button2.hit;
		return visible && px >= x + h[0] && px < x + h[0] + h[2] && py >= y + h[1] && py < y + h[1] + h[3];
	}

	public function setOver(o:Bool) {
		if (o == over)
			return;
		over = o;
		pic.setAnim("Button2", o ? 2 : 1);
	}
}
