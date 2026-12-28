package overdrive.ui;

// The dashboard: gfx.Ui of the SWF (its pictures come from its timelines, overdrive_assets.py), driven by ui.UIWrapper of the
// original: the needle (_needle) shows the speed, the red gauge (_needle2) the overheat, the blue one (_needle3) the overdrive
class Dashboard extends Sprite {
	static inline var FRAMES = 100;
	static inline var SPEED_OFFSET = 10;
	static inline var FLUCT = 3;

	var needle:Gauge;
	var overheat:Gauge;
	var overdrive:Gauge;
	var targetOD:Int;
	var blinkOD:Int;
	var blinkOH:Int;

	public function new() {
		super();
		targetOD = 0;
		blinkOD = blinkOH = 0;
		addChild(new Bitmap("hudBack"));
		addChild(overheat = new Gauge("hudOverheat"));
		addChild(overdrive = new Gauge("hudOverdrive"));
		addChild(new Bitmap("hudDial"));
		addChild(needle = new Gauge("hudNeedle"));
		needle.blendMode = BlendMode.ADD;
		update(0, 0, 0);
	}

	public function update(speed:Float, heat:Float, od:Float) {
		setSpeed(MathEx.clamp(speed, 0, 1));
		setOverheat(MathEx.clamp(heat, 0, 1));
		setOverdrive(MathEx.clamp(od, 0, 1));
		overdrive.goto(overdrive.frame + Math.floor((targetOD - overdrive.frame) * 0.1));

		if (blinkOD > 0) {
			blinkOD--;
			if (blinkOD == 0)
				overdrive.visible = true;
			else if (blinkOD % 2 == 0)
				overdrive.visible = !overdrive.visible;
		}
		if (blinkOH > 0) {
			blinkOH--;
			if (blinkOH == 0)
				overheat.visible = true;
			else if (blinkOH % 3 == 0)
				overheat.visible = !overheat.visible;
		}
	}

	// the car drives on the sand
	public function shake() {
		if (y > Game.HEI)
			y = Game.HEI - 1;
		else if (y < Game.HEI)
			y = Game.HEI + 1;
		else
			y = Game.HEI + Seed.signVfx();
	}

	function setSpeed(v:Float) {
		var rest = Std.int(FRAMES / 3);
		var f = rest + MathEx.ratio(Game.RATIO, 1, 3) * (FRAMES - rest) + v * SPEED_OFFSET + Seed.randomVfx(FLUCT) - FLUCT / 2;
		needle.goto(Std.int(needle.frame + (f - needle.frame) * 0.4));
	}

	function setOverheat(v:Float) {
		var f = MathEx.mini(Std.int(FRAMES * v) + 1, FRAMES);
		if (f != overheat.frame) {
			if (f > overheat.frame && blinkOH == 0)
				blinkOH = 31;
			overheat.goto(f);
		}
	}

	function setOverdrive(v:Float) {
		var t = Math.floor(FRAMES * v * 1.1);
		if (t != targetOD) {
			if (t > targetOD)
				blinkOD = 20;
			targetOD = t;
		}
	}
}

// a clip of the dashboard: a picture per frame, Art.HUD_SCALE pixels per Flash pixel
private class Gauge extends Bitmap {
	public var frame(default, null):Int = 1;

	public function new(anim:String) {
		super(anim);
		scaleX = scaleY = 1 / Art.HUD_SCALE;
	}

	public function goto(f:Int) {
		f = f < 1 ? 1 : f > 100 ? 100 : f;
		if (f == frame)
			return;
		frame = f;
		setAnim(anim, f);
	}
}
