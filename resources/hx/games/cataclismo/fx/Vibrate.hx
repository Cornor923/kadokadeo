package cataclismo.fx;

/**
 * Shake element.
 *
 * modes : fade in , fade out
 */
class Vibrate extends mt.fx.Fx {
	public var mc:DisplayObject;

	// (the place it comes back to: given, an element already shaking would keep the offset it has now)
	public var baseX:Float;
	public var baseY:Float;

	var fx:Int;
	var fy:Int;

	public var timer:Int;

	var length:Int;
	var mode:String;

	public function new(mc:DisplayObject, xStrength:Int, yStrength:Int, _length:Int, _mode:String, _baseX:Float, _baseY:Float) {
		super();
		this.mc = mc;
		baseX = _baseX;
		baseY = _baseY;
		fx = xStrength;
		fy = yStrength;
		mode = _mode; // in / out

		length = timer = _length;
	}

	override public function update() {
		super.update();

		var c = mode == 'out' ? 1 - (timer / length) : timer / length;
		mc.x = baseX + (Seed.randVfx() * fx) * c;
		mc.y = baseY + (Seed.randVfx() * fy) * c;

		if (timer > 0) {
			timer--;
		} else {
			kill();
		}
	}

	override function kill() {
		mc.x = baseX;
		mc.y = baseY;
		super.kill();
	}
}
