package cataclismo.fx;

import cataclismo.ui.Label;

// gfx.Bonus: the name of a bonus and its points, blinking, then fading
class ExtraBonus extends mt.fx.Fx {
	var timer:Int;

	public var mc:Sprite;

	public function new(_dm:DepthManager, _x:Float, _y:Float, text1:String, text2:String) {
		super();

		timer = 60;
		mc = new Sprite();
		mc.addChild(new Label("rocks", text2, Data.BONUS2, "left"));
		mc.addChild(new Label("rocks", text1, Data.BONUS1, "right"));
		mc.x = _x;
		mc.y = _y;
		_dm.add(mc, Level.DM_FX);
	}

	override function update() {
		super.update();

		timer--;

		if (timer > 40) {
			mc.visible = timer % 4 > 1;
		} else if (timer > 20) {
			mc.visible = true;
		} else {
			mc.alpha = (timer / 20);
		}

		mc.y--;

		if (timer == 0)
			kill();
	}

	override function kill() {
		mc.detach();
		super.kill();
	}
}
