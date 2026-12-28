package iceway;

// (the typedefs of the original to flash.* are the classes of arkadeo, import.hx; MLib = mt.MLib)
typedef Grid<T> = Array<Array<T>>;

// (mt.kiroukou.math.Vec2 of the original: a point, its norm)
class Coord {
	public var x:Float;
	public var y:Float;

	public inline function new(x:Float, y:Float) {
		this.x = x;
		this.y = y;
	}

	public static inline function norm(v:Coord):Float {
		return Math.sqrt(v.x * v.x + v.y * v.y);
	}
}

enum MoveDir {
	MRight;
	MUp;
	MLeft;
	MDown;
}

enum GameStep {
	SInitGame;
	SLevelInit;
	SProcessing;
	SInteractive;
	SAnim;
	STransition;
	SGameOver;
	SFinish;
}

enum CollisionFlags {
	CTop;
	CBottom;
	CLeft;
	CRight;
}

enum CellFlags {
	Home;
	Boy;
	Girl;
	Border;
	Block;
	NoSkin;
	Lake;
	Forest;
	ExtendedCollision;
	Target;
	Kdo;
	GeneratorLocked;
}

class Lib {
	public static var GRID_WMAX:Int = 16;
	public static var GRID_HMAX:Int = 12;

	public static var MAX_LEVEL:Int = 20;

	public static var GRID_REAL_WMAX:Int = GRID_WMAX - 1;
	public static var GRID_REAL_HMAX:Int = GRID_HMAX - 1;

	public static var GRID_MID_WMAX:Int = GRID_WMAX >> 1;
	public static var GRID_MID_HMAX:Int = GRID_HMAX >> 1;

	public static var TILE_SIZE = 32;
	public static var TILE_MID_SIZE = TILE_SIZE >> 1;

	public static var WIDTH = GRID_WMAX * TILE_SIZE;
	public static var HEIGHT = GRID_HMAX * TILE_SIZE;

	public static inline var STAGE_WIDTH = 600;
	public static inline var STAGE_HEIGHT = 480;

	public static var MOVES_DIRS = [MUp, MRight, MDown, MLeft];

	public static inline var SELECTION_FILTER_COLOR = 0xFFFFFF;

	public static var KDO_COLORS = [0xB1F707, 0xFFA800, 0x00E0FF, 0xC46FE5, 0x3B3C3C];

	// the statics the game changes (setGridSize): back to the values of the original for every game
	public static function reset() {
		setGridSize(16, 12);
	}

	public static function setGridSize(width, height) {
		GRID_WMAX = width;
		GRID_HMAX = height;

		GRID_REAL_WMAX = GRID_WMAX - 1;
		GRID_REAL_HMAX = GRID_HMAX - 1;

		GRID_MID_WMAX = GRID_WMAX >> 1;
		GRID_MID_HMAX = GRID_HMAX >> 1;

		WIDTH = GRID_WMAX * TILE_SIZE;
		HEIGHT = GRID_HMAX * TILE_SIZE;
	}

	// a Bitmap of what the clip draws (BitmapData.draw of its bounds, the colour transform of the clip), at the place of
	// its bounds
	public static function snapshot(clip:DisplayObject):Bitmap {
		var bounds = clip.getRect(clip);
		var b = new BitmapData(Std.int(.5 + bounds.width), Std.int(.5 + bounds.height), true, 0x0);
		var m = new Matrix();
		m.translate(-bounds.x, -bounds.y);
		b.draw(clip, m);
		var bmp = new Bitmap(b);
		bmp.x = bounds.x;
		bmp.y = bounds.y;
		return bmp;
	}

	public static inline function isValidCoord(x:Int, y:Int) {
		return MLib.inRange(x, 0, Lib.GRID_WMAX - 1) && MLib.inRange(y, 0, Lib.GRID_HMAX - 1);
	}

	public static inline function isBorder(x:Int, y:Int) {
		return x == 0 || x == GRID_WMAX - 1 || y == 0 || y == GRID_HMAX - 1;
	}

	public static inline function getCoord(cell:GridCell, center:Bool = true) {
		return getCoord_XY(cell.x, cell.y, center);
	}

	public static inline function getCoord_XY(x:Int, y:Int, center:Bool = false) {
		return new Coord(x * Lib.TILE_SIZE + (center ? Lib.TILE_MID_SIZE : 0), y * Lib.TILE_SIZE + (center ? Lib.TILE_MID_SIZE : 0));
	}

	public static var MOVES = [[1, 0], [0, -1], [-1, 0], [0, 1]];

	public static inline function getDir(move:MoveDir) {
		return MOVES[Type.enumIndex(move)];
	}

	public static function getOppositeCol(col:CollisionFlags) {
		return switch (col) {
			case CLeft: CRight;
			case CRight: CLeft;
			case CTop: CBottom;
			case CBottom: CTop;
		}
	}

	public static function getOppositeMove(move:MoveDir) {
		return switch (move) {
			case MLeft: MRight;
			case MRight: MLeft;
			case MUp: MDown;
			case MDown: MUp;
		}
	}
}
