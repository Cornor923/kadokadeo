package overdrive.entities;

import overdrive.entities.Entity;

// The helicopter: it comes to its height, aims (WarningShot), shoots (Shot) and leaves
class Shooter extends Entity {
	var xTarget:Int;
	var yTarget:Int;
	var yEndTarget:Int;
	var isShooting:Bool;
	var moving:Bool;
	var state:State;

	public var direction:Int;

	public function new(yy:Int, moving:Bool) {
		super(OShooter);
		bmpAdd.alpha = 0.5;
		version = 2;
		this.moving = moving;
		if (moving)
			yy = 0;
		layer = Level.HELICO_DEPTH;
		state = Coming;
		isShooting = false;
		needGroundType = true;
		direction = switch (yy) {
			case 2, 10: 1; // triple top & bottom
			case 6: -1; // triple center
			default: Game.sign();
		}
		if (moving)
			direction = -1;
		xTarget = direction == 1 ? -40 : Game.WID - w - 64;
		colliding = false;
		yTarget = (yy - 1) * Game.TILE_SIZE;
		yEndTarget = 0;
	}

	public function init(yt:Float) {
		yTarget += Std.int(yt);
		yEndTarget = yTarget - Game.HEI;
	}

	// the speed towards yTarget
	function goToTarget() {
		if (y < yTarget)
			dy = Math.min(Game.SPEED, (yTarget - y) * 0.2);
		else
			dy = Math.max(-Game.SPEED, (yTarget - y) * 0.2);
	}

	override public function update(?ground:GroundType) {
		super.update(ground);
		// (only for the eye)
		bmp.y = Seed.signVfx();
		// x movement - Stay on edge of screen
		dx = xTarget - getScreenPos().x;
		switch (state) {
			case Coming:
				if (Math.abs(yTarget - y) < 100) {
					if (moving) {
						var top = Level.instance.container.y;
						var pp = Player.instance.y + Player.instance.h / 2 + top;
						if (pp < Game.HEI / 3)
							yTarget = -32;
						else if (pp > Game.HEI / 3 * 2)
							yTarget = Game.HEI - 100;
						else
							yTarget = Std.int(Game.HEI / 2);
						yTarget = Std.int(yTarget - top);
					}
					state = Arriving;
				} else
					goToTarget();
			case Arriving:
				if (y != yTarget) {
					if (Math.abs(yTarget - y) < 2)
						dy = yTarget - y;
					else
						goToTarget();
				} else {
					Level.instance.spawnEntity(new WarningShot(this, direction, moving));
					state = Waiting;
				}
			case Shooting:
				if (moving)
					dy = (Player.instance.y > y ? 1.4 : -1.4) * Game.RATIO;
			case Leaving:
				if (y != yTarget) {
					if (Math.abs(yTarget - y) < 2)
						dy = yTarget - y;
					else
						goToTarget();
				} else
					Level.instance.killEntity(this);
			case Waiting:
				dy = 0;
		}
	}

	public function cancel() {
		yTarget = yEndTarget;
		state = Leaving;
		setIsShooting(false);
	}

	public function setIsShooting(v:Bool) {
		if (isShooting == v)
			return;
		isShooting = v;
		if (v) {
			if (state == Waiting)
				state = Shooting;
		} else {
			yTarget = yEndTarget;
			state = Leaving;
		}
	}

	override function getFrameName():FrameChange {
		return {name: nextFrame("hovercraft2_idle"), flipped: direction == 1};
	}
}

private enum State {
	Coming;
	Arriving;
	Waiting;
	Shooting;
	Leaving;
}
