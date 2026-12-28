package iceway;

import iceway.Entity.EntityKind;

// (the arrows of the original, gfx.Arrows / Arrows2: showArrow, showArrows, fadeOutArrows and hideArrows return at once in
// the released game, the arrows are never shown; the signals onSelected / onClick / onOver / onOut are never bound)
class InteractiveEntity extends Entity {
	public function new(kind:EntityKind, gfxSprite:DSprite, cell) {
		super(kind, gfxSprite, cell);
	}

	public function getSelectFilters():Array<BitmapFilter> {
		var color = kind == EK_Dog ? 0x44B9EB : 0xF7BC0A;
		var f = new GlowFilter(color, 0.5, 8, 8, 4, 1, false);
		return [f];
	}

	public function selected() {
		return gfx.filters.length > 0;
	}

	public function select() {
		gfx.filters = getSelectFilters();
	}

	public function unselect() {
		gfx.filters = [];
	}

	public function showArrows(force:Bool = false) {}

	public function fadeOutArrows() {}

	public function hideArrows() {}

	override public function move(dir:MoveDir, dest:GridCell) {
		super.move(dir, dest);
		if (follower != null)
			follower.move(dir, dest);
	}
}
