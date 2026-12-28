package overdrive.ui;

// The effects, on mt.deepnight.Particle. The blurs and the glows of the original (a filter per particle) are drawn in the
// pictures of the sheet: discs of smoke, shines, sparks, trails (overdrive_assets.py)
class Fx {
	public static var instance(default, null):Fx;

	var tick:Int;
	var dm:DepthManager;
	// the OVERLAY of the original on the two grounds: white (the lines of the speed) is a SCREEN, weaker on the dark road;
	// black (the tyres) is the normal blend, weaker on the light road
	var lineAlpha:Float;
	var tireAlpha:Float;

	public function new(dm:DepthManager) {
		this.dm = dm;
		tick = 0;
		Particle.LIMIT = 150;
		var dark = RoadEngine.land == "a";
		lineAlpha = rnd(0.3, 0.6) * (dark ? 0.6 : 1);
		tireAlpha = dark ? 1 : 0.55;
		instance = this;
	}

	static inline function rnd(min:Float, max:Float, sign:Bool = false):Float
		return Seed.rangeVfx(min, max, sign);

	function register(p:Particle, ?b:BlendMode, layer:Int = Level.FX_DEPTH) {
		dm.add(p, layer);
		if (b != null && b != BlendMode.NORMAL)
			p.blendMode = b;
	}

	// a particle showing a picture of the sheet, by the pivot of the picture or by its middle
	function picture(x:Float, y:Float, anim:String, frame:Int = 1, centred:Bool = false):Particle {
		var p = new Particle(x, y);
		var b = new Bitmap(anim, frame);
		if (centred) {
			b.x = -b.width / 2;
			b.y = -b.height / 2;
		}
		p.addChild(b);
		return p;
	}

	// a blurred disc
	function disc(x:Float, y:Float, radius:Float, color:Int, alpha:Float):Particle {
		var n = Math.round((radius - Art.DISC_MIN) / Art.DISC_STEP) + 1;
		var p = picture(x, y, "disc", MathEx.clampi(n, 1, Tex.get("disc").length));
		var b = p.getChildAt(0);
		b.colorTransform = new ColorTransform((color >> 16 & 0xFF) / 255, (color >> 8 & 0xFF) / 255, (color & 0xFF) / 255);
		b.alpha = alpha;
		return p;
	}

	static function scrapColor():Int {
		return [0xEB854A, 0xC6673D, 0x613B15, 0xB3B3B3][Seed.randomVfx(4)];
	}

	public function smokeExplosion(x:Float, y:Float) {
		for (i in 0...7) {
			var p = disc(x + rnd(0, 3, true), y + rnd(0, 3, true), rnd(7, 15), 0x000000, rnd(0.4, 0.7));
			p.dx = rnd(1, 3, true);
			p.dy = rnd(3, 7);
			p.frictX = p.frictY = 0.96;
			p.life = rnd(3, 7);
			register(p);
		}
	}

	public function paint(x:Float, y:Float) {
		for (i in 0...7) {
			var p = new Particle(x + rnd(0, 3, true), y + rnd(0, 3, true));
			p.drawBox(rnd(1, 4), rnd(4, 8), scrapColor(), 1);
			p.dx = rnd(1, 3, true);
			p.dy = rnd(5, 7);
			p.dr = rnd(0, 10);
			p.frictX = p.frictY = 0.9;
			p.life = 10;
			register(p);
		}
	}

	// a ring that grows (its filters are in pixels of the screen, whatever its scale: not a picture)
	function ring(x:Float, y:Float, radius:Float, hole:Float, c1:Int, c2:Int) {
		var p = new Particle(x, y);
		var s = new Sprite();
		p.addChild(s);
		s.graphics.beginFill(c1, 0.5);
		s.graphics.drawCircle(0, 0, radius);
		s.graphics.drawCircle(0, 0, hole);
		s.graphics.endFill();
		s.filters = [new BlurFilter(8, 8), new GlowFilter(c2, 1, 32, 32, 2)];
		p.scaleX = p.scaleY = 0.01;
		var ds = 0.5;
		p.onUpdate = function() {
			p.scaleX += ds;
			p.scaleY += ds;
			ds *= 0.75;
		}
		p.life = 0;
		register(p, BlendMode.ADD);
	}

