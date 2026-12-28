package overdrive.entities;

import overdrive.entities.Entity;
import overdrive.ui.Fx;

// The truck that crosses the road and leaves mines behind it
class Dropper extends Entity {
	static inline var X_SPEED_MOD = 0.2;

	var rapid:Bool;
	var xTarget:Float;
	var yTarget:Int;
	var yEndTarget:Int;
	var state:State;

	public function new(v:Int, rapid:Bool = false) {
		super(ODropper);
		this.rapid = rapid;
		state = Coming;
		version = rapid ? 0 : 1;
		yTarget = -100;
		yEndTarget = 0;
		xTarget = v * Game.TILE_SIZE;
		repeatFrame = rapid ? 2 : 1;
	}

	public function init(yt:Float) {
		yTarget = Std.int(yt) + 20;
		yEndTarget = yTarget - h - 90;
	}

	override public function update(?ground:GroundType) {
		if (state != Dead) {
			if (y != yTarget) {
				if (Math.abs(yTarget - y) < 2)
					dy = yTarget - y;
				else if (state == Dropping)
					dy = -1.5;
				else if (y < yTarget)
					dy = Math.min(Game.SPEED, (yTarget - y) * 0.2);
				else
					dy = Math.max(-Game.SPEED * 0.5, (yTarget - y) * 0.2);
			} else {
				dy = 0;
				switch (state) {
					case Coming:
						yTarget -= 40;
						state = Dropping;
					case Dropping:
						if (rapid) {
							for (i in 1...4)
								FTimer.delay(drop, Std.int(4 / Game.RATIO * i));
							FTimer.delay(allowDrop, Std.int(30 / Game.RATIO));
						} else {
							drop();
							var level = Level.instance.level;
							FTimer.delay(allowDrop, Std.int((level < 5 ? 35 : level < 7 ? 25 : 15) / Game.RATIO));
						}
						state = Waiting;
					case Waiting:
						if (x != xTarget) {
							if (Math.abs(xTarget - x) < 2)
								dx = xTarget - x;
							else if (x < xTarget)
								dx = Math.min(Game.SPEED * X_SPEED_MOD, (xTarget - x) * 0.2);
							else
								dx = Math.max(-Game.SPEED * X_SPEED_MOD, (xTarget - x) * 0.2);
						} else {
							dx = 0;
							state = Leaving;
						}
					case Leaving:
						if (yTarget == yEndTarget)
							Level.instance.killEntity(this);
						else
							yTarget = yEndTarget;
					case Dead:
				}
			}
		}
		if (!dead)
			super.update();
	}

	function allowDrop() {
		if (state == Waiting)
			state = Dropping;
	}

	function drop() {
		var e = new Drop();
		e.x = x + (w - e.w) / 2;
		e.y = y + h;
		Fx.instance.mineSmoke(e.x + e.w / 2, e.y + e.h / 2);
		Level.instance.spawnEntity(e);
	}

	override public function loseControl(duration:Int) {}

	override public function selfDestruct(dir:Int = 0) {
		super.selfDestruct(dir);
		state = Dead;
		dx = 0;
		dy = Game.SPEED;
	}

	// the doors open once, the view follows the side it goes to
	override function getFrameName():FrameChange {
		var name = "tank" + version;
		if (repeatCount < repeatFrame) {
			repeatCount++;
			return {name: currentFrameName == null ? name + "IdleC0" : currentFrameName, flipped: false};
		}
		repeatCount = 0;
		name += (state != Coming ? "Open" : "Idle") + (dx > 0 ? "R" : dx < 0 ? "L" : "C");
		var frame = 0;
		if (currentFrameName != null) {
			frame = Std.parseInt(currentFrameName.charAt(currentFrameName.length - 1)) + 1;
			while (frame > 0 && !Frames.has(name + frame))
				frame--;
		}
		return {name: name + frame, flipped: false};
	}
}

private enum State {
	Coming;
	Dropping;
	Waiting;
	Leaving;
	Dead;
}
