package iceway.seq;

// The level shown by a circle growing from the girl (a mask of the container of the game: a Shape, the Sprite of the original
// with no child, the same picture)
class CircleTransition extends mt.fx.Fx {
	public var root:DisplayObject;

	var timer:Int;

	public var mask:Shape;

	var duration:Int;
	var step:Float;
	var wait:Null<Int>;

	public static inline var DEFAULT_WAIT = 12;

	public static var current:CircleTransition = null;

	public function new(mc:DisplayObject, duration:Int, cx:Int, cy:Int) {
		super();
		this.root = mc;
		this.duration = timer = duration;
		init(cx, cy);
	}

	function init(cx, cy) {
		mask = new Shape();
		mask.graphics.beginFill(0xFFFFFF, 1);
		mask.graphics.drawCircle(0, 0, Lib.STAGE_WIDTH);
		mask.x = cx;
		mask.y = cy;
		mask.scaleX = mask.scaleY = 0;
		mask.graphics.endFill();
		root.parent.addChild(mask);
		root.mask = mask;
		curveInOut();
		reverse();
		wait = null;
		current = this;
	}

	override function update() {
		if (wait != null && --wait > 0)
			return;
		//
		var t = curve(timer / duration);
		mask.scaleX = mask.scaleY = t;
		if (timer == 0) {
			kill();
		}
		// mask.width: the circle, 2 x 600 px at the scale t (rounded: the cosine of the curve may differ in its last bits
		// between browsers, this decides when the circle waits)
		else if (Game.q(2 * Lib.STAGE_WIDTH * t) >= 2 * Lib.TILE_SIZE && wait == null) {
			wait = DEFAULT_WAIT;
		}
		timer--;
	}

	// (the point of the parent of the container in the circle: what of the container can be clicked, Game.pollInputs)
	public function shows(px:Float, py:Float):Bool {
		var r = Lib.STAGE_WIDTH * mask.scaleX;
		var dx = px - mask.x, dy = py - mask.y;
		return dx * dx + dy * dy <= r * r;
	}

	override function kill() {
		super.kill();
		if (root.parent != null)
			root.parent.removeChild(mask);
		root.mask = null;
		if (current == this)
			current = null;
	}
}
