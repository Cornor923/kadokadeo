package overdrive.entities;

class Obstacle extends Entity {
	var xTarget:Int;
	var xOrigin:Float;
	var reference:Obstacle;
	var refOffset:IntPoint;
	var isAvoiding:Bool;

	public var behaviour:Behaviour;
	public var canAvoid:Bool;
	public var monster:Bool;

	public function new(type:ObjectType) {
		super(type);
		version = data.boss && Game.random(4) == 0 ? 666 : Game.random(data.versions);
		dy = Game.SPEED * switch (type) {
			case OSportCar: 0.2;
			case OSons: 0.4;
			case OHarley, OMonster, OLightCar: 0.3;
			case ODelorean: 0.1;
			case OBus, OLimo: 0.5;
			case OTrio: 0.6;
			case OTruck: 0.45;
			case OLoner: 0.7;
			default: 1;
		}
		setOffset(new IntPoint(-Std.int(w / 2), -Std.int(w / 2)));
		xOrigin = 0;
		xTarget = 0;
		behaviour = Leader;
		refOffset = new IntPoint();
		monster = type == OMonster || type == OLimo;
		canAvoid = !monster;
		isAvoiding = false;
		needGroundType = true;
	}

	public function setOrigin(x:Float) {
		xOrigin = x;
		xTarget = Std.int(xOrigin + Game.rand(10, 30, true));
	}

	public function follow(leader:Obstacle, dx:Int, dy:Int) {
		behaviour = Follower;
		reference = leader;
		refOffset = new IntPoint(dx, dy);
	}

	public function avoid(x:Float) {
		if (!canAvoid || isAvoiding)
			return;
		xTarget = Std.int(x);
		xOrigin = xTarget;
		isAvoiding = true;
	}

	override public function update(?ground:GroundType) {
		super.update();
		if (offset.x != 0 && offset.x != -Std.int(w / 2))
			setOffset(new IntPoint(-Std.int(w / 2), -Std.int(w / 2)));

		if (ground == Sand) {
			if (x < Level.instance.roadWidth / 2)
				xTarget += 10;
			xOrigin = xTarget;
		}

		if (health > 0 && spinning == 0) {
			switch (behaviour) {
				case Leader:
					if (xTarget != 0 && Math.abs(xTarget - x) < 2)
						x = xTarget;
					if ((xTarget == 0 || xTarget == x) && Game.random(8) == 0) {
						var tmpX = Std.int(xOrigin + Game.rand(5, 20, true));
						if (Level.instance.getColliding(this, Std.int(tmpX * 1.2 - x)).length == 0) {
							xTarget = tmpX;
							isAvoiding = false;
						}
					}
				case Follower:
					if (reference != null && !isAvoiding) {
						if (Game.random(4) == 0)
							xTarget = Std.int(reference.x + refOffset.x);
						else
							xTarget = Std.int(reference.x + refOffset.x + Game.rand(0, 5, true));
					}
				case Crosser:
			}
			var k = isAvoiding ? 0.3 : 0.1;
			if (x < xTarget)
				dx = Math.min(Game.SPEED * 0.3, (xTarget - x) * k);
			else
				dx = Math.max(-Game.SPEED * 0.3, (xTarget - x) * k);
		} else if (spinning == 0)
			dx *= 0.8;
	}
}

enum Behaviour {
	Leader;
	Follower;
	Crosser;
}
