package iceway;

// The effects (the snow, the dust under the feet): pictures only, on the random of the effects (Seed.*Vfx: Std.random,
// Math.random and the random of MLib in the original). The in-game prizes of Arkadeo are not ported (spawnKdo, kdoFound).
class Fx {
	public static var windForce:Float = 0.2;

	// AKApi.getPerf of the Arkadeo HTML5 port (Iceway: 0.8, the number of flakes)
	public static inline var PERF = 0.8;

	public static function reset() {
		windForce = 0.2;
	}

	public static function initSnow() {
		var offset = 80;
		Particle.DEFAULT_SNAP_PIXELS = false;
		Particle.WINDX = windForce;
		Particle.DEFAULT_BOUNDS = new Rectangle(-offset, -offset, Lib.STAGE_WIDTH + offset, Lib.STAGE_HEIGHT + offset);
		//
		var count = Std.int(PERF * 25);
		for (i in 0...count) {
			Fx.makeSnowParticle(Seed.randVfx() * Lib.STAGE_HEIGHT);
		}
	}

	public static function makeSnowParticle(ypos:Float, ?lifes = 0) {
		var ox = Game.me.gameContainer.x;
		var oy = Game.me.gameContainer.y;
		//
		var p = new Particle();
		var gfx = new iceway.gfx.Flocon();
		gfx.gotoAndPlay(1 + Seed.randomVfx(gfx.totalFrames));
		p.addChild(gfx);
		p.blendMode = BlendMode.SCREEN;
		var depth = lifes + Seed.randVfx() * 150;
		p.scaleX = p.scaleY = 3 * depth / 100;
		p.delay = Seed.randomVfx(100);
		p.setPos(-40 + Seed.randVfx() * (Lib.STAGE_WIDTH + 80) - ox, ypos - oy);
		p.gy = (.7 + .3 * Seed.randVfx()) * (depth);
		p.dr = 1 + (0.4 * lifes);
		p.life = 1000;
		p.frictX = p.frictY = 0.01;
		// (callback(makeSnowParticle, -50, lifes++): the same lifes; the timeline of the dead flake stops)
		var l = lifes++;
		p.onKill = function() {
			gfx.dispose();
			makeSnowParticle(-50, l);
		};
		Game.me.dm.add(p, Game.DM_FX);
	}

	public static function makeSnowDust(cx:Float, cy:Float, ground:Float) {
		var p = new Particle(cx, cy);
		p.addChild(new iceway.gfx.Eclat());
		p.scaleX = p.scaleY = 0.4 + .8 * Seed.randVfx();
		p.rotation = Seed.randomVfx(360);
		p.life = 70 + Seed.randomVfx(100);
		p.dy = -(.5 + Seed.randVfx() * 3);
		p.dx = MLib.frandRangeSym(.5);
		p.bounce = 0.05;
		p.onBounce = function() {
			p.dx = 0;
		}
		p.fl_wind = false;
		p.groundY = ground;
		p.gy += 1;
		Game.me.dm.add(p, Game.DM_GROUND);
	}
}
