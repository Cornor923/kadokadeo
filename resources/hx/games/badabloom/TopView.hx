package badabloom;

// The rays of light, added to the whole picture. gfx.Render, under them in the original (blend mode OVERLAY on everything
// the game shows), is the filter of the game: see Game.new
class TopView extends Sprite {
	public function new() {
		super();
		var rays = new MovieClip(Data.RAYS);
		rays.blendMode = ADD;
		addChild(rays);
	}
}
