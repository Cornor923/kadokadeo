package animoz.ent;

import mt.bumdum9.Lib;
import mt.bumdum9.Tools;

class Ball extends Ent {
	// the animals of data.ods (DATA: their ids, in the order of the sheet)
	public static var DATA:Array<BallType> = Type.allEnums(BallType);

	public var vz:Float;
	public var score:Int;
	public var charge:Bool;
	public var type:BallType;
	public var skin:MovieClip;

	public var combos:Array<Array<Ball>>;

	var animal:Clip;

	public function new(?type:BallType) {
		super();
		charge = false;
		dropShadow();
		if (type == null)
			type = Game.me.getPoolType();
		setType(type);
		vz = 0;
		gy = 4;
		sy = 8;
		combos = [];
	}

	// SKINING
	public function setType(t:BallType) {
		type = t;
		animal = null;
		if (skin != null) {
			skin.parent.removeChild(skin);
			skin.dispose();
		}
		skin = getSkin(type);
		if (skin.smc != null)
			animal = skin.smc;
		root.addChild(skin);
	}

	// gfx.Ball on the frame of the animal, its `smc` stopped (on "stand")
	public static function getSkin(type:BallType):MovieClip {
		var mc = new MovieClip(Data.BALL);
		mc.gotoAndStop(Type.enumIndex(type) + 1);
		if (mc.smc != null)
			mc.smc.stop();
		return mc;
	}

	public function goto(lab:String) {
		if (animal != null)
			animal.gotoAndStop(lab);
	}

	// the label of `smc` is "stand" (Game.fxAmbient)
	public function isStanding() {
		return animal != null && animal.currentFrame == 1;
	}

	override function isBall() {
		return true;
	}

	// FX (Api.getPerf: 1, Api.isLowQuality: false)
	public function fxBurst() {
		var lim = 0;
		if (Game.me.ents.length > 120)
			lim++;
		if (Game.me.ents.length > 200)
			lim++;
		if (Game.me.ents.length > 300)
			lim++;
		if (Game.me.ents.length > 400)
			lim++;
		// GIBS
		var max = 4 >> lim;
		var cr = 3;
		for (i in 0...max) {
			var a = Seed.randVfx() * 6.28;
			var speed = 0.5 + Seed.randVfx() * 5;
			var p = new Limb(type, i + 1);
			p.vx = Math.cos(a) * speed;
			p.vy = Math.sin(a) * speed;
			p.vz = speed - 7;
			p.setPos(x + p.vx * cr, y + p.vy * cr, z + p.vz * cr);
			p.twist(16, 0.98);
		}
		// GUTS
		var max = 2 >> lim;
		var cr = 2;
		for (i in 0...max) {
			var a = Seed.randVfx() * 6.28;
			var speed = 1 + Seed.randVfx() * 3;
			var p = new Guts();
			p.vx = Math.cos(a) * speed;
			p.vy = Math.sin(a) * speed;
			p.setPos(x + p.vx * cr, y + p.vy * cr);
		}
		// BLOODS
		var max = 4 >> lim;
		for (i in 0...max) {
			var p = new Blood(1 + Seed.randVfx() * 2.2);
			var a = ((i + Seed.randVfx()) / max) * 6.28;
			var speed = Seed.randVfx() * 4;
			p.setPos(x, y, z);
			p.vx = Math.cos(a) * speed;
			p.vy = Math.sin(a) * speed;
			p.vz = speed - 3;
		}

		// BIG DROP: drawn in the blood of the board
		var drop = new MovieClip(Data.BLOOD_DROP);
		drop.rotation = Seed.randVfx() * 360;
		drop.gotoAndStop(3);
		var mc = new Sprite();
		mc.addChild(drop);
		var m = new Matrix();
		m.translate(shade.x, shade.y);
		Game.me.blood.draw(mc, m);
		drop.dispose();
		// CORE: Col.setColor(0xFF0000), the offsets -255 of green and blue: the multiplier 0 on them
		var core = new MovieClip(Data.BALL_CORE);
		var p = Game.part(core);
		Game.me.dm.add(p.root, Game.DP_GROUND);
		p.setPos(x, y);
		p.timer = p.fadeLimit = 10;
		p.fadeType = 2;
		core.colorTransform = new ColorTransform(1, 0, 0, 1);

		// PARTS
		var a = Tools.slice(skin, 4 >> lim);
		for (p in a) {
			Game.me.dm.add(p.root, Game.DP_FX);
			p.timer = p.fadeLimit = 15;
			p.fadeType = 2;

			var a = Math.atan2(p.y, p.x);
			var dist = Math.sqrt(p.x * p.x + p.y * p.y);
			p.vx = Math.cos(a) * dist * 0.1;
			p.vy = Math.sin(a) * dist * 0.1;
			// POS
			p.x += x;
			p.y += y;
			p.updatePos();
		}
	}

	public function register() {
		Game.me.balls.push(this);
	}

	public function unregister() {
		Game.me.balls.remove(this);
	}

	public function getNeiBall(di:Int) {
		var nsq = square.dnei[di];
		if (nsq == null)
			return null;
		return nsq.getBall();
	}

	// KILL
	public function burst() {
		fxBurst();
		unregister();
		kill();
	}

	override public function kill() {
		super.kill();
		skin.dispose();
	}
}
