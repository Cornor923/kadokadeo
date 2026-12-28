package overdrive.entities;

import overdrive.ui.Fx;

// The burst of a helicopter: it grows over the width of the screen (only its trail and its impacts are seen)
class Shot extends Entity {
	static inline var DURATION = 50;

	var shooter:Shooter;
	var duration:Int;
	var maxDuration:Int;

	public var direction:Int;

	public function new(shooter:Shooter, dir:Int) {
		super(OShot);
		this.shooter = shooter;
		direction = dir;
		w = 600;
		h = 1;
		scaleX = 0;
		duration = maxDuration = Std.int(DURATION / Game.RATIO);
		useCustomBD = true;
	}

	override public function update(?ground:GroundType) {
		super.update();
		x = direction == 1 ? shooter.x + shooter.w - 32 : shooter.x + 32;
		y = shooter.y + 60;
		if (duration > 0) {
			shooter.setIsShooting(true);
			duration--;
			var r = 1 - MathEx.ratio(duration, 0, maxDuration);
			scaleX = r * direction;
			if (duration % 2 == 0) {
				var tx = x + w * r * direction;
				var e = new BulletImpact(direction);
				e.x = tx - e.w / 2;
				e.y = y - e.h / 2 + Seed.signVfx() * 2;
				Level.instance.spawnEntity(e, false);
				Level.instance.paintMultiply("bulletHole" + Seed.randomVfx(6), tx, y);
				Fx.instance.bulletTrail(direction == 1 ? x : tx, y, w * r, direction);
			}
		}
		if (duration == 0) {
			shooter.setIsShooting(false);
			Level.instance.killEntity(this);
		}
	}

	public function cancel() {
		duration = 2;
		colliding = false;
		shooter.cancel();
	}

	override public function getKeys(xOffset:Int = 0, yOffset:Int = 0):List<Int> {
		var l = new List<Int>();
		var cy = Math.round((y + yOffset) / Game.GRID_SIZE);
		for (i in 0...Math.round(w / Game.GRID_SIZE)) {
			var cx = Math.round((x + xOffset) / Game.GRID_SIZE) + Math.round(i * scaleX);
			l.add(cx | cy << Game.BIT_OFFSET);
		}
		return l;
	}
}
