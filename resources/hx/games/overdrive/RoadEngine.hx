package overdrive;

import overdrive.entities.Bonus;
import overdrive.entities.Dropper;
import overdrive.entities.Entity;
import overdrive.entities.Obstacle;
import overdrive.entities.Oil;
import overdrive.entities.Player;
import overdrive.entities.Rail;
import overdrive.entities.Shooter;

// Draws the road row by row (the texture of the ground, the borders, the decor) and brings what its map holds
class RoadEngine {
	public static inline var SAND_COLOR = 0xFF0000; // IMPORTANT: only use the red channel to leave the others for objects
	public static inline var ROAD_COLOR = 0x000000; // Same here

	static inline var SAND_SIZE = 384;
	static inline var ROAD_SIZE = 128;

	// rows between the one drawn and the one whose objects appear
	static inline var CHECK_OFFSET_Y = 2;

	// the colours (up left, up right, down left, down right) of the squares around each border
	static var GUIDES:Map<String, String> = [
		for (k => g in [
			"SRUL" => "RSSS", "SRUR" => "SRSS", "SRDR" => "SSSR", "SRDL" => "SSRS",
			"RSUL" => "SRRR", "RSUR" => "RSRR", "RSDR" => "RRRS", "RSDL" => "RRSR",
			"RS90" => "RSRS", "SR90" => "SRSR", "RS0" => "RRSS", "SR0" => "SSRR",
		]) g => k
	];

	// the ground of the game: "a" (sand and brown road) or "b" (stones and dirt road)
	public static var land:String;

	static var ySand:Int;
	static var yRoad:Int;
	static var lastRoadStart:Int;
	static var lastRoadWidth:Int;

	public static function init() {
		land = Game.random(2) == 0 ? "b" : "a";
		ySand = SAND_SIZE;
		yRoad = ROAD_SIZE;
		lastRoadStart = lastRoadWidth = 0;
	}

	// a slice of road and what it brings, for a level of the League (it goes up by 2)
	public static function addSlice(road:Road, level:Int, start:Bool = false) {
		var lvl = Std.int(level / 2);
		if (start) {
			road.slices.push(new RoadSlice(null, road.newWidth, 40));
			return;
		}
		var objects:Array<ObjectsPattern> = [];

		// Dropper
		if (lvl > 10 && Game.random(10) > 5)
			objects.push(PRapidDropper);
		else if (lvl > 6 && Game.random(10) > 5)
			objects.push(PDropper);

		// Rail
		if (objects.length == 0 && Game.random(16) == 0)
			objects.push(PRail);
		if (Game.random(10) == 0)
			objects.push(POil);

		// Shooter
		if (lvl > 1 && Game.random(10) > 6)
			objects.push(PShooter);
		else if (lvl > 2 && Game.random(10) > 5)
			objects.push(PMovingShooter);
		else if (lvl > 5 && Game.random(10) > 5)
			objects.push(PDoubleShooter);
		else if (lvl > 8 && Game.random(10) > 5)
			objects.push(PTripleShooter);

		// Obstacles
		var nObst = 0;
		while (nObst < Math.max(2, Math.min(lvl / 3, 8))) {
			if (lvl > 9 && Game.random(3) == 0) {
				objects.push([PTruckSix, PHarleyV, PSons, PBikeLine][Game.random(4)]);
				nObst++; // These count for 2
			} else if (lvl > 6 && Game.random(3) == 0)
				objects.push([PTruckFour, PTruckTwo, PLimo, PTrio][Game.random(4)]);
			else if (lvl > 3 && Game.random(3) == 0)
				objects.push([PLoner, PTruck, PBus, PMonster][Game.random(4)]);
			else
				objects.push([PSportCar, PLightCar, PDelorean, PHarley][Game.random(4)]);
			nObst++;
		}

		// Armor
		if (Game.random(20) == 0)
			objects.push(PArmor);
		// OD
		if (!Player.instance.isOD && Game.random(10) > 7)
			objects.push(POverdrive);

		road.slices.push(new RoadSlice(objects, road.newWidth));
	}

