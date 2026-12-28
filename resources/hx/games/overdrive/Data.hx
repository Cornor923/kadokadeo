package overdrive;

// what the road can bring (the types of the League)
typedef OT = ObjectType;

enum ObjectType {
	ORail;
	ODropper;
	ORapidDropper;
	OShooter;
	OMovingShooter;
	OLoner;
	OTrio;
	OSons;
	OHarley;
	OHarleyV;
	OBikeLine;
	OSportCar;
	OTruck;
	OTruckTwo;
	OTruckFour;
	OTruckSix;
	OBus;
	OLightCar;
	ODelorean;
	OLimo;
	OMonster;

	PlayerCar;
	Ghost;

	ODrop;
	OWarningShot;
	OShot;
	OExplosion;
	OBulletImpact;
	OOil;

	OArmor;
	OOverdrive;

	ORock;
	OSkull;
	OCrack;
}

class Data {
	// the blue channel of a pixel of the map of the road for each object it brings (RoadSlice writes it, RoadEngine reads it)
	static var COLORS:Map<ObjectType, Int> = [
		ORail => 0xFF, ODropper => 0xFE, ORapidDropper => 0xFD, OShooter => 0xFC, OMovingShooter => 0xF9, OLoner => 0xF8, OTrio => 0xF7,
		OSons => 0xF6, OArmor => 0xF5, OOverdrive => 0xF4, OSportCar => 0xF3, OTruck => 0xF2, OBus => 0xF1, OLightCar => 0xF0,
		ODelorean => 0xEF, OOil => 0xEC, OHarley => 0xEB, OHarleyV => 0xEA, OBikeLine => 0xE9, OTruckTwo => 0xE8, OTruckFour => 0xE7,
		OTruckSix => 0xE6, OLimo => 0xE5, OMonster => 0xE4,
	];

	// name in the sheet, versions, boss, side frames, flippable (if not: _l and _r frames), shadow offset, shadow name
	static var VEHICLES:Map<ObjectType, AnimData> = [
		PlayerCar => new AnimData("car", 1, false, 2, false),
		Ghost => new AnimData("ghost", 1, false, 1, true, "car"),
		ODropper => new AnimData("tank", 2, true, 1, false),
		OShooter => new AnimData("hovercraft", 1, false, 0, true, 80, 80),
		OLoner => new AnimData("van", 5, true, 1, true),
		OTrio => new AnimData("pickup", 4, true, 1, false),
		OSons => new AnimData("bike", 5, false, 1, true),
		OSportCar => new AnimData("sport", 4, true, 1, true, 50),
		OTruck => new AnimData("truck", 5, true, 2, true),
		OBus => new AnimData("bus", 1, true, 2, false),
		OHarley => new AnimData("harley", 5, false, 1, true),
		OLightCar => new AnimData("light", 4, true, 1, true, -50, -10),
		ODelorean => new AnimData("delorean", 1, false, 1, true),
		OLimo => new AnimData("limo", 1, false, 1, false),
		OMonster => new AnimData("struck", 2, false, 0, false),
	];

	public static inline function color(type:ObjectType):Int {
		return COLORS.get(type);
	}

	public static function ofColor(c:Int):Null<ObjectType> {
		for (t => v in COLORS)
			if (v == c)
				return t;
		return null;
	}

	public static inline function vehicle(type:ObjectType):AnimData {
		return VEHICLES.get(type);
	}

	// the score from a level to the next one
	public static inline function levelScore(level:Int):Int {
		return 500 + 750 * level;
	}
}

class AnimData {
	public var name:String;
	public var versions:Int;
	public var boss:Bool;
	public var sideFrames:Int;
	public var flippable:Bool;
	public var shadowOffset:IntPoint;
	public var shadowName:String;

	public function new(name:String, versions:Int, boss:Bool, sideFrames:Int, flippable:Bool, shadowX:Int = 0, shadowY:Int = 0, ?shadowName:String) {
		this.name = name;
		this.versions = versions;
		this.boss = boss;
		this.sideFrames = sideFrames;
		this.flippable = flippable;
		this.shadowOffset = new IntPoint(shadowX, shadowY);
		this.shadowName = shadowName != null ? shadowName : name;
	}
}
