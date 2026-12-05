package iceway.anim;

// (the @:bitmap classes GirlTilesData / DogTilesData / BoyTilesData: the sheets girl.png, dog.png, boy.png in the sprite
// sheet of the game, cut by mt.deepnight.SpriteLib)
class TilesManager {
	public var girlTiles:SpriteLib;
	public var dogTiles:SpriteLib;
	public var boyTiles:SpriteLib;

	public function new() {
		initGirlTiles();
		initDogTiles();
		initBoyTiles();
	}

	// the reflections drawn by the asset pipeline: the name of a sheet
	public function nameOf(lib:SpriteLib):String {
		return lib == girlTiles ? "girl" : lib == dogTiles ? "dog" : "boy";
	}

	function initGirlTiles() {
		var w = 50;
		var h = 50;
		var b = BitmapData.fromTexture(Tex.one("girl"));
		var tiles = new SpriteLib(b);
		tiles.setDefaultCenter(0.32, 0.80);
		tiles.setUnit(w, h);
		tiles.sliceUnit("down", 0, 0, 7);
		tiles.sliceUnit("left", 0, 1, 7);
		tiles.sliceUnit("up", 0, 2, 7);
		tiles.sliceUnit("win", 0, 3);
		tiles.sliceUnit("oups", 0, 4, 8);
		// ANIMS
		tiles.setAnim("walk", [0, 1, 2, 3, 4, 5, 6], [4]);
		tiles.setAnim("missed", [0, 1, 2, 3, 4, 5, 6, 7], [4]);
		girlTiles = tiles;
	}

	function initDogTiles() {
		var w = 50;
		var h = 50;
		var b = BitmapData.fromTexture(Tex.one("dog"));
		var tiles = new SpriteLib(b);
		tiles.setUnit(w, h);
		tiles.setDefaultCenter(0.43, 0.75);
		//
		tiles.sliceUnit("down", 0, 1, 5);
		tiles.sliceUnit("up", 0, 2, 5);
		tiles.sliceUnit("left", 0, 0, 5);

		tiles.sliceUnit("fall_left", 0, 3, 3);
		tiles.sliceUnit("fall_down", 0, 4, 3);
		tiles.sliceUnit("fall_up", 0, 5, 3);

		// ANIMS
		tiles.setAnim("walk", [0, 1, 2, 3, 4], [4]);
		tiles.setAnim("fall", [0, 1, 2], [2]);

		dogTiles = tiles;
	}

	function initBoyTiles() {
		var w = 50;
		var h = 50;
		var b = BitmapData.fromTexture(Tex.one("boy"));
		var tiles = new SpriteLib(b);
		tiles.setUnit(w, h);
		tiles.setDefaultCenter(.45, .85);

		tiles.sliceUnit("cry", 0, 0, 8);

		tiles.sliceUnit("down", 0, 1, 7);
		tiles.sliceUnit("left", 0, 3, 7);
		tiles.sliceUnit("up", 0, 2, 7);
		// ANIMS
		tiles.setAnim("walk", [0, 1, 2, 3, 4, 5, 6], [4]);
		tiles.setAnim("cry_anim", [0, 1, 2, 3, 4, 5, 6, 7], [5]);
		boyTiles = tiles;
	}
}
