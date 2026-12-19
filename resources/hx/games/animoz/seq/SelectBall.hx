package animoz.seq;

import mt.bumdum9.Lib;

// The turn: the player clicks an animal (the ones of notPlayable greyed). Over an animal: its glow and its card
class SelectBall extends mt.fx.Sequence {
	public function new() {
		super();

		for (sq in Game.me.squares)
			sq.selectable = 1;

		for (np in Game.me.rules.notPlayable) {
			for (b in Game.me.balls) {
				if (b.type != np)
					continue;
				b.square.selectable = 0;
				Filt.grey(b.root);
			}
		}

		Game.me.bindOnSquareSelected(select);
		function emit(p_sq:Square) {
			if (p_sq.getBall() != null)
				Game.me.emitSquareSelectedEvent(p_sq);
		}

		for (b in Game.me.balls) {
			if (b.square == null)
				continue;
			b.square.removeActions();
			if (b.square.selectable == 1) {
				b.square.setAction(emit.bind(b.square), over.bind(b), out.bind(b));
			}
		}
	}

	override function update() {
		super.update();
		Game.me.fxAmbient();
	}

	function select(sq:Square) {
		// [Fix New Animoz] the guard of SelectTarget.select / cancel, missing here: a dead sequence never starts a second
		// SelectTarget (a click dispatched twice would start two Move -> Wave in parallel)
		if (this.dead)
			return;
		var b = sq.getBall();
		if (b == null)
			throw("no ball at " + sq.x + ";" + sq.y + " !!!");
		out(b);
		kill();
		new SelectTarget(b);
	}

	function over(b:animoz.ent.Ball) {
		Game.me.infosPanel.showInfo(b);
		Filt.glow(b.root, 2, 8, 0xFFFFFF);
	}

	function out(b:animoz.ent.Ball) {
		b.root.filters = [];
		Game.me.infosPanel.hideInfo();
	}

	override function kill() {
		for (b in Game.me.balls) {
			b.square.removeActions();
			b.root.filters = [];
		}
		//
		Game.me.unbindOnSquareSelected(select);
		//
		Game.me.infosPanel.hideInfo();
		super.kill();
	}
}
