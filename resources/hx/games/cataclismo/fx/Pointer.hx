package cataclismo.fx;

import cataclismo.ui.Label;

/**
 * displays the points of a line (gfx.ScorePointer; the directions and the prizes of the original are not in this game)
 */
class Pointer extends mt.fx.Fx {
	var timer:Int;

	public var mc:Sprite;

	public function new(_amount:Int, _dm:DepthManager, _x:Float, _y:Float) {
		super();

		timer = 50;
		mc = new Sprite();
		var pts = new Bitmap("pts");
		pts.scaleX = pts.scaleY = 0.5;
		mc.addChild(pts);
		mc.addChild(new Label("rocks", "+" + _amount, Data.POINTER, "right"));
		mc.x = _x;
		mc.y = _y;

		_dm.add(mc, Level.DM_FX);
	}

	override function update() {
		super.update();

		timer--;
		mc.y--;
		mc.alpha = (timer / 50);

		if (timer == 0)
			kill();
	}

	override function kill() {
		mc.detach();
		super.kill();
	}
}
