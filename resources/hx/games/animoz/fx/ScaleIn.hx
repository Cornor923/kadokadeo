package animoz.fx;

// An animal of the first fill growing in
class ScaleIn extends mt.fx.Fx {
	var ent:animoz.ent.Ball;
	var speed:Float;

	public function new(ball:animoz.ent.Ball, speed:Float = 0.1) {
		super();
		this.ent = ball;
		this.speed = speed;
		init();
	}

	inline function scale(mc:DisplayObject, v:Float) {
		mc.scaleX = mc.scaleY = v;
	}

	function init() {
		scale(ent.root, 0);
		scale(ent.shade, 0);
		this.curveIn(2.5);
	}

	override function update() {
		var t = curve(coef);
		//
		scale(ent.root, t);
		scale(ent.shade, t);
		//
		coef += speed;
		if (coef >= 1)
			kill();
	}
}
