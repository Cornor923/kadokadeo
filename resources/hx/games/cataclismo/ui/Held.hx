package cataclismo.ui;

import common_haxe_avm1.display.ASprite;

// The ring held, turned to the mouse at each display instead of each step: drawn at the steps (interpolated) it followed
// the hand about 40 ms late, and jumped when released. The last child of the game, so the pieces are already placed.
// Display only, in a live game: a replay shows the recorded positions.
class Held extends ASprite {
	var level:Level;

	public function new(level:Level) {
		super();
		this.level = level;
	}

	override public function updateGraphics(a:Float) {
		super.updateGraphics(a);
		level.showHeld();
	}
}
