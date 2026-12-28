package iceway.gfx;

// A square of a path (the white rounded rectangle the original drew, with the filters of the selected character): its
// pictures drawn by the asset pipeline (frame 1: no filter, 2: the glow of the girl, 3: the glow of the dog). Its
// CLICK (the move of the path, Control.showPath) is made by Game.pollInputs, hitAt
class Selection extends Sprite {
	// the hit area of the original: (-5, -5) 42 x 42
	static inline var HIT = 5;

	var pic:Bitmap;
	var onClick:Null<Void->Void>;

	function new() {
		super();
		draw();
	}

	public function setCell(cell:GridCell) {
		var coord = Lib.getCoord(cell, false);
		x = coord.x;
		y = coord.y;
		visible = true;
		Game.me.dm.over(this);
		return this;
	}

	public function setFilters(filters:Array<BitmapFilter>) {
		var f = 1;
		if (filters != null && filters.length > 0) {
			var g = Std.downcast(filters[0], GlowFilter);
			f = g != null && g.color == 0x44B9EB ? 3 : 2;
		}
		pic.setAnim("Selection", f);
		return this;
	}

	function draw() {
		pic = new Bitmap("Selection", 1);
		addChild(pic);
	}

	public function bindOnClick(cb:Void->Void) {
		onClick = cb;
	}

	public function unbindAll() {
		onClick = null;
	}

	static var _free:List<Selection>;
	static var _used:List<Selection>;

	public static function reset() {
		_free = new List();
		_used = new List();
	}

	public static function get():Selection {
		if (_free.length == 0) {
			_free.add(new Selection());
		}
		var s = _free.pop();
		if (s.parent == null) {
			Game.me.dm.add(s, Game.DM_GAME);
		}
		Game.me.dm.over(s);
		_used.add(s);
		return s;
	}

	public static function cleanAll() {
		for (s in _used) {
			free(s);
		}
	}

	public static function free(s:Selection) {
		s.unbindAll();
		s.visible = false;
		s.pic.setAnim("Selection", 1);
		_used.remove(s);
		_free.add(s);
	}

	// the CLICK of the square under the point (the root of the level): the topmost shown one with a click
	public static function hitAt(px:Float, py:Float):Null<Void->Void> {
		var best:Selection = null;
		for (s in _used) {
			if (!s.visible || s.onClick == null || s.parent == null)
				continue;
			if (px >= s.x - HIT && px < s.x + Lib.TILE_SIZE + HIT && py >= s.y - HIT && py < s.y + Lib.TILE_SIZE + HIT)
				if (best == null || s.parent.getChildIndex(s) > best.parent.getChildIndex(best))
					best = s;
		}
		return best == null ? null : best.onClick;
	}
}
