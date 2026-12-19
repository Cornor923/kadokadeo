package animoz.fx;

// An animal of the queue that did not land goes back out of the board on the left (its speed: the gameplay random, the
// next turn waits for it)
class GoBack extends mt.fx.Sequence {
	var ball:animoz.ent.Ball;
	var vx:Float;
	var acc:Float;
	var wait:Int;

	public function new(b:animoz.ent.Ball, wait = 0) {
		super();
		ball = b;
		vx = 0;
		acc = 0.25 + Seed.rand() * 0.4;
		this.wait = wait;
	}

	override function update() {
		super.update();
		vx -= acc;
		ball.x += vx;
		ball.updatePos();

		if (ball.x < -Cs.SQ) {
			ball.kill();
			kill();
		}
	}
}