	// the row `offset` of the road drawn into the picture of the road, and the objects of the map reached
	public static function renderPart(road:Road, target:BitmapData, offset:Int = 0) {
		var map = road.getBD();
		drawGround(map, target, offset);

		var px = map.getPixel(0, offset + CHECK_OFFSET_Y);
		if (px & 0xFF0000 != px) {
			// the start of a slice: what it brings
			lastRoadStart = (px & 0x00FF00) >> 8;
			lastRoadWidth = px & 0x0000FF;
			var toSpawn:Array<Spawn> = [];
			for (x in 1...map.width) {
				var p = map.getPixel(x, offset + CHECK_OFFSET_Y);
				if (p & 0x0000FF != 0)
					addObjects(Data.ofColor(p & 0x0000FF), (p & 0x00FF00) >> 8, offset, toSpawn);
			}
			var shooters = 0;
			for (s in toSpawn)
				if (Std.isOfType(s.entity, Shooter))
					shooters++;
			Level.instance.setAllowedShooters(shooters);
			for (s in toSpawn)
				Level.instance.spawnEntity(s.entity, s.adaptY);
		}

		// decor
		if (Seed.randomVfx(3) == 0) {
			var o = Level.instance.baseObjects.draw(Seed.randomVfx);
			var x = decorX(o, map.width) * Game.TILE_SIZE;
			var name = switch (o) {
				case ORock: "stone_" + (Seed.randomVfx(5) + 1);
				case OSkull: "skull";
				default: "crack_" + Seed.randomVfx(4);
			}
			Level.instance.paint(name, x, CHECK_OFFSET_Y * Game.TILE_SIZE);
		}
	}

	// an object of the map: the entities it brings
	static function addObjects(type:ObjectType, v:Int, offset:Int, toSpawn:Array<Spawn>) {
		var start = lastRoadStart, width = lastRoadWidth;
		var e:Entity = null;
		var hx = 1;
		var hy = 0;
		switch (type) {
			case ORail:
				e = new Rail(v);
				hx = Std.int(start + width / 2) - Game.rand(0, 3, true);
				hy = -v - 1 + offset + CHECK_OFFSET_Y + 5;
			case OOil:
				e = new Oil();
				hx = start + Game.random(width - Math.ceil(e.w / Game.TILE_SIZE) - 2) + 1;
				hy = -Game.random(35);
			case ODropper:
				if (Game.random(2) == 0) {
					e = new Dropper(start + 1);
					hx = start + width - 3;
				} else {
					e = new Dropper(start + width - 3);
					hx = start + 1;
				}
			case ORapidDropper:
				if (Game.random(2) == 0) {
					e = new Dropper(start, true);
					hx = start + width - 2;
				} else {
					e = new Dropper(start + width - 2, true);
					hx = start;
				}
			case OShooter, OMovingShooter:
				e = new Shooter(v, type == OMovingShooter);
				hx = Std.int(start + width / 2);
			case OArmor, OOverdrive:
				e = new Bonus(type);
				hx = Std.int(start + Game.random(width - 3)) + 1;
				hy = offset - CHECK_OFFSET_Y - Game.random(10);
			default:
				addObstacle(type, start, width, toSpawn);
		}
		if (e != null) {
			e.x = hx * Game.TILE_SIZE;
			e.y = (hy + CHECK_OFFSET_Y) * Game.TILE_SIZE;
			toSpawn.push({entity: e, adaptY: false});
		}
	}

	static function decorX(o:ObjectType, totalWidth:Int):Int {
		// (out of the original, OBJ_RAND: a random of its own for the decor)
		inline function between(min:Int, max:Int):Int
			return min + Game.modRandom(max - min, Seed.randomVfx);
		return switch (o) {
			case OSkull, ORock:
				Seed.randomVfx(2) == 0 ? between(1, lastRoadStart - 1) : between(lastRoadStart + lastRoadWidth + 1, totalWidth - 1);
			default:
				between(lastRoadStart + 1, lastRoadStart + lastRoadWidth - 1);
		}
	}

	// a row of the map drawn at its place, or at another row of the picture
	public static function drawGround(map:BitmapData, target:BitmapData, offset:Int, ?row:Int) {
		// (the replay verifier of the site shows nothing: the picture of the road is not drawn)
		if (KadoKadeoManager.kkm.headless)
			return;
		var ts = Game.TILE_SIZE;
		var y = (row == null ? offset : row) * ts;

		ySand -= ts;
		var x = 0;
		while (x < target.width) {
			target.drawFrame(Frames.part("tex_sand_" + land, 0, ySand, SAND_SIZE, ts), x, y);
			x += SAND_SIZE;
		}
		if (ySand <= 0)
			ySand = SAND_SIZE;

		yRoad -= ts;
		for (x in 0...map.width) {
			if (map.getPixel(x, offset) & 0xFF0000 == 0)
				target.drawFrame(Frames.part("tex_road_" + land, (x * ts) % ROAD_SIZE, yRoad, ts, ts), x * ts, y);
			var b = getBorder(map, x, offset);
			if (b != null)
				target.drawFrame(Frames.get(b), x * ts - ts / 2, y + ts / 2);
		}
		if (yRoad <= 0)
			yRoad = ROAD_SIZE;
	}

