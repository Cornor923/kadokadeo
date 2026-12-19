package animoz.ent;

// The guts of an animal burst (bumdum's gfx.Guts: one frame, gotoAndStop(1 to 3) stays on it), leaving blood behind
class Guts extends Part {
	var dist:Float;
	var mc:MovieClip;

	public function new() {
		super();
		setScale(0.2 + Seed.randVfx() * 0.2);
		Game.me.dm.add(root, Game.DP_GROUND);
		timer = 40 + Seed.randomVfx(30);
		frict = 0.9;
		mc = new MovieClip(Data.GUTS);
		mc.gotoAndStop(Seed.randomVfx(3) + 1);
		root.addChild(mc);
		dist = 0;
	}

	override function update() {
		super.update();
		var speed = Math.sqrt(vx * vx + vy * vy);
		dist += speed;
		if (dist > 2.0) {
			dist = 0;
			var p = new Blood(0.5 + speed / 2);
			p.setPos(x, y, 1);
		}
	}

	override public function kill() {
		super.kill();
		mc.dispose();
	}
}
