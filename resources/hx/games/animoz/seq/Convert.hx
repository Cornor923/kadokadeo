package animoz.seq;

// The power of the piouz: a neighbour (in a random order) that is not a piouz becomes one
class Convert extends mt.fx.Sequence {
	public function new(b:animoz.ent.Ball) {
		super();

		// (Arr.shuffle of the neighbours of the square itself, in place, like the original)
		var a = b.square.nei;
		Game.me.shuffle(a);

		for (nsq in a) {
			var ball = nsq.getBall();
			if (ball == null || ball.type == PIOUZ)
				continue;
			ball.setType(PIOUZ);
			new mt.fx.Flash(ball.root);
			return;
		}
	}

	override function update() {
		super.update();
		if (timer == 10)
			kill();
	}
}
