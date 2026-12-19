package animoz.seq;

// The move played: the animal goes along its path (a mouse swaps with the animal it reaches, a bear eats it), then the
// powers of the animals moved (charge) play one after the other, then the end of the round
class Move extends mt.fx.Sequence {
	var ball:animoz.ent.Ball;
	var trg:animoz.ent.Ball;

	public function new(ball:animoz.ent.Ball, path:Array<Square>) {
		super();
		this.ball = ball;
		ball.charge = true;

		// SPECIAL
		switch (ball.type) {
			case CHEETAH:
				if (Game.me.isEffectAvailable(CHEETAH)) {
					var notPlayable = Game.me.pool.copy();
					notPlayable.remove(CHEETAH);
					Game.me.extraRound.push({notPlayable: notPlayable, blockEffect: [CHEETAH]});
				}
			case KOALA:
				Game.me.queue.destroyUntil(1);
			default:
		}

		// MOVE
		var e = new animoz.fx.MoveBall(ball, path);

		// END BALL
		trg = path[0].getBall();
		if (trg != null) {
			if (ball.type == BEAR) {
				trg.freeSquare();
				Game.me.dm.over(trg.root);
			} else {
				var a = path.copy();
				a.reverse();
				e = new animoz.fx.MoveBall(trg, a);
				trg.charge = true;
			}
		}

		e.onFinish = end;
	}

	function end() {
		if (ball.type == BEAR && trg != null)
			trg.burst();
		testCharge();
	}

	function testCharge() {
		for (b in Game.me.balls) {
			if (!b.charge)
				continue;

			b.charge = false;
			var e:mt.fx.Sequence = switch (b.type) {
				case GNU: new Magnet(b.square);
				case PIOUZ: new Convert(b);
				case CHAMELEON: new Morph(b); // TODO with HYENA effect which isn't applied after transformation
				case HYENA: new HyeneCheck(b);
				default: null;
			}
			if (e != null) {
				e.onFinish = testCharge;
				return;
			}
		}
		kill();
		Game.me.endRound();
	}
}
