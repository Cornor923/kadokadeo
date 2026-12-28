package cataclismo.ui;

// The picture of a cell (gfx.Item in its Cacheable): the piece of its ring, its pivot at the centre of the board. The
// original kept a bitmap of it to turn it (Cacheable.setCache): here it is always a picture, smooth at any angle.
class Piece extends MovieClip {
	// frames of the pieces (1-5: the colours)
	public static inline var STONE = 6;
	public static inline var EMPTY = 7;

	var ring:Int;
	var glow:Bitmap = null;

	public function new(ring:Int, frame:Int) {
		super(Data.PIECE + ring);
		this.ring = ring;
		gotoAndStop(frame);
		// (one frame for its whole life: no timeline to play)
		dispose();
	}

	// the ring under the mouse: the inner white glow of the original (GlowFilter(0xFFFFFF, 0.5, 4, 4, 10, 1, true)), drawn
	// by the asset pipeline
	public function setHighlight(on:Bool) {
		if (glow == null) {
			if (!on)
				return;
			glow = new Bitmap("p" + ring + "H", currentFrame);
			clip.attach(glow);
		}
		if (glow.visible != on)
			glow.visible = on;
	}
}
