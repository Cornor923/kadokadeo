package overdrive;

import overdrive.RoadEngine;

// The map of the road, one pixel per square of 32 px: the red channel is the ground (sand or road), the green and blue ones
// carry the objects a slice brings (Data.color) and, in the first column, where the road starts and its width. The slices to
// come are piled up, getBD shows the 40 rows around the screen.
class Road {
	public var widths:RandList<Int>;
	public var currentWidth:Int;
	public var newWidth(get, never):Int;
	public var height(get, never):Int;
	public var slices:Array<RoadSlice>;

	var scrollOffset:Int;
	var bd:BitmapData;
	var diff:Float;

	public function new() {
		scrollOffset = 0;
		setDifficulty(0);
		currentWidth = widths.draw(Game.random);
		slices = [];
	}

	function get_newWidth():Int {
		return currentWidth = widths.draw(Game.random);
	}

	function get_height():Int {
		var h = 0;
		for (s in slices)
			h += s.bd.height;
		return h;
	}

	public function scroll(delta:Int):Bool {
		if (slices.length == 0)
			return false;
		scrollOffset += delta;
		if (scrollOffset > slices[0].bd.height) {
			scrollOffset -= slices[0].bd.height;
			slices.shift().destroy();
			while (height < 80)
				RoadEngine.addSlice(this, Level.instance.level);
		}
		getBD(true);
		return true;
	}

	public function getBD(force:Bool = false):BitmapData {
		if (bd == null) {
			bd = new BitmapData(RoadWidth.XL + 10, 40, false);
			force = true;
		}
		if (force && slices.length > 0) {
			var i = 0;
			var left = bd.height;
			var from = new Rectangle(0, 0, bd.width, 0);
			var to = new Point(0, left);
			if (scrollOffset > 0) {
				from.height = slices[i].bd.height - scrollOffset;
				left -= Std.int(from.height);
				to.y = left;
				bd.copyPixels(slices[i].bd, from, to);
				i++;
			}
			while (left > 0 && i < slices.length) {
				if (left < slices[i].bd.height) {
					from.y = slices[i].bd.height - left;
					from.height = left;
					to.y = left = 0;
				} else {
					from.y = 0;
					from.height = slices[i].bd.height;
					left -= Std.int(from.height);
					to.y = left;
				}
				bd.copyPixels(slices[i].bd, from, to);
				i++;
			}
		}
		return bd;
	}

	public function upDifficulty() {
		setDifficulty(diff + 0.1);
	}

	// the harder, the narrower
	public function setDifficulty(d:Float) {
		diff = MathEx.clamp(d, 0, 1);
		switch (Math.round(diff * 3)) {
			case 0:
				setWidths(10, 5, 2, 0);
			case 1:
				setWidths(5, 10, 5, 2);
			case 2:
				setWidths(2, 5, 10, 5);
			default:
				setWidths(0, 2, 5, 10);
		}
	}

	function setWidths(xl:Int, l:Int, m:Int, s:Int) {
		widths = new RandList<Int>();
		widths.add(RoadWidth.XL, xl);
		widths.add(RoadWidth.L, l);
		widths.add(RoadWidth.M, m);
		widths.add(RoadWidth.S, s);
	}

	public function destroy() {
		for (s in slices)
			s.destroy();
		slices = [];
		if (bd != null)
			bd.dispose();
	}
}

class RoadWidth {
	public static inline var XL:Int = 18;
	public static inline var L:Int = 15;
	public static inline var M:Int = 12;
	public static inline var S:Int = 9;
}

class RoadSlice {
	public var bd:BitmapData;

	public function new(?objects:Array<ObjectsPattern>, width:Int, height:Int = 0) {
		if (height == 0)
			height = 20 + Game.random(8);
		bd = new BitmapData(RoadWidth.XL + 10, height, false, RoadEngine.SAND_COLOR);

		// the road, in the middle
		var start = Std.int((bd.width - width) / 2);
		bd.fillRect(new Rectangle(start, 0, width, height), RoadEngine.ROAD_COLOR);

		var px = bd.getPixel(0, 0) & 0xFF0000;
		bd.setPixel(0, height - 1, px | start << 8 | width);
		if (objects == null)
			return;

		// the objects, one by pixel of the last row (the first one the player reaches), with a value
		var x = 1;
		var y = height - 1;
		function put(type:ObjectType, v:Int = 0) {
			var px = bd.getPixel(x, y) & 0xFF0000;
			bd.setPixel(x, y, px | v << 8 | Data.color(type));
			x++;
		}
		for (o in objects)
			switch (o) {
				case PArmor: put(OArmor);
				case POverdrive: put(OOverdrive);
				case PRail: put(ORail, 8 + Game.random(14));
				case POil: put(OOil);
				case PDropper: put(ODropper, width - 2);
				case PRapidDropper: put(ORapidDropper, width - 2);
				case PShooter: put(OShooter, Std.int(230 / Game.TILE_SIZE));
				case PDoubleShooter:
					put(OShooter, Std.int(Game.HEI / 3 / Game.TILE_SIZE));
					put(OShooter, Std.int(Game.HEI / 3 * 2 / Game.TILE_SIZE));
				case PTripleShooter:
					put(OShooter, 2);
					put(OShooter, 6);
					put(OShooter, 10);
				case PMovingShooter: put(OMovingShooter, 1);
				case PLoner: put(OLoner);
				case PTrio: put(OTrio);
				case PSons: put(OSons);
				case PHarley: put(OHarley);
				case PHarleyV: put(OHarleyV);
				case PBikeLine: put(OBikeLine);
				case PSportCar: put(OSportCar);
				case PTruck: put(OTruck);
				case PTruckTwo: put(OTruckTwo);
				case PTruckFour: put(OTruckFour);
				case PTruckSix: put(OTruckSix);
				case PBus: put(OBus);
				case PLightCar: put(OLightCar);
				case PDelorean: put(ODelorean);
				case PLimo: put(OLimo);
				case PMonster: put(OMonster);
			}
	}

	public function destroy() {
		bd.dispose();
	}
}

enum GroundType {
	Asphalt;
	Sand;
	Unknown;
}
