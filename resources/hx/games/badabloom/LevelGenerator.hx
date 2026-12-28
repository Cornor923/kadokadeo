package badabloom;

import badabloom.Game;

// The trees of a board (pairs of the same colour that can be linked) and its time bonus
class LevelGenerator {
	var gridData:Array<Array<NodeData>>;
	var pathMap:Map<Int, Path>;
	var triggers:Map<String, Trigger>;

	public function new(grid:Array<Array<NodeData>>) {
		gridData = grid;
		reset();
	}

	function reset() {
		triggers = new Map();
		pathMap = new Map();
	}

	inline function getAt(x:Int, y:Int):NodeData {
		return (x < 0 || x >= Game.GRID_WMAX || y < 0 || y >= Game.GRID_HMAX) ? null : gridData[y][x];
	}

	inline function isFree(x:Int, y:Int):Bool {
		return getAt(x, y) != null && !triggers.exists(x + "_" + y);
	}

	// (HTML5 port) the draws are bounded, then the first free square: the loop of the original could never end
	function createTrigger(type:Int, name:String):Trigger {
		var x:Int, y:Int;
		var tries = 0;
		do {
			x = MLib.randRange(1, Game.GRID_WMAX - 1, Game.me.rand.rand);
			y = MLib.randRange(1, Game.GRID_HMAX - 1, Game.me.rand.rand);
		} while (!isFree(x, y) && ++tries < 500);
		if (!isFree(x, y)) {
			var i = 0;
			while (!isFree(i % Game.GRID_WMAX, Std.int(i / Game.GRID_WMAX)))
				i++;
			x = i % Game.GRID_WMAX;
			y = Std.int(i / Game.GRID_WMAX);
		}
		return {x: x, y: y, type: type, name: name};
	}

	inline function key(a:Trigger) {
		return a.x + "_" + a.y;
	}

	function hasValidPath(pf:mt.kiroukou.game.PathFinder<NodeData>, a:Trigger, b:Trigger):Bool {
		var path = pf.resolve(a.x, a.y, b.x, b.y, function(x, y, node) {
			if (node == null)
				return false;
			else if (x == a.x && y == a.y)
				return true;
			else if (x == b.x && y == b.y)
				return true;
			else
				return !triggers.exists(x + "_" + y);
		});
		return path != null && path.length >= 4;
	}

	function createPath(type:Int):Null<{a:Trigger, b:Trigger}> {
		var triggerA = createTrigger(type, "trigger_" + type + "_A");
		triggers.set(key(triggerA), triggerA);

		var triggerB = createTrigger(type, "trigger_" + type + "_B");
		triggers.set(key(triggerB), triggerB);

		var pf = new mt.kiroukou.game.PathFinder(gridData, false);
		var valid = hasValidPath(pf, triggerA, triggerB);
		// check if the other paths are still correct
		if (valid)
			for (p in pathMap)
				if (!hasValidPath(pf, p.triggerA, p.triggerB)) {
					valid = false;
					break;
				}
		pf.dispose();
		if (!valid) {
			triggers.remove(key(triggerA));
			triggers.remove(key(triggerB));
			return null;
		}
		return {a: triggerA, b: triggerB};
	}

	public function generate(complexity:Int, dropBonus:Bool) {
		var id = 0;
		var count = complexity;
		// (HTML5 port) a board that takes no more path is started again, then with one path less: the loop of the original could
		// never end (the game froze when a board arrived)
		var fails = 0, resets = 0;
		while (id < count) {
			var p = createPath(id);
			if (p != null) {
				fails = 0;
				id++;
				//
				var path:Path = {
					trigger: p.a,
					dirs: [],
					lastX: -1,
					lastY: -1,
					currentX: -1,
					currentY: -1,
					lastDir: Dirs.NONE,
					completed: false,
					triggerA: p.a,
					triggerB: p.b
				};
				pathMap.set(p.a.type, path);
				p.a.path = path;
				p.b.path = path;
			} else if (++fails >= 300) {
				fails = 0;
				id = 0;
				reset();
				if (++resets >= 8 && count > 1) {
					count--;
					resets = 0;
				}
			}
		}

		var bonusList:Array<Bonus> = [];
		if (dropBonus) {
			var x:Int, y:Int;
			do {
				x = MLib.randRange(1, Game.GRID_WMAX - 2, Game.me.rand.rand);
				y = MLib.randRange(1, Game.GRID_HMAX - 2, Game.me.rand.rand);
			} while (triggers.exists(x + "_" + y));
			bonusList.push({x: x, y: y});
		}

		return {paths: pathMap, triggers: triggers, bonus: bonusList};
	}
}
