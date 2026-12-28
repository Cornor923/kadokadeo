package iceway;

// The reflection of a character or of a tree on the ice. The original drew the clip into a BitmapData (its bounds) at every
// update, showed it upside down (scaleY = -1) under a mask of a linear gradient (alpha -> 0 at gradientRatio of its
// height); these pictures are drawn by the asset pipeline for every frame of the characters (alpha 0.35) and of gfx.Block
// (alpha 0.25), with the bounds of the snapshots (Data.meta().reflect), the gradientRatio 150 of every Reflection of the
// game. update() shows the picture of the frame the clip shows.
class Reflection extends Sprite {
	// reference to the original content
	public var mcRef(default, null):DisplayObject;

	// the distance the reflection is vertically from the mc
	public var distance(default, null):Float;

	var reflectionBMP:Bitmap;

	public function new(mc:DisplayObject, ?alpha = 1.0, ?gradientRatio = 100, ?dropOff = 0., ?distance = 0.) {
		super();
		this.mcRef = mc;
		this.distance = distance;
		reflectionBMP = new Bitmap();
		addChild(reflectionBMP);
		redraw(mc);
		this.y = distance;
	}

	// the picture of the frame of the clip, at the place of the flipped snapshot: (bounds.x, bounds.height + distance +
	// bounds.y) its top left corner
	public function redraw(mc:DisplayObject) {
		var r:Dynamic = Data.meta().reflect;
		var d = Std.downcast(mc, DSprite);
		var b:Dynamic;
		if (d != null) {
			var sheet = Game.me.tiles.nameOf(d.lib);
			b = Reflect.field(r, sheet);
			reflectionBMP.setAnim("r_" + sheet + "_" + d.libGroup, d.frame + 1);
		} else {
			var f = (cast mc : iceway.gfx.Block).currentFrame;
			b = r.block[f - 1];
			reflectionBMP.setAnim("r_block_" + f, 1);
		}
		reflectionBMP.x = b.x;
		reflectionBMP.y = b.h + distance + b.y;
	}

	// updates the reflection to visually match the movie clip
	public function update() {
		redraw(mcRef);
	}

	public function dispose() {
		while (numChildren > 0)
			removeChild(getChildAt(0));
		reflectionBMP = null;
	}
}
