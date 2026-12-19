package animoz.seq;

// The power of the hyena: a combo with hyenas gives another round
class HyeneCheck extends mt.fx.Sequence {
	public function new(b:animoz.ent.Ball) {
		super();

		Game.me.buildCombos();
		if (b.score == 0) {
			// (the original wrote `timer == 9;`, which does nothing: the sequence waits its 10 frames)
			return;
		}

		Game.me.addExtraRound();
		for (b in Game.me.balls) {
			if (b.score == 0 || b.type != HYENA)
				continue;
			var e = new mt.fx.Flash(b.root, 0.05);
			e.glow(2, 4, 0xCC00FF);
		}
	}

	override function update() {
		super.update();
		if (timer == 10)
			kill();
	}
}
