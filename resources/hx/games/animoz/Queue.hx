package animoz;

// The animals of the next wave, waiting on the left of the board (their number grows at the turns SIZE_UP_INTERVAL; a
// new kind of animal joins the pool at the turns POOL_UP_INTERVAL)
class Queue extends Sprite {
	public var balls:Array<animoz.ent.Ball>;
	public var size:Int;

	public function new() {
		super();
		size = Cs.WAVE_SIZE;
		balls = [];
	}

	public function next() {
		for (n in Cs.SIZE_UP_INTERVAL) {
			if (Game.me.turns == n) {
				size++;
			}
		}
		// (GM_LEAGUE; the LvUP took the new animal from the pool of its campaign)
		for (n in Cs.POOL_UP_INTERVAL) {
			if (Game.me.turns == n) {
				var all = animoz.ent.Ball.DATA.copy();
				for (p in Game.me.pool)
					all.remove(p);
				for (p in Cs.DISABLED_POOL)
					all.remove(p);
				Game.me.shuffle(all);
				Game.me.pool.push(all[0]);
			}
		}
		//
		var by = (Cs.HEIGHT - (size - 1) * Cs.SQ) >> 1;
		for (i in 0...size) {
			var b = new animoz.ent.Ball(Game.me.getPoolType());
			b.x = -Cs.SQ;
			b.y = by;
			b.updatePos();
			balls.push(b);
			var e = new animoz.fx.TweenEnt(b, 60, b.y, 0);
			e.curveInOut();
			new mt.fx.Sleep(e, null, i * 4);
			by += Cs.SQ;
		}
	}

	public function destroyUntil(last:Int) {
		while (balls.length > last) {
			var b = balls.pop();
			new animoz.fx.GoBack(b, 10);
		}
	}
}
