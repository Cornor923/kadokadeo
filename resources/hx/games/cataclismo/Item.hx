package cataclismo;

import cataclismo.ui.Piece;

// A cell of the board: its data and its picture. (pk, the prize tokens of Arkadeo hidden in the pieces, are not ported.)
class Item {
	public var id:Int;
	public var cycle:Int;

	public var type:Int;
	public var color:Int;
	// needed to complete level
	public var protected:Bool;

	public var mc:Piece;

	public static var TYPE_EMPTY = 0;
	public static var TYPE_NORMAL = 2;
	public static var TYPE_STONE = 1;

	public function new() {
		type = TYPE_EMPTY;
	}

	public function init(_type:Int, _color:Int, _id:Int, _cycle:Int, _protected = false) {
		type = _type;
		color = _color;
		id = _id;
		cycle = _cycle;
		protected = _protected;
	}

	/**
	 * init visual part
	 */
	public function render() {
		if (mc != null)
			mc.detach();
		mc = new Piece(cycle, type == TYPE_NORMAL ? color : (type == TYPE_STONE ? Piece.STONE : Piece.EMPTY));
		mc.x = Level.CENTER_X;
		mc.y = Level.CENTER_Y;
		mc.rotation = id * (360 / 12);
	}
}
