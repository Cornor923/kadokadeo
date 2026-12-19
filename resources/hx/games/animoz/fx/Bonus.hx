package animoz.fx;

import mt.bumdum9.Lib;

// A bonus on a square (gfx.Bonus on the frame of its type, added, blinking): the animal moved onto it triggers it
class Bonus extends mt.fx.Fx {
	public static inline var BONUS_BOMB = 0;
	public static inline var BONUS_ANIMALS_ESCAPE = 1;
	public static inline var BONUS_POINTS_MULT = 2;
	public static inline var BONUS_QUIETNESS = 3;

	public var type(default, null):Int;
	public var mc:MovieClip;
	public var square:Square;

	public function new(sq:Square, ?pType:Array<Int>) {
		super();
		square = sq;
		square.bonus = this;

		mc = new MovieClip(Data.BONUS);
		Game.me.dm.add(mc, Game.DP_GROUND);

		var pos = square.getCenter();
		mc.x = pos.x;
		mc.y = pos.y;

		mc.blendMode = BlendMode.ADD;
		mc.alpha = 0.5;
		Filt.glow(mc, 8, 0.8, 0xFFFFFF);

		if (pType == null) {
			type = [BONUS_BOMB, BONUS_ANIMALS_ESCAPE, BONUS_POINTS_MULT, BONUS_QUIETNESS][Game.me.random(4)];
		} else {
			type = pType[Game.me.random(pType.length)];
		}
		mc.gotoAndStop(type + 1);
	}

	override function update() {
		super.update();
		mc.alpha = (Game.me.gtimer % 24 < 16) ? 0.5 : 0.2;
	}

	public function trig() {
		// EFFECT
		var enabled = true;
		switch (type) {
			case BONUS_BOMB: // BOMB
				var ray = 1;
				var max = ray * 2 + 1;
				for (dx in 0...max) {
					for (dy in 0...max) {
						var nx = square.x + dx - 1;
						var ny = square.y + dy - 1;
						var sq = Game.me.getSquare(nx, ny);
						if (sq == null)
							continue;
						var ball = sq.getBall();
						if (ball == null)
							continue;
						ball.burst();
					}
				}

			case BONUS_ANIMALS_ESCAPE: // ESCAPE ALL ANIMAL KIND
				var ball = square.getBall();
				var wait = 4;
				for (b in Game.me.balls.copy()) {
					if (b.type == ball.type) {
						Game.me.incScore(Cs.BONUS_ESCAPE_POINTS, b.x, b.y);
						b.unregister();
						new Escape(b, wait++);
					}
				}

			case BONUS_POINTS_MULT: // 2x POINTS MULTIPLICATOR
				// nothing to do
				enabled = false;

			case BONUS_QUIETNESS:
				Game.me.addExtraRound();
				Game.me.addExtraRound();
		}
		if (enabled) {
			// FX
			fxTrig();
			kill();
		}
	}

	public function splash() {
		kill();
		fxVanish();
	}

	override function kill() {
		square.bonus = null;
		mc.parent.removeChild(mc);
		mc.dispose();
		super.kill();
	}

	// FX
	function fxVanish() {
		var p = new mt.fx.ShockWave(60, 120, 0.1);
		Game.me.dm.add(p.root, Game.DP_FX);
		p.root.blendMode = BlendMode.ADD;
		p.setAlpha(0.5);
		p.setPos(mc.x, mc.y);
		p.curveIn(0.5);
	}

	function fxTrig() {
		// ICON
		var icon = new MovieClip(Data.BONUS);
		icon.gotoAndStop(type + 1);
		Game.me.dm.add(icon, Game.DP_FX);
		var p = Game.part(icon);
		p.setPos(mc.x, mc.y);
		p.setScale(1.5);
		p.sfr = 1.01;
		p.fadeType = 1;
		p.timer = 36;
		p.fadeLimit = 20;
		p.root.blendMode = BlendMode.ADD;

		// COLOR BURST
		var max = 16;
		for (i in 0...max) {
			var tw = new MovieClip(Data.TWINKLE);
			var p = new mt.fx.Spinner(tw, 2 + Seed.randVfx() * 16);
			p.onFinish = tw.dispose;
			p.launch(i * 6.28 / max, Seed.randVfx() * 3, Seed.randVfx() * 8);
			p.setPos(mc.x, mc.y);
			p.timer = 15 + Seed.randomVfx(30);
			if (Seed.randomVfx(8) == 0)
				p.timer += 30;
			p.fadeType = 2;
			p.frict = 0.99;
			Game.me.dm.add(p.root, Game.DP_FX);
			p.root.blendMode = BlendMode.ADD;
			Col.setColor(p.root, Col.getRainbow2(Seed.randVfx()));
		}
	}
}
