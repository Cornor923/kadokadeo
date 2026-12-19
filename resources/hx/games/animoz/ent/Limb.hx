package animoz.ent;

// A limb of an animal burst (gfx.Parts on the frame of the animal, its `smc` on the limb)
class Limb extends Part {
	var skin:MovieClip;
	var shuffle:Bool;
	var frame:Int;

	public function new(bt:BallType, fr:Int) {
		super();
		frame = fr;
		skin = new MovieClip(Data.PARTS);
		skin.gotoAndStop(Type.enumIndex(bt) + 1);
		root.addChild(skin);
		shuffle = true;
		timer = 30 + Seed.randomVfx(50);
		dropShadow(0.4);
		weight = 0.1 + Seed.randVfx() * 0.1;
		gy = 4;
		frict = 0.98;
	}

	override function update() {
		super.update();
		if (shuffle) {
			shuffle = false;
			skin.smc.gotoAndStop(frame);
		}

		var ec = function() return (Seed.randVfx() * 2 - 1) * 8;
		if (Seed.randomVfx(6) == 0) {
			var p = new Blood(timer / 40);
			p.setPos(x + ec(), y + ec(), z + ec());
			p.vx = vx * (0.8 + Seed.randVfx() * 0.3);
			p.vy = vy * (0.8 + Seed.randVfx() * 0.3);
			p.vz = vz * (0.8 + Seed.randVfx() * 0.3);
		}
	}

	override public function kill() {
		super.kill();
		skin.dispose();
	}
}
