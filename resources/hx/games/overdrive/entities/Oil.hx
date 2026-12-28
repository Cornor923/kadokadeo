package overdrive.entities;

class Oil extends Entity {
	public function new() {
		super(OOil);
		layer = Level.FLOOR_DEPTH;
		// (drawn with its filters in the sheet)
		setPicture("oil_" + Seed.randomVfx(3), 88, 88);
		dy = Game.SPEED;
	}
}
