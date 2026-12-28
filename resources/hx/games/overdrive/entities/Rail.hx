package overdrive.entities;

class Rail extends Entity {
	public function new(v:Int) {
		super(ORail);
		layer = Level.FLOOR_DEPTH;
		useCustomBD = true;
		w = 32;
		h = v * Game.TILE_SIZE;
		for (i in 0...v) {
			var b = new Bitmap(i == 0 ? "middleRail_top" : i == v - 1 ? "middleRail_bottom" : "middleRail_middle_" + Seed.randomVfx(2));
			b.y = i * Game.TILE_SIZE;
			addChild(b);
		}
		dy = Game.SPEED;
	}
}
