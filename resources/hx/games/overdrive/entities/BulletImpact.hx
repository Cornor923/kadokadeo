package overdrive.entities;

import overdrive.entities.Entity;

// (only for the eye)
class BulletImpact extends Entity {
	var direction:Int;

	public function new(dir:Int) {
		super(OBulletImpact);
		w = 32;
		h = 16;
		layer = Level.FX_DEPTH;
		dy = Game.SPEED / 4;
		colliding = false;
		direction = dir;
		repeatCount = 1;
	}

	override function getFrameName():FrameChange {
		var name = currentFrameName;
		if (repeatCount > 0) {
			repeatCount--;
			return {name: name == null ? "bulletImpact0" : name, flipped: false};
		}
		var n = Entity.frameNumber(name, "bulletImpact") + 1;
		if (!Frames.has("bulletImpact" + n))
			Level.instance.killEntity(this);
		repeatCount = n == 1 || n == 2 ? 1 : 0;
		return {name: "bulletImpact" + n, flipped: direction == -1};
	}
}
