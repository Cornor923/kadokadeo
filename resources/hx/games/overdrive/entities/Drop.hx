package overdrive.entities;

// A mine
class Drop extends Entity {
	public function new() {
		super(ODrop);
		layer = Level.FLOOR_DEPTH;
		setPicture("mine", 32, 32);
		dy = Game.SPEED;
	}
}
