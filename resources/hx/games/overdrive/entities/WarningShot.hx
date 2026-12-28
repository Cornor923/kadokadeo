package overdrive.entities;

// The line of sight of a helicopter, then its shot
class WarningShot extends Entity {
	static inline var DURATION = 30;

	var shooter:Shooter;
	var shooterMoving:Bool;
	var direction:Int;
	var duration:Int;

	public function new(shooter:Shooter, dir:Int, shooterMoving:Bool) {
		super(OWarningShot);
		this.shooter = shooter;
		this.shooterMoving = shooterMoving;
		direction = dir;
		w = 650;
		h = 1;
		scaleX = direction;
		duration = Std.int(DURATION / Game.RATIO);
		colliding = false;
		useCustomBD = true;
		var line = new Shape();
		line.graphics.beginFill(shooterMoving ? 0x9999FF : 0xFF9999);
		line.graphics.drawRect(0, 0, w, h);
		addChild(line);
	}

	public function cancel() {
		shooter.cancel();
		Level.instance.killEntity(this);
	}

	override public function update(?ground:GroundType) {
		super.update();
		x = direction == 1 ? shooter.x + shooter.w - 32 : shooter.x + 32;
		y = shooter.y + 60;
		if (duration > 0) {
			duration--;
			alpha = (5 + Seed.randomVfx(5)) / 10;
		}
		if (duration == 0) {
			duration--;
			Level.instance.killEntity(this);
			Level.instance.spawnEntity(new Shot(shooter, direction));
		}
	}
}
