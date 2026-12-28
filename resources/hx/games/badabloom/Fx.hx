package badabloom;

import mt.kiroukou.motion.Tween;

class Fx {
	static function whiten(o:DisplayObject, ratio:Float) {
		o.transform.colorTransform = mt.deepnight.Color.getColorizeCT(0xFFFFFF, ratio);
	}

	// one or several objects turn white and back
	public static function whiteBlink(objs:Array<DisplayObject>, duration:Int) {
		Tween.tween(objs, duration).fx(TLoop).onUpdate(function(t, k) {
			for (o in objs)
				whiten(o, t.getInterpolation());
		}).start();
	}

	// GradientGlowFilter of a strength that goes up to 20 and back: `halo` holds its picture at each strength (2, 4... 20)
	public static function gradientRadiate(halo:Bitmap, duration:Int) {
		Tween.tween(halo, duration).fx(TLoop).onUpdate(function(t, k) {
			var i = MLib.clamp(Math.round(t.getInterpolation() * 10), 0, 10);
			halo.visible = i > 0;
			if (i > 0)
				halo.setAnim("halo", i);
		}).start();
	}
}
