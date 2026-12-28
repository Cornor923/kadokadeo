package cataclismo;

import cataclismo.Level.Matrix;

/**
 * The boards of the rounds. The board is drawn solved, a pattern of lines over the 4 rings, then Level.randomize turns
 * the rings.
 */
class LevelGenerator {
	// compulsory color
	public var cColor:Int;
	public var colorSet:Array<Int>;

	var level:Int;
	// (AKApi.getSeed() % 3 == 0 of the original: one game out of 3)
	var withoutSix:Bool;

	public var linesNum:Int;

	var items:Matrix;

	public function new(_level:Int, withoutSix:Bool) {
		// (GM_PROGRESSION: a warmup on the first rounds)
		level = _level;
		this.withoutSix = withoutSix;

		/*init matrix*/
		items = [];
		for (c in 0...4) {
			items.push([]);
			for (i in 0...12) {
				var x = new Item();
				x.init(Item.TYPE_EMPTY, 0, i, c);
				items[c].push(x);
			}
		}
	}

	/**
	 * generate level
	 */
	public function generate():Matrix {
		/*
			Difficulty mgmt :
			- more colors along levels
			- timer is shortening along levels
			- less empty blocs along levels ( -> more noise )
			- stone if level>10
			- different color mixup in lines if level > 12
			- never same color in lines if level > 15
			- variation : one game out of 3, there is no more 6 lines pattern after level 18.
		 */

		colorSet = getColorSet();
		cColor = colorSet[0];

		var pat = getBoolPattern();

		/* draw lines with DIFFERENT COLORS */
		var range = 0;
		if (level >= 15) {
			range = Seed.random(colorSet.length);
			// (the original kept 0: id % 0, no colour, a round without the lines it asks for, up to one out of 4 or 5)
			if (range < 1)
				range = 1;
		} else if (level >= 12) {
			range = 3;
		} else {
			range = 2;
		}

		apply(function(item:Item) {
			if (pat[item.id])
				item.init(Item.TYPE_NORMAL, colorSet[item.id % range], item.id, item.cycle, true);
		});

		/* fill empties with random */
		var set = getColorSetExcluding(cColor);
		applyOnEmpties(function(item:Item) {
			var itemNum = item.cycle * 12 + item.id;

			var x = 0;
			if (level < 5) {
				x = 2;
			} else if (level < 10) {
				x = 3;
			} else if (level < 15) {
				x = 4;
			} else {
				x = 5;
			}

			// plus x est grand, moins il y aura de vide.
			if (itemNum % x == 0) {
				item.init(Item.TYPE_EMPTY, 0, item.id, item.cycle);
			} else {
				if (set.length == 1 && itemNum % 3 % 2 == 1) {
					// cas spécial : trop peu de couleur , donc on rajoute du vide
					item.init(Item.TYPE_EMPTY, 0, item.id, item.cycle);
				} else {
					item.init(Item.TYPE_NORMAL, set[Seed.random(set.length)], item.id, item.cycle);
				}
			}
		});

		/* STONE after level 10 */
		if (level > 10 && Seed.random(10) % 2 == 0) {
			var i = 0;
			while (i < 12 * 4) {
				var cycle = Seed.random(4);
				var id = Seed.random(12);
				if (!items[cycle][id].protected) {
					var it = items[cycle][id];
					it.init(Item.TYPE_STONE, it.color, it.id, it.cycle);
					break;
				}
				i++;
			}
		}
		return items;
	}

	/**
	 * Color set
	 */
	function getColorSet():Array<Int> {
		var compulsoryColor = Seed.random(Level.COLORS_NUM) + 1;
		var cols = [compulsoryColor];

		var lenght = 2 + Math.floor(((level + 2.5) / 20) * 3);
		if (lenght > Level.COLORS_NUM)
			lenght = Level.COLORS_NUM;

		// some cataclismo candy sometimes
		if (Seed.random(5) == 0 && level > 15)
			lenght = 2;

		/*find different colors*/
		while (cols.length < lenght) {
			var c = Seed.random(Level.COLORS_NUM) + 1;
			if (!cols.has(c))
				cols.push(c);
		}
		return cols;
	}

	function getColorSetExcluding(c:Int):Array<Int> {
		return [for (color in colorSet) if (color != c) color];
	}

	/**
	 * the pattern of the round: its lines, the same cells on the 4 rings
	 */
	function getBoolPattern():Array<Bool> {
		// a line every `step` cells
		var step = 0;
		switch (Seed.random(4) + 1) {
			case 1:
				if (level >= 18 && withoutSix) {
					/*pour créer variation de score, on supprime le pattern 6 lignes par un 3*/
					step = 4;
				} else {
					step = 2;
				}
			case 2:
				step = 3;
			case 3:
				step = 4;
			default:
				step = 6;
		}
		linesNum = Std.int(12 / step);
		return [for (x in 0...12) x % step == 0];
	}

	function applyOnEmpties(cb:Item->Void) {
		apply(function(item) {
			if (item.type == Item.TYPE_EMPTY)
				cb(item);
		});
	}

	function apply(cb:Item->Void) {
		for (c in 0...4)
			for (i in 0...12)
				cb(items[c][i]);
	}
}
