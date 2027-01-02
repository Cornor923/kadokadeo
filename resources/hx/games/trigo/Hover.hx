package trigo;

import common_haxe_avm1.display.ASprite;

// The light of the block under the mouse (Block.over), put on at each display: the game does it at its steps, and the
// block left was still the one lit for about 30 ms. The block under the mouse is shown lit at least as it stays lit
// (LIGHT); everything else (the flash of its start, its end) is the one of the game. The last child of the game, so the
// blocks are already drawn. Display only, in a live game: what it changes is put back before each step (restore), a replay
// shows the recorded positions.
class Hover extends ASprite {
	// the alpha of the light of a block the mouse stays on (Block.over)
	static inline var LIGHT = 0.5;

	var game:Game;
	var shown:Array<{mc:arkadeo.MovieClip, hili:arkadeo.Clip, hiliVisible:Bool}>;

	public function new(game:Game) {
		super();
		this.game = game;
		shown = [];
	}

	override public function updateGraphics(a:Float) {
		super.updateGraphics(a);
		restore();
		for (b in game.blocksUnderPointer()) {
			var hili = b._hili;
			shown.push({mc: b.mc, hili: hili, hiliVisible: hili.visible});
			if (!hili.visible || !b.mc.visible || hili.alpha < LIGHT)
				hili.alpha = LIGHT;
			hili.visible = true;
			b.mc.node.visible = true;
		}
	}

	public function restore() {
		for (s in shown) {
			s.hili.visible = s.hiliVisible;
			s.mc.node.visible = s.mc.visible;
		}
		shown = [];
	}
}
