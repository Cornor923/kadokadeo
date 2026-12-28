package cataclismo.ui;

// gfx.Lava: the lava that spreads around the board in the last third of a round. Its body (a timeline of 22 frames, 3
// pictures) is seen through `masque` (10 frames, set by the code); every state is drawn by the asset pipeline.
class Lava extends MovieClip {
	var masque:Int = 1;
	var body:Int = 0;

	public function new() {
		super(Data.LAVA);
		// (its frame is set here)
		dispose();
		show_();
	}

	// lava.masque.gotoAndStop(n)
	public function setMasque(n:Int) {
		masque = n < 1 ? 1 : (n > 10 ? 10 : n);
		show_();
	}

	// one frame of the body
	public function tick() {
		body = (body + 1) % 22;
		if (masque > 1)
			show_();
	}

	function show_() {
		gotoAndStop((masque - 1) * 3 + (body < 6 ? 1 : (body < 16 ? 2 : 3)));
	}
}