	public function heal(x:Float, y:Float) {
		ring(x, y, 50, 25, 0xCCCCFF, 0x8080FF);
	}

	public function nova(x:Float, y:Float) {
		ring(x, y, 100, 70, 0xCCCCFF, 0x8080FF);
	}

	public function smoke(x:Float, y:Float, col:Int) {
		for (i in 0...2) {
			var p = disc(x + rnd(0, 3, true), y + rnd(0, 3, true), rnd(3, 5), col, rnd(0.4, 0.7));
			p.dx = rnd(0, 0.5, true);
			p.dy = rnd(5, 15);
			p.frictX = p.frictY = 0.96;
			p.life = rnd(5, 10);
			register(p);
		}
	}

	public function sandTex(x:Float, y:Float, side:Int, gray:Bool) {
		var p = picture(x + rnd(0, 3, true), y + rnd(0, 3, true), gray ? "sand_4_gray" : "sand_4", true);
		p.rotation = rnd(0, 360);
		p.dx = rnd(0, 1, true);
		p.dy = rnd(5, 20);
		p.dr = rnd(3, 10) * side;
		p.frictX = p.frictY = 0.96;
		p.life = rnd(5, 10);
		register(p);
	}

	// the sparks of the car against a rail
	public function grind(x:Float, y:Float, side:Int) {
		var p = picture(x + rnd(12, 17) * side, y + rnd(0, 1), "spark");
		p.getChildAt(0).scaleY = rnd(30, 50) / Art.SPARK_HEIGHT;
		p.getChildAt(0).alpha = rnd(0.4, 0.7) / Art.SPARK_ALPHA;
		p.dy = rnd(15, 40);
		p.dx = rnd(0, 2) * -side;
		p.dr = -p.dx * 0.5;
		p.frictX = p.frictY = 0.89;
		p.life = 2;
		register(p, BlendMode.ADD);

		if (Seed.randomVfx(3) == 0) {
			p = new Particle(x + rnd(12, 17) * side, y + rnd(0, 20));
			p.drawBox(rnd(1, 4), rnd(4, 8), scrapColor(), 1);
			p.dx = rnd(1, 3) * side;
			p.dy = rnd(5, 7);
			p.dr = rnd(0, 10);
			p.frictX = p.frictY = 0.9;
			p.life = 10;
			register(p);
		}
	}

	// a white line with its glow: its two ends and its middle stretched between them
	public function bulletTrail(x:Float, y:Float, w:Float, d:Int) {
		var p = new Particle(x, y + rnd(0, 4, true));
		var x0 = rnd(3, 12) * d;
		var w = Math.max(2 * Art.TRAIL_END, w - rnd(10, 20));
		var size = Art.TRAIL_GLOW + Art.TRAIL_END;
		for (i in 0...3) {
			var b = new Bitmap("trail", i + 1);
			b.x = switch (i) {
				case 0: x0 - Art.TRAIL_GLOW;
				case 1: x0 + Art.TRAIL_END;
				default: x0 + w - Art.TRAIL_END;
			}
			if (i == 1)
				b.scaleX = (w - 2 * Art.TRAIL_END) / size;
			p.addChild(b);
		}
		p.da = -0.3;
		p.life = 1;
		register(p, BlendMode.ADD);
	}

	public function mineSmoke(x:Float, y:Float) {
		for (i in 0...7) {
			var p = disc(x + rnd(0, 3, true), y + rnd(0, 3, true), rnd(4, 10), 0xCCCCCC, rnd(0.4, 0.7));
			p.dx = rnd(0, 2, true);
			p.dy = rnd(0, 2, true) + Game.SPEED;
			p.frictX = p.frictY = 0.96;
			p.life = rnd(1, 3);
			register(p);
		}
	}

	// the lights of the car in overdrive
	public function ghostEyes(x:Float, y:Float) {
		for (i in 0...3)
			for (side in [-8, 8]) {
				var p = picture(x + side, y + i, "eye");
				p.dy = 5;
				p.life = 3;
				register(p);
			}
	}

