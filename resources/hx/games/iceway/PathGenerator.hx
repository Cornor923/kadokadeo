package iceway;

using iceway.GridCellTools;
using iceway.GridTools;

typedef PathStart = {cell:GridCell, level:Int, requires:Array<GridCell>};
typedef LevelPath = {girl:GridCell, boy:GridCell, home:GridCell, helpers:Array<GridCell>, length:Int, kdo:Array<GridCell>};

// (the commented out versions of the original, computeTargetsComplexity, and its unused moveCell / randomizeStart /
// getRandomCell are not ported)
class PathGenerator {
	public static var grid:Grid<GridCell>;

	// (sparse arrays like AS3's: fromList[id] / targets[id] past the end leave holes, null)
	static function setAt<T>(a:Array<Null<T>>, i:Int, v:T) {
		while (a.length < i)
			a.push(null);
		a[i] = v;
	}

	static function getTarget(complexity:Null<Int>, level:Int) {
		var random = Game.me.random;
		var targets:Array<Null<Array<GridCell>>> = [];
		//
		grid.iter(function(cell) {
			if (cell.flags.has(GeneratorLocked))
				return;
			if (cell.flags.has(Block))
				return;
			if (cell.flags.has(Target)) {
				var cellLevel = cell.pathLevel;
				for (r in cell.pathRequires)
					cellLevel = MLib.max(cellLevel, r.pathLevel);
				var id = MLib.iabs(cellLevel - level);
				if (targets[id] == null)
					setAt(targets, id, [cell]);
				else
					targets[id].push(cell);
			}
		});
		var t = null;
		while (targets.length > 0) {
			var a = targets.shift();
			if (a == null)
				continue;
			t = a[random(a.length)];
			if (t != null) {
				break;
			}
		}
		return t;
	}

	static function getBestStart() {
		var best = null;
		grid.iter(function(cell) {
			if (cell.flags.has(GeneratorLocked))
				return;
			if (best == null)
				best = cell;
			else if (best.pathLevel < cell.pathLevel)
				best = cell;
		});
		return best;
	}

	static function getStarts(level:Int, range:Int = 0) {
		var starts = [];
		grid.iter(function(cell) {
			if (cell.flags.has(GeneratorLocked))
				return;
			if (MLib.inRange(cell.pathLevel, level - range, level + range))
				starts.push(cell);
		});
		return starts;
	}

	public static function computeKdoPath(from:GridCell, kdoLevel:Int) {
		grid.cleanGrid();
		from.pathLevel = 0;
		grid.diffuseLength(from, from, 1);
		return getTarget(null, kdoLevel);
	}

	public static function computePath(targetLevel:Int, error:Int):Null<LevelPath> {
		var home:GridCell = null, from:GridCell = null, to:GridCell = null, helpers = [], kdoPositions = [];
		grid.iter(function(c) if (c.flags.has(Home)) home = c);
		//
		if (home == null)
			return null;
		home.flags.set(GeneratorLocked);
		//
		var path1 = createPath(home, targetLevel, kdoPositions);
		if (path1 == null)
			return null;
		//
		var best = -1;
		for (c1 in path1) {
			var target = c1.cell;
			var path2 = createPath(target, targetLevel, kdoPositions);
			if (path2 == null)
				continue;
			for (c2 in path2) {
				if ((c1.level + c2.level) > best) {
					best = c1.level + c2.level;
					to = target;
					from = c2.cell;
					helpers = c1.requires.copy();
				}
			}
		}

		if (from == null || to == null)
			return null;

		to.flags.set(GeneratorLocked);
		from.flags.set(GeneratorLocked);
		for (kdo in kdoPositions.copy()) {
			if (kdo.flags.has(GeneratorLocked)) {
				kdoPositions.remove(kdo);
			}
		}

		if (best < (targetLevel - error))
			return null;

		return {
			girl: from,
			boy: to,
			home: home,
			helpers: helpers,
			length: best,
			kdo: kdoPositions
		};
	}

	public static function createPath(target:GridCell, targetLevel:Int, kdoPositions:Array<GridCell>):Null<Array<PathStart>> {
		if (target == null)
			return null;
		target.flags.set(GeneratorLocked);
		//
		var fromList:Array<Null<Array<PathStart>>> = [];
		grid.iter(function(current) {
			if (current.flags.has(GeneratorLocked))
				return;
			if (!current.flags.has(Target))
				return;
			//
			grid.cleanGrid();
			current.pathLevel = 0;
			grid.diffuseLength(current, current, 1);
			//
			if (target.pathLevel == -1)
				return;

			kdoPositions.remove(current);
			kdoPositions.push(current);

			var id = MLib.iabs(targetLevel - target.pathLevel);
			if (fromList[id] == null)
				setAt(fromList, id, [{cell: current, level: target.pathLevel, requires: []}]);
			else
				fromList[id].push({cell: current, level: target.pathLevel, requires: []});
		});
		//
		while (fromList.length > 0) {
			var l = fromList.shift();
			if (l == null)
				continue;
			return l;
		}
		return null;
	}

	static inline var MAX_REQUIRES = 2;

	public static function createComplexPath(target:GridCell, targetLevel:Int):Null<Array<PathStart>> {
		if (target == null)
			return null;
		target.flags.set(GeneratorLocked);
		//
		var fromList:Array<Null<Array<PathStart>>> = [];
		grid.iter(function(current) {
			if (current.flags.has(GeneratorLocked))
				return;
			if (!current.flags.has(Target))
				return;
			//
			grid.cleanGrid();
			current.pathLevel = 0;
			grid.diffuseLength(current, current, 1);
			//
			if (target.pathLevel == -1) {
				grid.diffuseLengthComplex(current, current, 0);

				var cell = target, requires = [];
				while (cell.pathRequires.length > 0) {
					for (r in cell.pathRequires) {
						requires.push(r);
					}
					cell = requires[requires.length - 1];
				}

				if (requires.length == 0 || requires.length > MAX_REQUIRES)
					return;

				var id = MLib.iabs(targetLevel - target.pathLevel);
				if (fromList[id] == null)
					setAt(fromList, id, [{cell: current, level: target.pathLevel, requires: requires}]);
				else
					fromList[id].push({cell: current, level: target.pathLevel, requires: requires});
			}
		});
		//
		while (fromList.length > 0) {
			var l = fromList.shift();
			if (l == null)
				continue;
			return l;
		}
		return null;
	}
}
