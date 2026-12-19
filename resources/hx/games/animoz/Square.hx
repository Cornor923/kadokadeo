package animoz;

// The button of a square: what its CLICK, MOUSE_OVER and MOUSE_OUT do
typedef SquareButton = {
	act:Void->Void,
	over:Void->Void,
	out:Void->Void,
}

class Square {
	public var tag:Int;
	public var selectable:Int;

	public var x:Int;
	public var y:Int;
	public var nei:Array<Square>;
	public var dnei:Array<Square>;

	public var ent:Ent;
	public var bonus:animoz.fx.Bonus;

	// the transparent 40 x 40 button of the original (MBut, plane DP_INTER, above the animals): Game.pollMouse finds the
	// square under the mouse and plays its events (in the original Flash played them, then Game.update read the event of
	// the CLICK)
	public var but:Null<SquareButton>;

	public function new(px, py) {
		x = px;
		y = py;
		nei = [];
		dnei = [];
		tag = 0;
	}

	public function isFree() {
		return ent == null;
	}

	public function getCenter() {
		return Game.me.getPos(x + 0.5, y + 0.5);
	}

	public function getBall():animoz.ent.Ball {
		if (ent != null && ent.isBall())
			return cast ent;
		return null;
	}

	// ACTIONS
	public function setAction(act:Void->Void, over:Void->Void, out:Void->Void) {
		but = {act: act, over: over, out: out};
	}

	// (removeEvents: a button taken away gets no MOUSE_OUT)
	public function removeActions() {
		but = null;
	}

	public inline function getId() {
		return x * Game.YMAX + y;
	}

	// TRIG
	public function trig() {
		if (bonus != null)
			bonus.trig();
	}

	public function splash() {
		var b = getBall();
		if (b != null)
			b.burst();
	}
}
