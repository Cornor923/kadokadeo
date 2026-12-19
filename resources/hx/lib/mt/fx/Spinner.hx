package mt.fx;

// A particle turning around its own point (mc placed at `dist` on the x axis of a box that turns): launch sends it along
// an angle, turning to one side or the other (the random of the effects of KadoKadeo). On arkadeo, the AS3 display list
// of the Arkadeo games (Animoz: the twinkles of its bonuses).
class Spinner<T:arkadeo.DisplayObject> extends Part<arkadeo.Sprite> {//}

	public var mc:T;
	public var dist:Float;

	public function new(mc:T, dist = 0.0) {
		this.dist = dist;
		var box = new arkadeo.Sprite();
		this.mc = mc;
		box.addChild(mc);
		super(box);
		mc.x = dist;
	}

	override function setPos(x:Float,y:Float) {
		var a = root.rotation * 0.0174;
		x -= Math.cos(a) * dist;
		y -= Math.sin(a) * dist;

		super.setPos(x, y);
	}

	public function launch(an:Float, power:Float, cvr:Float) {
		vx += Math.cos(an) * power;
		vy += Math.sin(an) * power;
		var sens = kado.Seed.randomVfx(2) * 2 - 1;
		root.rotation = (an / 0.0174) - sens * 90;
		vr = power*cvr*sens;
	}


//{
}
