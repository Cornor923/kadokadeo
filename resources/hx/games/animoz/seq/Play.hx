package animoz.seq;

// The game: the first animals land one a frame, then the turns; the animals are sorted by depth (y, then x) every
// ents.length / 8 frames, or when one jumped
class Play extends mt.fx.Sequence {
	var squares:Array<Square>;

	public function new() {
		super();
		squares = Game.me.squares.copy();
		Game.me.shuffle(squares);
		squares = squares.splice(0, Cs.FIRST_FILL);
		// (an engine-independent sort: the order of the squares of a column is the order the animals are drawn in)
		haxe.ds.ArraySort.sort(squares, sort);
	}

	function sort(a:Square, b:Square) {
		if (a.x < b.x)
			return -1;
		else
			return 1;
	}

	function init() {
		nextStep();
		Game.me.newTurn();
	}

	override function update() {
		super.update();
		switch (step) {
			case 0: // FILL
				if (squares.length > 0) {
					var sq = squares.pop();
					var b = new animoz.ent.Ball();
					b.setSquare(sq);
					b.register();
					b.updatePos();
					new animoz.fx.ScaleIn(b);
				} else {
					init();
				}
			case 1: // MAIN LOOP
				// ZSORT (Flash: gtimer % 0 is NaN, never 0)
				var freq = Game.me.ents.length >> 3;
				if ((freq != 0 && Game.me.gtimer % freq == 0) || Game.me.forceZSort) {
					haxe.ds.ArraySort.sort(Game.me.ents, zSort);
					Game.me.forceZSort = false;
					for (e in Game.me.ents)
						Game.me.dm.over(e.root);
				}
		}
	}

	function zSort(a:Ent, b:Ent) {
		var aa = a.y * 1000 + a.x;
		var bb = b.y * 1000 + b.x;
		if (aa < bb)
			return -1;
		else if (aa > bb)
			return 1;
		else
			return 0;
	}
}
