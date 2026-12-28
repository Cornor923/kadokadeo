package overdrive.entities;

import overdrive.entities.Entity;
import overdrive.ui.Fx;

class Player extends Entity {
	public static inline var MAXIMUM_OVERDRIVE = 440;
	public static inline var MAXIMUM_OVERHEAT = 300;
	static inline var BASE_OH = 7;
	public static inline var MAX_DRAG_SAND = 10;

	public static var instance:Player;

	public var overdrive:Int;
	public var isOD:Bool;
	public var overheat(default, null):Int;

	public var speedRatio(get, never):Float;
	public var overheatRatio(get, never):Float;
	public var overdriveRatio(get, never):Float;

	public var forceOH:Int;
	public var grindSide:Int;
	public var dragSand:Int;
	public var scoreMod:Float;

	public function new() {
		super(PlayerCar);
		maxHealth = 2;
		overdrive = 0;
		isOD = false;
		overheat = MAXIMUM_OVERHEAT;
		scoreMod = 1;
		forceOH = 0;
		grindSide = 0;
		dragSand = 0;
		instance = this;
		setOffset(new IntPoint(-16, -16));
	}

	override public function update(?ground:GroundType) {
		super.update();
		var level = Level.instance;
		var xx = Game.WID / 2 - level.container.x;
		var yy = Game.HEI / 2 - level.container.y;

		if (overdrive >= MAXIMUM_OVERDRIVE)
			overdrive = MAXIMUM_OVERDRIVE;
		if (!isOD && overdrive >= MAXIMUM_OVERDRIVE / 3) {
			if (bmp.filters.length == 0)
				Fx.instance.text("OVERDRIVE READY", Game.COL_BLUE, 48, xx, yy - 65);
			var s = 5 + Seed.randomVfx(10);
			bmp.filters = [new GlowFilter(Game.COL_BLUE, 0.2 + Seed.randomVfx(4) / 10, s, s)];
		}

		if (isOD) {
			Fx.instance.ghostEyes(center.x, bottomRight.y - 8);
			if (Seed.randomVfx(100) < 33)
				Fx.instance.isOD(center.x, center.y);
			overdrive -= 3;
			var step = Std.int(overdrive / 3);
			if (step == 90 || step == 60 || step == 30)
				Fx.instance.text(Std.string(Std.int(step / 30)), Game.COL_BLUE, 80, xx, yy - 40);
			if (overdrive <= 0) {
				stopOD();
				Fx.instance.text("0", Game.COL_BLUE, 80, xx, yy - 40);
			}
		}

		if ((health == 1 || ground == Sand) && !isOD) {
			shakeOffset.x = shakeOffset.x == 0 ? Game.sign() : -shakeOffset.x;
			if (health == 1)
				Fx.instance.smoke(x, y - 8, 0x333333);
			if (ground == Sand)
				shakeOffset.y = shakeOffset.y == 0 ? Game.sign() : 0;
		} else
			shakeOffset.x = shakeOffset.y = 0;

		if (overheat < MAXIMUM_OVERHEAT)
			overheat++;

		if (forceOH > 0) {
			doOverheat();
			forceOH--;
			Fx.instance.grind(x, y + 8, grindSide);
		}

		if (dragSand > 0) {
			if (dragSand < MAX_DRAG_SAND) {
				var gray = RoadEngine.land == "b";
				if (dragSand & 3 == 0) {
					Fx.instance.sandTex(x - 12, bottomRight.y, 1, gray);
					Fx.instance.sandTex(x + 12, bottomRight.y, -1, gray);
				}
				if (dragSand % 5 == 0 && gray)
					level.paint("sand_" + (Seed.randomVfx(4) + 1), center.x, center.y);
			}
			dragSand--;
		}

		// the further the car is, the more points
		var sy = getScreenPos().y;
		var sm = 0.5;
		var col = Game.COL_RED;
		if (sy < Game.HEI * 0.33) {
			sm = 2.0;
			col = Game.COL_GREEN;
			Fx.instance.speedLines(2);
			if (!isOD && overdrive < MAXIMUM_OVERDRIVE) {
				overdrive++;
				Fx.instance.emitDark(center.x, center.y, 1);
			}
		} else if (sy < Game.HEI * 0.66) {
			sm = 1.5;
			col = Game.COL_YELLOW;
			Fx.instance.speedLines(1);
		} else if (sy < Game.HEI * 0.85) {
			sm = 1.0;
			col = Game.COL_YELLOW;
		}
		if (scoreMod != sm) {
			scoreMod = sm;
			Fx.instance.text("x" + sm, col, Std.int(18 + 10 * sm), center.x, topLeft.y);
		}

		if (spinning == 0)
			dx *= 0.65;
		if (Math.abs(dx) < 0.05)
			dx = 0;
		dy *= 0.65;
		if (Math.abs(dy) < 0.05)
			dy = 0;
	}

