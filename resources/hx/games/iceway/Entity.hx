package iceway;

using iceway.GridTools;

enum EntityKind {
	EK_Boy;
	EK_Girl;
	EK_Dog;
}

class Entity {
	static var ID = 0;

	var id:Int;

	var _talkCB:List<Void->Void>;
	var movesStack:Array<{dir:MoveDir, dest:GridCell}>;

	public var gfx(default, null):DSprite;
	public var cell:Null<GridCell>;
	public var dest:Null<GridCell>;
	public var origin:GridCell;
	public var isMoving:Bool = false;
	public var moveDir:Null<MoveDir>;
	public var reflection:Null<Reflection>;
	public var kind(default, null):EntityKind;

	public var follower:Null<Entity>;

	public var speed:Int = 7;

	public static function resetStatics() {
		ID = 0;
	}

	public function new(kind:EntityKind, gfx:DSprite, cell) {
		this.id = ID++;
		this.gfx = gfx;
		this.origin = cell;
		this.cell = origin;
		this.kind = kind;
		// (the hit area of the original, a transparent 32 x 32 square around the registration point added to gfx: the
		// bounds of the snapshot of Reflection, measured by the asset pipeline, and the place of the bubbles, hitBounds)
		movesStack = [];
		_talkCB = new List();
	}

	// hitArea.getBounds(Game.me.dm.getMC()): the square of the hit area in the root of the level (its sprite is never
	// rotated or scaled but by its flip)
	public function hitBounds():Rectangle {
		return new Rectangle(gfx.x - Lib.TILE_MID_SIZE, gfx.y - Lib.TILE_MID_SIZE, Lib.TILE_SIZE, Lib.TILE_SIZE);
	}

	public function dispose() {
		if (gfx != null && gfx.parent != null)
			gfx.parent.removeChild(gfx);
	}

	public function talk(text:String, ?duration:Int = 4, ?shakeDuration:Float = 0., ?shakeStrength:Int = 10) {
		// (the texts waiting for the bubble of the entity: never shown, the original never called _afterTalk)
		if (PopupManager.get().isTalking(this)) {
			_talkCB.push(talk.bind(text, duration, shakeDuration, shakeStrength));
			return;
		}

		var p = PopupManager.get().getPopup();
		p.setText(text);
		p.attach(this);
		p.sync();
		p.showBubble();
	}

	public function update() {
		if (isMoving) {
			_move();
		}
	}

	public function reset() {
		movesStack = [];
		isMoving = false;
		if (kind == EK_Girl)
			gfx.libGroup = "down";
		else if (kind == EK_Boy)
			gfx.libGroup = "cry";
	}

	public function sync() {
		var coord = Lib.getCoord(cell);
		gfx.x = coord.x;
		gfx.y = coord.y;
	}

	public function move(dir, dest) {
		if (isMoving) {
			movesStack.push({dir: dir, dest: dest});
			return;
		}
		this.moveDir = dir;
		this.dest = dest;
		switch (moveDir) {
			case MLeft:
				gfx.scaleX = 1;
				gfx.libGroup = "left";
			case MRight:
				gfx.scaleX = -1;
				gfx.libGroup = "left";
			case MUp:
				gfx.libGroup = "up";
			case MDown:
				gfx.libGroup = "down";
		}
		gfx.playAnim("walk");
		isMoving = true;
	}

	function _move() {
		var oldcell = cell;
		var coord = Lib.getCoord(dest);
		var dx = Std.int(coord.x - gfx.x);
		var dy = Std.int(coord.y - gfx.y);
		var dist = MLib.max(MLib.iabs(dx), MLib.iabs(dy));
		if (dx != 0) {
			gfx.x += if (dx > 0) MLib.min(dx, speed) else MLib.max(dx, -speed);
		}
		if (dy != 0) {
			gfx.y += if (dy > 0) MLib.min(dy, speed) else MLib.max(dy, -speed);
		}
		var cx = Std.int(gfx.x / Lib.TILE_SIZE);
		var cy = Std.int(gfx.y / Lib.TILE_SIZE);
		cell = Game.me.grid.getAt(cx, cy);
		// TODO !
		if (cell != oldcell) {
			if (kind == EK_Girl) {
				// (a cell with an in-game prize of Arkadeo, Kdo: none in KadoKadeo, Game.popKdo)
				for (e in Game.me.allEntities) {
					if (e == this)
						continue;
					// (Arkadeo HTML5 port) reaching the brother takes him (onMoveEnd: boyFound), it is not a collision:
					// the girl keeps the direction of her slide instead of the "oups" face
					if (e.kind == EK_Boy)
						continue;
					if (e.cell == cell && follower == null) {
						gfx.libGroup = "oups";
						gfx.playAnim("missed", 1);

						this.talk(Lang.Oups, 2, 2);
						break;
					}
				}
			}
		}
		// (the snow under the feet: an effect, the random of the effects)
		if (Seed.randomVfx(4) == 0) {
			var b = hitBounds();
			var cx = b.right - Lib.TILE_MID_SIZE;
			var cy = b.bottom;
			Fx.makeSnowDust(cx, cy, b.bottom - Lib.TILE_MID_SIZE);
		}
		if (dist == 0) {
			_moveEnded();
		}
	}

	function _moveEnded() {
		isMoving = false;
		//

		if (PopupManager.get().isTalking(this)) {
			PopupManager.get().getEntityPopup(this).hide();
		}

		if (movesStack.length == 0) {
			moveDir = null;
			gfx.stopAnim(0);
			Game.me.onMoveEnd(this);
		} else {
			var m = movesStack.shift();
			move(m.dir, m.dest);
		}
	}

	public function toString() {
		return "Entity : " + id + " : " + this.kind;
	}
}
