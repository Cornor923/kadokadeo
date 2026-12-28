package overdrive.ui;

// The arrow at the top of the screen where a bonus comes
class Hint extends Sprite {
	var xx:Float;
	var half:Float;

	public function new(x:Float) {
		super();
		xx = this.x = x;
		var icon = new Bitmap("hint");
		half = icon.width / 2;
		icon.x = -Std.int(half);
		addChild(icon);
	}

	public function update() {
		var left = -Level.instance.container.x;
		x = MathEx.clamp(xx, left + half + 8, left + Game.WID - half - 8);
	}
}