	override function onCtrlUnlock() {
		if (grindSide != 0)
			dx = 5 * -grindSide;
		grindSide = 0;
	}

	override public function loseControl(duration:Int) {
		super.loseControl(isOD ? Std.int(duration * 0.5) : duration);
	}

	public function hit() {
		if (protection > 0 || isOD)
			return;
		health--;
		protection = 30;
		Fx.instance.smokeExplosion(center.x, center.y);
		Fx.instance.paint(center.x, center.y);
		Level.instance.addExplosion(center.x, center.y, dx, dy, 1);
		if (health == 0) {
			ctrlLock = 99999;
			protection = 99999;
			FTimer.delay(Level.instance.gameOver, 30);
			for (i in 1...4)
				FTimer.delay(explode, 7 * i);
		}
	}

	function explode() {
		inline function away()
			return (5 + Seed.randomVfx(20)) * Seed.signVfx();
		Level.instance.addExplosion(center.x + away(), center.y + away(), dx, dy, 1);
	}

	public function heal() {
		if (health > 1)
			return;
		health++;
		Fx.instance.heal(center.x, center.y);
	}

	public function doOverheat() {
		overheat = MathEx.maxi(overheat - (BASE_OH + 1), 0); // to cancel the +1 in update
		if (overheat == 0) {
			overheat = MAXIMUM_OVERHEAT;
			if (!isOD) {
				hit();
				if (grindSide != 0)
					dx = 10 * -grindSide;
				grindSide = 0;
			} else
				stopOD();
		}
	}

	public function doGrind(duration:Int, side:Int) {
		ctrlLock = duration;
		grindSide = side;
		if (protection == 0)
			forceOH = duration;
	}

	public function startOD() {
		if (overdrive < MAXIMUM_OVERDRIVE / 3)
			return;
		bmp.filters = [];
		isOD = true;
		var xx = Game.WID / 2 - Level.instance.container.x;
		var yy = Game.HEI / 2 - Level.instance.container.y;
		if (overdrive == MAXIMUM_OVERDRIVE)
			Fx.instance.text("MAXIMUM", Game.COL_BLUE, 130, xx, yy - 110);
		Fx.instance.text("OVERDRIVE", Game.COL_BLUE, 120, xx, yy);
		Fx.instance.nova(center.x, center.y);
	}

	function stopOD() {
		isOD = false;
		overdrive = 0;
	}

	override function getFrameName():FrameChange {
		var car = isOD ? "ghost0_" : health <= 1 ? "car1_" : "car0_";
		var r = MathEx.ratio(dx, 0, Game.SPEED * 0.5);
		var right = r > 0;
		var n = Std.int(Math.abs(Math.round(r * data.sideFrames)));
		// (the ratio of a car thrown by a shot or a rail goes over 1)
		if (n > data.sideFrames)
			n = data.sideFrames;
		var name = n > 0 ? car + sideName(n - 1, right) : nextFrame(car + "idle");
		return {name: name, flipped: isOD && right};
	}

	override function get_data():AnimData {
		return Data.vehicle(isOD ? Ghost : PlayerCar);
	}

	function get_speedRatio():Float {
		return MathEx.ratio(dy / 0.65, 0, Std.int(Game.SPEED * 0.5));
	}

	function get_overheatRatio():Float {
		return 1 - MathEx.ratio(overheat, 0, MAXIMUM_OVERHEAT);
	}

	function get_overdriveRatio():Float {
		return MathEx.ratio(overdrive, 0, MAXIMUM_OVERDRIVE);
	}
}
