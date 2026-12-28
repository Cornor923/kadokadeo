package overdrive.entities;

import overdrive.entities.Entity;

// (only for the eye)
class Explosion extends Entity {
	var anim:String;

	public function new(size:Int) {
		super(OExplosion);
		w = h = size == 1 ? 64 : 32;
		anim = size == 1 ? "fxBoom_" : "fxBoomLight_";
		layer = Level.FX_DEPTH;
		colliding = false;
		repeatFrame = 1;
	}

	override public function update(?ground:GroundType) {
		super.update(ground);
		dx *= 0.8;
		dy *= 0.8;
	}

	// each frame shown twice
	override function getFrameName():FrameChange {
		if (repeatCount < repeatFrame) {
			repeatCount++;
			return {name: currentFrameName == null ? anim + "0" : currentFrameName, flipped: false};
		}
		repeatCount = 0;
		var n = Entity.frameNumber(currentFrameName, anim) + 1;
		if (!Frames.has(anim + n))
			Level.instance.killEntity(this);
		return {name: anim + n, flipped: false};
	}
}
