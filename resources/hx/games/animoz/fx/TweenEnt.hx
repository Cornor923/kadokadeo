package animoz.fx;

import mt.bumdum9.Lib;

// The effects that go with a jump (TweenEnt.addFx). OUTLINE_COLOR, SHAPE_COLOR (drawn in the plasma), SHAKE, HEART and
// RAINBOW were only used by the end of a level of the LvUP (fx.Exit): not ported
enum TweenFx {
	UP_DOWN(b:animoz.ent.Ball);
	TWINKLE;
	FLOWERS;
	GRASS;
	FLYING_PARTS;
}

// An animal jumping to a point (the queue, a wave, an escape): its time is its length at `speed` px a frame
class TweenEnt extends mt.fx.Fx {
	var down:Bool;
	var ent:Ent;
	var jump:Float;

	public var tw:Tween;

	var spc:Float;
	var fxs:Array<TweenFx>;
	var op:{x:Float, y:Float};
	var timer:Int;

	public function new(ent:Ent, tx:Float, ty:Float, jump = 0.0, speed = 20) {
		super();
		down = false;
		this.ent = ent;
		this.jump = jump;
		tw = new Tween(ent.x, ent.y, tx, ty);
		var dist = tw.getDist() + jump * Math.PI * 0.5;
		spc = speed / dist;
		fxs = [];
		op = {x: ent.root.x, y: ent.root.y};
		timer = 0;
	}

	public function addFx(f:TweenFx) {
		fxs.push(f);
		switch (f) {
			case UP_DOWN(b):
				b.goto("up");
			default:
		}
	}

	override function update() {
		super.update();
		Game.me.forceZSort = true;
		op.x = ent.root.x;
		op.y = ent.root.y;
		coef = Math.min(coef + spc, 1);

		var c = curve(coef);
		var pos = tw.getPos(c);

		ent.x = pos.x;
		ent.y = pos.y;
		ent.z = -Math.sin(coef * 3.14) * jump;
		ent.updatePos();

		++timer;

		for (f in fxs.copy()) {
			switch (f) {
				case TWINKLE:
					var ec = 20;
					var spark = new MovieClip(Data.SPARK);
					var p = Game.part(spark);
					spark.gotoAndPlay(Seed.randomVfx(spark.totalFrames));
					p.setPos(ent.root.x + (Seed.randVfx() * 2 - 1) * ec, ent.root.y + (Seed.randVfx() * 2 - 1) * ec);
					p.timer = 15 + Seed.randomVfx(15);
					p.fadeType = 1;
					p.setScale(1 + Seed.randVfx());
					p.root.blendMode = BlendMode.ADD;
					Filt.glow(p.root, 8, 1.5, 0xFFFFFF);

					Game.me.dm.add(p.root, Game.DP_FX);

					var dx = ent.root.x - op.x;
					var dy = ent.root.y - op.y;
					var sp = 0.1 + Seed.randVfx() * 0.2;

					p.vx = dx * sp;
					p.vy = dy * sp;
					p.frict = 0.9;
				case FLOWERS:
					if (!down) {
						var ec = 20;
						var flower = new MovieClip(Data.FLOWER_PARTICLE);
						var p = Game.part(flower);
						flower.gotoAndPlay(Seed.randomVfx(flower.totalFrames));
						p.setPos(ent.root.x + (Seed.randVfx() * 2 - 1) * ec, ent.root.y + (Seed.randVfx() * 2 - 1) * ec);
						p.timer = 15 + Seed.randomVfx(15);
						p.fadeType = 1;
						p.setScale(.2 + .2 * Seed.randVfx());
						p.root.blendMode = BlendMode.ADD;
						Game.me.dm.add(p.root, Game.DP_ENTS);

						var dx = ent.root.x - op.x;
						var dy = ent.root.y - op.y;
						var sp = 0.1 + Seed.randVfx() * 0.2;

						p.vx = dx * sp;
						p.vy = dy * sp;
						p.frict = 0.9;
					}
				case UP_DOWN(b):
					if (coef > 0.5 && !down) {
						b.goto("down");
						down = true;
					}
					if (coef == 1) {
						b.goto("stand");
					}

				case GRASS:
					if (coef == 1) {
						for (i in 0...8) {
							var ec = 20;
							var grass = new MovieClip(Data.GRASS_PARTICLE);
							var p = Game.part(grass);
							grass.gotoAndPlay(Seed.randomVfx(grass.totalFrames));
							p.setPos(ent.root.x + (Seed.randVfx() * 2 - 1) * ec, ent.root.y + (Seed.randVfx() * 2 - 1) * ec);
							p.timer = 25 + Seed.randomVfx(15);
							p.fadeType = 1;
							p.setScale(.4 + .3 * Seed.randVfx());
							p.vr = Seed.rangeVfx(-5, 5);
							p.rfr = 0.95;
							p.vx = Seed.rangeVfx(-5, 5);
							p.vy = Seed.rangeVfx(-.1, -1.5);
							p.frict = 0.95;
							Game.me.dm.add(p.root, Game.DP_FX);
						}
					}

				case FLYING_PARTS:
					if (Seed.randomVfx(4) == 0) {
						// (particles.shuffle().first(): one of the four)
						var mc = new MovieClip([
							Data.FLOWER_PARTICLE,
							Data.HEART_PARTICLE,
							Data.RAINBOW_PARTICLE,
							Data.GRASS_PARTICLE
						][Seed.randomVfx(4)]);
						var p = Game.part(mc);
						//
						var ec = 10;
						p.setPos(ent.root.x + (Seed.randVfx() * 2 - 1) * ec, ent.root.y + (Seed.randVfx() * 2 - 1) * ec);
						p.timer = 30 + Seed.randomVfx(15);
						p.weight = (0.05 + Seed.randVfx() * 0.1);
						p.fadeType = 1;
						p.setScale(.3 + .3 * Seed.randVfx());

						p.vr = Seed.rangeVfx(-5, 5);
						p.rfr = 0.95;
						p.vx = Seed.rangeVfx(-5, 5);
						p.vy = Seed.rangeVfx(-.1, -1.5);
						p.frict = 0.95;
						Game.me.dm.add(p.root, Game.DP_FX);
					}
			}
		}

		if (coef == 1)
			kill();
	}
}
