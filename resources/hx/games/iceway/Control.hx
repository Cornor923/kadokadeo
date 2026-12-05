package iceway;

using iceway.GridTools;

class Control {
	var lastCell:Null<GridCell>;
	var g:Game;
	var _locked:Bool;
	var playerLastCells:Array<GridCell>;

	static inline var ACTIVATION_DELAY = 1;

	var activationTime:Int;

	public var selectedEntity(default, null):Null<InteractiveEntity>;
	public var useKeyboard:Bool;

	public function new(game:Game) {
		g = game;
		_locked = false;
		playerLastCells = [];
	}

	public function lock() {
		_locked = true;
	}

	public function unlock() {
		_locked = false;
	}

	public function isLocked() {
		return _locked;
	}

	public function init() {
		activationTime = ACTIVATION_DELAY;
		useKeyboard = false;
		lock();
	}

	// (the focus of the keyboard of Flash, tabEnabled / focusRect / tabIndex: nothing to do)
	public function reset() {
		for (e in g.intEntities) {
			e.hideArrows();
			e.unselect();
		}
		activationTime = ACTIVATION_DELAY;
		giveEntityFocus(g.player);
		iceway.gfx.Selection.cleanAll();
		lock();
	}

	public function showPath(cell:GridCell, move:MoveDir, ent:InteractiveEntity) {
		var dir = Lib.getDir(move);
		var tcell = Game.me.grid.getAt(cell.x + dir[0], cell.y + dir[1]);
		if (tcell == null)
			return;
		var l = GridCellTools.getEntityMoveLength(Game.me.grid, cell, move);
		for (i in 1...l + 1) {
			var cell = iceway.gfx.Selection.get().setCell(Game.me.grid.getAt(cell.x + i * dir[0], cell.y + i * dir[1])).setFilters(selectedEntity.gfx.filters);
			// (the click of a square: the AKApi events of the original, in a replay too: the clicks are made again from the
			// recorded mouse, Game.pollInputs)
			cell.bindOnClick(function() {
				g.emitEvent(Game.AK_EVENT_MOVE_DIR);
				g.emitEvent(Game.me.allEntities.indexOf(ent));
				g.emitEvent(Lib.MOVES_DIRS.indexOf(move));
			});
		}
	}

	// (the original did nothing in a replay: the mouse is recorded, the squares under it are shown in a replay too)
	public function update() {
		if (isLocked())
			return;
		var before = selectedEntity;
		//
		var mouseX = g.mouseX();
		var mouseY = g.mouseY();
		var overCell = g.grid.getAt(Std.int(mouseX / Lib.TILE_SIZE), Std.int(mouseY / Lib.TILE_SIZE));

		useKeyboard = overCell == lastCell;
		if (!useKeyboard && overCell != lastCell) {
			iceway.gfx.Selection.cleanAll();
			if (overCell != null) {
				var entities:Array<{e:InteractiveEntity, m:MoveDir}> = [];
				for (e in g.intEntities) {
					var move = isEntityTarget(e, overCell);
					if (move != null)
						entities.push({e: e, m: move});
				}

				if (entities.length > 0) {
					var best = entities[0];
					var bestDist = best.e.cell.cellDistXY(mouseX, mouseY);
					for (i in 1...entities.length) {
						var d = entities[i].e.cell.cellDistXY(mouseX, mouseY);
						if (d < bestDist) {
							best = entities[i];
						}
					}

					if (best.e != selectedEntity) {
						if (selectedEntity != null) {
							selectedEntity.unselect();
						}
						selectedEntity = best.e;
						selectedEntity.select();
					}

					if (activationTime <= 0) {
						// (Arkadeo HTML5 port) only the path to the square under the mouse, none over the character: the
						// original showed the 4 paths at once over the character
						if (bestDist > Lib.TILE_MID_SIZE)
							showPath(selectedEntity.cell, best.m, selectedEntity);
					}
				}
			}
		}
		//
		if (before == selectedEntity)
			activationTime--;
		//
		lastCell = overCell;
	}

	public function isEntityTarget(entity:Entity, cell:GridCell):Null<MoveDir> {
		for (move in Lib.MOVES_DIRS)
			if (GridCellTools.isCellMoveTarget(Game.me.grid, entity.cell, move, cell))
				return move;
		return null;
	}

	public function giveEntityFocus(entity:InteractiveEntity) {
		selectedEntity = entity;
		for (e in g.intEntities) {
			if (e == entity) {
				e.select();
				e.showArrows(true);
			} else {
				e.hideArrows();
				e.unselect();
			}
		}
	}
}