	public function tireOil(x:Float, y:Float) {
		for (side in [-11, 11]) {
			var p = picture(x + side, y, "tire_1", true);
			p.getChildAt(0).alpha = tireAlpha;
			p.dy = Game.SPEED;
			p.life = 1;
			register(p);
		}
	}

	public function shine(x:Float, y:Float, vy:Float, r:Float = 1) {
		var p = picture(x, y, "shine", Seed.randomVfx(Tex.get("shine").length) + 1);
		p.getChildAt(0).scaleY = rnd(20 + 20 * r, 30 + 40 * r) / Art.SHINE_HEIGHT;
		p.life = 6;
		p.alpha = rnd(0.2, 0.5) * r;
		p.rotation = rnd(0, 180, true);
		p.dr = rnd(2, 5, true);
		p.dy = vy;
		register(p, Level.FLOOR_DEPTH);
	}

	public function text(txt:String, c:Int, s:Int, x:Float, y:Float) {
		addText(new EmbedText(txt, c, s), x, y).dy = -3;
	}

	public function plainText(txt:String, c:Int, s:Int, x:Float, y:Float) {
		addText(new EmbedText(txt, c, s, false), x, y);
	}

	function addText(t:EmbedText, x:Float, y:Float):Particle {
		var p = new Particle(x, y);
		p.addChild(t);
		p.life = 15;
		register(p, BlendMode.ADD);
		return p;
	}

	public function emitDark(x:Float, y:Float, ratio:Float) {
		if (rnd(0, 1) > ratio || tick % 2 != 0)
			return;
		var a = rnd(0, 6.28);
		var s = 4 + rnd(5, 10) * ratio;
		var p = picture(x + Math.cos(a) * (38 + rnd(8, 18) * ratio), y + Math.sin(a) * (46 + rnd(16, 26) * ratio), "dark");
		p.getChildAt(0).alpha = 0.3 + rnd(0, 0.3) + 0.4 * ratio;
		p.dx = Math.cos(a) * -s;
		p.dy = Math.sin(a) * -s;
		p.frictX = p.frictY = 0.8;
		p.life = 0;
		register(p, BlendMode.ADD);
	}

	public function isOD(x:Float, y:Float) {
		var p = new Particle(x + rnd(2, 5, true), y + rnd(0, 3, true));
		var b = new Bitmap("onde_1");
		b.x = -b.width / 2;
		b.y = -b.height;
		p.addChild(b);
		p.scaleX = 1 + (Seed.randomVfx(5) + 1) / 10;
		p.rotation = rnd(0, 10) * Seed.randomVfx(2) * 2 - 1;
		p.rotation += 180;
		p.ds = 0.95;
		p.frictX = p.frictY = 0.96;
		p.life = 3;
		register(p);
	}

	public function bossKill(x:Float, y:Float) {
		for (i in 0...7) {
			var p = picture(x + rnd(3, 8, true), y + rnd(3, 8, true), "skullBoss", true);
			var b = p.getChildAt(0);
			var r = rnd(0, 1);
			b.colorTransform = new ColorTransform(r, r, r); // to black
			b.scaleX = p.scaleY = Seed.randomVfx(3) == 0 ? 1 : 2;
			p.dx = rnd(3, 5, true);
			p.dy = rnd(3, 5, true);
			p.frictX = p.frictY = 0.85;
			p.life = rnd(5, 10);
			register(p);
		}
	}

	public function speedLines(lvl:Int) {
		var w = Game.WID;
		if (lvl > 1 || Seed.randomVfx(3) == 0)
			speedLine(rnd(0, w / 4), lvl);
		if (lvl > 1 && Seed.randomVfx(4) == 0)
			speedLine(w / 2 + rnd(0, w / 3, true), lvl);
		if (lvl > 1 || Seed.randomVfx(3) == 0)
			speedLine(rnd(w / 4 * 3, w), lvl);
	}

	function speedLine(x:Float, lvl:Int) {
		var p = picture(x - Level.instance.container.x, -Level.instance.container.y, "speed", true);
		p.getChildAt(0).alpha = lineAlpha;
		p.dy = 20 * lvl + rnd(0, 10);
		p.life = 2;
		register(p, BlendMode.SCREEN);
	}

	public function update() {
		tick++;
		Particle.update();
	}
}