	static function getBorder(map:BitmapData, x:Int, y:Int):Null<String> {
		// (out of the map: 0, the road)
		inline function at(x:Int, y:Int):String
			return map.getPixel(x, y) & 0xFF0000 == ROAD_COLOR ? "R" : "S";
		var k = GUIDES.get(at(x - 1, y) + at(x, y) + at(x - 1, y + 1) + at(x, y + 1));
		if (k == null)
			return null;
		// (the first draw of the original: new Rand(y * 6415327))
		var version = k == "RS90" || k == "SR90" ? new Rand(y * 6415327).random(2) : 0;
		return "border" + k + land + "_" + version;
	}

	static function addObstacle(t:ObjectType, start:Int, width:Int, list:Array<Spawn>) {
		var ts = Game.TILE_SIZE;
		function add(type:ObjectType, x:Float, y:Float):Obstacle {
			var e = new Obstacle(type);
			e.x = x;
			e.y = y;
			e.setOrigin(e.x);
			list.push({entity: e, adaptY: true});
			return e;
		}
		function follow(type:ObjectType, leader:Obstacle, x:Float, y:Float, dx:Int, dy:Int = 0) {
			add(type, x, y).follow(leader, dx, dy);
		}
		switch (t) {
			case OLoner, OSportCar, OBus, OTruck, OLightCar, ODelorean, OHarley, OMonster:
				var e = new Obstacle(t);
				// (e.w is 32 here: the width given to the random is negative, the obstacle can be anywhere on the right of
				// the start of the road, like in the original)
				e.x = (start + Game.random(width - e.w - 2) + 1) * ts;
				e.y = -Game.random(35) * ts;
				e.setOrigin(e.x);
				list.push({entity: e, adaptY: true});
			case OLimo:
				var e = new Obstacle(t);
				e.x = (Game.random(2) == 0 ? start + 1 : start + width - 2) * ts;
				e.y = -Game.random(35) * ts;
				e.setOrigin(e.x);
				e.behaviour = Crosser;
				list.push({entity: e, adaptY: true});
			case OTruckTwo:
				add(OTruck, (start + 3) * ts, 0);
				add(OTruck, (start + width - 3) * ts, 0);
			case OTruckFour:
				for (hx in [start + 3, start + width - 3]) {
					add(OTruck, hx * ts, 0);
					add(OTruck, hx * ts, -8 * ts);
				}
			case OTruckSix:
				for (side in [1, -1]) {
					var hx = side == 1 ? start + 5 : start + width - 5;
					add(OTruck, hx * ts, 0);
					add(OTruck, (hx + side) * ts, -6 * ts);
					add(OTruck, hx * ts, -12 * ts);
				}
			case OTrio:
				var hx = start + Game.random(width - 6) + 4;
				var leader = add(OTrio, hx * ts, 0);
				follow(OTrio, leader, (hx - 2.5) * ts - 20, ts, -2 * ts - 16);
				follow(OTrio, leader, (hx + 2.5) * ts + 20, ts, 2 * ts + 16);
			case OSons:
				var hx = start + Game.random(width - 9) + 1;
				for (i in 0...5)
					add(OSons, hx * ts, i * 2 * ts);
			case OHarleyV:
				var hx = start + Game.random(width - 4) + 2;
				var leader = add(OHarley, hx * ts, 0);
				for (i in 1...3) {
					follow(OHarley, leader, (hx - i) * ts, 2 * i * ts, -i * ts, 2 * i * ts);
					follow(OHarley, leader, (hx + i) * ts, 2 * i * ts, i * ts, 2 * i * ts);
				}
			case OBikeLine:
				var hx = start + Game.random(width - 6) + 1;
				var y = -(Game.random(8) + 1) * 4 * ts;
				var leader = add(OHarley, hx * ts, y);
				for (i in 1...4)
					follow(OHarley, leader, (hx + 2.5 * i) * ts, y, 2 * i * ts);
			default:
		}
	}
}

// adaptY: placed from the road being drawn, not from the top of its picture
typedef Spawn = {entity:Entity, adaptY:Bool};

enum ObjectsPattern {
	PLoner;
	PTrio;
	PSons;
	PHarley;
	PHarleyV;
	PBikeLine;
	PSportCar;
	PTruck;
	PTruckTwo;
	PTruckFour;
	PTruckSix;
	PBus;
	PLightCar;
	PDelorean;
	PLimo;
	PMonster;
	PShooter;
	PDoubleShooter;
	PTripleShooter;
	PMovingShooter;
	PDropper;
	PRapidDropper;
	PRail;
	POil;
	PArmor;
	POverdrive;
}
