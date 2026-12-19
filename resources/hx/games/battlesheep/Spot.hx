package battlesheep;

import mt.bumdum9.Lib;
import mt.deepnight.SpriteLib;
import battlesheep.Game.Race;
import battlesheep.Game.Coord;

enum Building {
	Bunker;
	Watch;
	Fast;
	Rage;
	Plague;
	MoreSex;
	Slow;
	Bonus;

	Box;
	TinyBox;
}

typedef SpotAnimal = {
	var a:DSprite;
	var sh:DSprite;
	var c:Coord;
	var jump:mt.fx.Fx;
}

// An enclosure. Its animals (SpotAnimal) are pictures only: the population is curPop. The effects draw from the effects
// random (the Std.random of the original), the gameplay from Game.random.
class Spot {
	public static var BUILDING_INFOS = [
		{id: "Bunker", dx: [0, -16, -12, -6], dy: [0, -4, -12, -12], da: [42, 20], minSize: 1, anim: false}, // Bunker
		{id: "Watch", dx: [0, -13, -10, -4], dy: [0, -22, -26, -26], da: [42, 20], minSize: 1, anim: false}, // Watch
		{id: "Fast", dx: [-15, -15, -12, -4], dy: [16, 16, 8, 6], da: [42, 23], minSize: 1, anim: false}, // Fast
		{id: "Rage", dx: [-11, -4, 0, 6], dy: [-12, -10, -12, -12], da: [31, 12], minSize: 0, anim: true}, // Rage
		{id: "Plague", dx: [-14, -7, -4, 4], dy: [-12, -12, -16, -16], da: [31, 12], minSize: 0, anim: true}, // Plague
		{id: "MoreSex", dx: [0, -14, -12, -5], dy: [0, -4, -4, -4], da: [44, 20], minSize: 1, anim: true}, // moreSex
		{id: "Slow", dx: [0, -15, -13, -6], dy: [0, 4, 4, 4], da: [44, 23], minSize: 1, anim: true}, // Slow

		{id: "Bonus", dx: [-11, -4, 0, 6], dy: [0, 6, 0, 0], da: [31, 12], minSize: 0, anim: false}, // Bonus

		{id: "Box", dx: [0, -17, -13, -6], dy: [0, 9, 1, 1], da: [46, 23], minSize: 1, anim: false},
		{id: "TinyBox", dx: [-12, -4, -1, 6], dy: [9, 9, 2, 1], da: [35, 20], minSize: 0, anim: false},
	];

	static var LEAGUE_BUILDING_PROBS = [10, 10, 10, 10, 10, 10, 10, 1];

	static var SIZES = [
		{
			s: 32, dx: 0, dy: 10, fy: 19, sx: 2, sy: 16,
			selx: -2, sely: 1, selfx: -2, selfy: 26,
			tselx: 1, tsely: -1, tselfx: 1, tselfy: 28
		},
		{
			s: 48, dx: -2, dy: 8, fy: 27, sx: 2, sy: 16,
			selx: -2, sely: 1, selfx: -2, selfy: 33,
			tselx: 1, tsely: -1, tselfx: 1, tselfy: 35
		},
		{
			s: 56, dx: -4, dy: 8, fy: 27, sx: -2, sy: 8,
			selx: -2, sely: -3, selfx: -2, selfy: 33,
			tselx: 1, tsely: -5, tselfx: 1, tselfy: 35
		},
		{
			s: 72, dx: -4, dy: 8, fy: 35, sx: -2, sy: 8,
			selx: -2, sely: -3, selfx: -2, selfy: 41,
			tselx: 1, tsely: -5, tselfx: 1, tselfy: 43
		}
	];

	public static var BUILDING_RADIUS = 160; // pixel

	public static var PLAGUE_COOLDOWN = 20; // frames

	public static var BUNKER_PC = 40;
	public static var RAGE_PC = 20;

	public static var DP_HITBOX = 0;
	public static var DP_SELECTION_BG = 1;
	public static var DP_FIELD = 2;
	public static var DP_ANIMALS = 3;
	public static var DP_FRONT = 6;
	public static var DP_SELECTION = 8;
	public static var DP_FX = 9;

	// the hit box of the animals (deltaHit of the original) and the click box (the HTML5 port: the whole fence)
	static inline var HIT_DX = 2;
	static inline var HIT_DY = 4;
	static inline var CLICK_DX = 4;
	static inline var CLICK_DY = 12;

	public var id:Int;
	public var ldm:DepthManager;
	public var sp:Sprite;

	var spBg:Sprite;
	// sub sprites
	var sGround:Sprite;
	var sShadow:Sprite;

	public var sField:Sprite;

	var sFence:Sprite;

	// (an invisible shape in the original: kept, it counts in the bounds of sp like in Flash, see initBuilding)
	public var hitBox:Sprite;

	var sSelect:{bg:Sprite, fg:Sprite, line:Array<Bitmap>};

	public var building:Building;
	public var hiddenBuilding:Building;
	public var sBld:DSprite;

	public var owner:Race;
	public var ennemy:Bool;

	public var bonusLeague:Int;

	public var curSwarmed:Bool;
	public var clash:battlesheep.fx.Clash;

	public var curPop:Int;

	var popField:Pop;
	var popFx:{shake:mt.fx.Fx, grow:mt.fx.Fx};
	var spBonus:Sprite;

	var waitPop:Int;

	public var size:Int;
	public var x:Int;
	public var y:Int;

	public var animals:Array<SpotAnimal>;
	public var leftPlaces:Array<Int>;

	public var waitPlague:Int;

	var plaguables:Array<{s:Swarm, a:Int}>;

	public function new(i:Int, sz:Int) {
		id = i + 1;
		size = sz;
		x = 0;
		y = 0;
		ennemy = false;
		animals = new Array();
		leftPlaces = new Array();
		owner = None;
		curSwarmed = false;
		bonusLeague = 0;
		popFx = {shake: null, grow: null};

		waitPop = 0;

		initGround();

		sp = new Sprite();
		ldm = new DepthManager(sp);

		sField = Game.me.tiles.getSprite("field_" + size);
		ldm.add(sField, DP_FIELD);

		hitBox = new Sprite();
		hitBox.alpha = 0.0;
		var r = hitRect();
		hitBox.graphics.beginFill(0xFFFFFF);
		hitBox.graphics.drawRect(r.x, r.y, r.width, r.height);
		hitBox.graphics.endFill();

		ldm.add(hitBox, DP_HITBOX);

		sFence = Game.me.tiles.getSprite("fence_" + size);
		sFence.y = SIZES[size].fy;
		ldm.add(sFence, DP_FRONT);

		Game.me.dm.add(sp, Game.DP_WARFIELD);

		popField = new Pop(4);

		Game.me.dm.add(popField, Game.DP_POP);

		setPop(0);

		Game.me.ia.initSpot(this);
	}

	// the polygon of hitBox in the space of the enclosure (the field at (0, 0)): sz + 4 x sz + 8, 2 px lower for the small
	// ones
	public function hitRect():Rectangle {
		var sz = getSize();
		var hx = -sz / 2 - HIT_DX;
		var hy = -sz / 2 - ((size < 2) ? -1 * HIT_DY / 2 : HIT_DY / 2);
		return new Rectangle(hx, hy, sz + 2 * HIT_DX, sz + 2 * HIT_DY);
	}

	// hitTestObject(hitBox) of a running animal at (ax, ay) (a 16 x 16 picture centred there): the bounds overlap (Flash's
	// intersection of two rectangles: an edge in common does not count)
	public function hitAnimal(ax:Float, ay:Float):Bool {
		var r = hitRect();
		var x0 = x + r.x, y0 = y + r.y;
		return ax - 8 < x0 + r.width && x0 < ax + 8 && ay - 8 < y0 + r.height && y0 < ay + 8;
	}

	// the click box (a point of the stage)
	public function clickHit(px:Float, py:Float):Bool {
		var sz = getSize();
		var x0 = x - sz / 2 - CLICK_DX, y0 = y - sz / 2 - CLICK_DY;
		return px >= x0 && px < x0 + sz + 2 * CLICK_DX && py >= y0 && py < y0 + sz + 2 * CLICK_DY;
	}

	public function initBonus() {
		spBonus = Game.me.tiles.getSprite("bonusHead");
		Game.me.dm.add(spBonus, Game.DP_POP);
		bonusLeague = curPop;
		placeBonus();
	}

	public function updateBonusLeague(enn:Bool, ?forceRemove = false) {
		if (bonusLeague <= 0)
			return;

		var removeIt = forceRemove;
		if (!removeIt) {
			if (enn) {
				if (isNeutral() && curPop > 0)
					bonusLeague = curPop;
				else
					removeIt = true;
			} else
				removeIt = true;
		}

		if (!removeIt)
			return;

		bonusLeague = 0;

		if (spBonus == null)
			return;
		var b = new mt.fx.Vanish(spBonus);
		b.setFadeScale(1, 1);
		spBonus = null;
	}

	public function isNeutral() {
		return Type.enumEq(owner, None);
	}

	public function update() {
		if (isNeutral())
			return;

		if (!curSwarmed && !hasBuilding(Plague)) {
			waitPop--;
			if (waitPop <= 0 && curPop < 999) {
				waitPop = getPopCooldown();
				addPop(1);
			}
		}

		if (clash != null)
			clash.update();

		if (plaguables != null) {
			if (plaguables.length > 0) {
				plaguables[Game.me.random(plaguables.length)].s.killFromPlague(this);
				waitPlague = Spot.PLAGUE_COOLDOWN;
			}

			waitPlague--;
			plaguables = new Array();
		}
	}

	public function addToPlague(s:Swarm, ?n = 1) {
		for (p in plaguables) {
			if (p.s != s)
				continue;
			p.a += n;
			return;
		}
		plaguables.push({s: s, a: n});
	}

	public function shakeAnimals() {
		for (a in animals) {
			if (a.a == null)
				continue;

			switch (Seed.randomVfx(3)) {
				case 0: // nothing to do
				case 1: jump(a);
				case 2: new mt.fx.Shake(a.a, 1, 1);
			}
		}
	}

	public function initBuilding(?fb:Building, ?hide = false) {
		if (sBld != null)
			sBld.parent.removeChild(sBld);

		var choice = (fb != null) ? Type.enumIndex(fb) : Game.randomProbs(LEAGUE_BUILDING_PROBS);
		while (size < BUILDING_INFOS[choice].minSize)
			choice = Game.randomProbs(LEAGUE_BUILDING_PROBS);
		#if debug
		if (fb == null && Game.testBuilding != null && size >= BUILDING_INFOS[Game.testBuilding].minSize)
			choice = Game.testBuilding;
		#end

		if (hide) {
			hiddenBuilding = Type.createEnumIndex(Building, choice);
			choice = 9;
		}

		var bInfos = BUILDING_INFOS[choice];

		building = Type.createEnumIndex(Building, choice);
		var bName = "bld_" + bInfos.id;

		if (bInfos.anim) {
			sBld = Game.me.tiles.getSpriteAnimated(bName, bName + "_anim");
			sBld.offsetAnimFrame();
		} else {
			sBld = Game.me.tiles.getSprite(bName);
		}

		sBld.x = bInfos.dx[size] + sBld.width / 2;
		sBld.y = -sp.height / 2 + bInfos.dy[size] + sBld.height / 2;
		ldm.add(sBld, DP_ANIMALS);

		if (choice == Type.enumIndex(Plague)) { // PLAGUE
			plaguables = new Array();
			waitPlague = Spot.PLAGUE_COOLDOWN;
			Game.me.updatePlagueFx(this);
		}

		if (choice == Type.enumIndex(Slow)) // SLOW
			Game.me.updateSlowFx(this);
	}

	public function revealBuilding(?forceBld:Building) {
		if (sBld == null)
			return;

		var sBox = sBld;
		sBld = null;

		initBuilding((forceBld != null) ? forceBld : hiddenBuilding);
		Game.me.updateWatch();
		hiddenBuilding = null;

		sBld.alpha = 0.0;

		var shk = new mt.fx.Shake(sBox, 2, 2);
		var s = this;
		var box = sBox;
		shk.onFinish = function() {
			var center = {x: box.x + box.width / 2, y: box.y + box.height / 2};

			for (p in mt.bumdum9.Tools.slice(box, 4 + Seed.randomVfx(2))) {
				Game.me.dm.add(p.root, Game.DP_FX);
				p.timer = 20 + Seed.randomVfx(10);
				p.frict = 0.90;
				p.fadeType = 1;

				var a = Math.atan2(p.y, p.x);
				var dist = Math.sqrt(p.x * p.x + p.y * p.y);
				p.vx = Math.cos(a) * dist * 0.15;
				p.vy = Math.sin(a) * dist * 0.15;

				p.vr = Seed.randomVfx(5) * (Seed.randomVfx(2) * 2 - 1);

				// POS
				p.x += x;
				p.y += y;
				p.updatePos();
			}

			var e = new mt.fx.ShockWave(20, 100, 0.075);
			e.curveIn(0.5);
			e.setPos(center.x, center.y);
			ldm.add(e.root, DP_SELECTION);

			e.root.blendMode = ADD;
			box.parent.removeChild(box);

			var speed = 0.05;
			s.sBld.alpha = 1.0;
			Col.setPercentColor(s.sBld, 1, 0xFFFFFF);

			var spw = new mt.fx.Spawn(s.sBld, speed, true, false);
			spw.curveIn(3);

			new mt.fx.FadeBack(s.sBld, speed / 2);

			s.recalAnimals();
		};
	}

	public function addPop(n:Int, ?race:Race, ?from:Coord) {
		if (race == null) {
			curPop = Std.int(Math.max(0, curPop + n));
			if (n > 0)
				insertAnimals(n);
			else {
				if (curPop < animals.length)
					killAnimals(Std.int(Math.min(Math.abs(n), animals.length - curPop)));
			}
		} else {
			if (isNeutral()) {
				var tn = Std.int(Math.min(curPop, n));

				addLeaguePoints(tn, race);

				curPop = Std.int(Math.max(0, curPop - tn));

				if (curPop <= 0) {
					checkLeagueBonusPoints(race);
					setOwner(race);
					if (n - tn > 0) {
						curPop += n - tn;
						insertAnimals(curPop);
					}
				}
			} else {
				if (Type.enumEq(race, owner)) {
					curPop = Std.int(Math.max(0, curPop + n));
					if (n > 0)
						insertAnimals(n);
					else {
						if (curPop < animals.length)
							killAnimals(Std.int(Math.min(Math.abs(n), animals.length - curPop)));
					}
				} else { // fight
					setSwarmed(true, from);
					var tn = Std.int(Math.min(curPop, n));
					curPop = Std.int(Math.max(0, curPop - tn));

					if (curPop < animals.length)
						killAnimals(Std.int(Math.min(Math.abs(n), animals.length - curPop)));

					if (curPop <= 0) {
						setOwner(race);
						if (n - tn > 0) {
							curPop += n - tn;
							insertAnimals(curPop);
						}
					}
				}
			}

			if (popFx.shake == null) {
				popFx.shake = new mt.fx.Shake(popField, 1, 2);
				popField.scaleX = 1.5;
				popField.scaleY = popField.scaleX;
				popFx.shake.onFinish = function() {
					popFx.shake = null;
				};

				if (popFx.grow != null) {
					popFx.grow.kill();
					popFx.grow = null;
				}
			}
		}

		showPop();
	}

	function addLeaguePoints(p:Int, race:Race) {
		if (!Game.me.isPlaying())
			return;

		if (!isNeutral() || Game.me.isEnnemy(race))
			return;

		Game.me.addLeagueScore(p * Game.LEAGUE_POP_POINT);
	}

	function checkLeagueBonusPoints(race:Race) {
		if (bonusLeague <= 0)
			return;

		if (!Game.me.isPlaying())
			return;

		if (!isNeutral() || Game.me.isEnnemy(race)) {
			updateBonusLeague(Game.me.isEnnemy(race), true);
			return;
		}

		var value = bonusLeague * Game.LEAGUE_BONUS_POINT;
		Game.me.addLeagueScore(value);

		var bonus = spBonus;
		var up = new mt.fx.Tween(bonus, bonus.x, bonus.y - 20);
		up.curveInOut();

		up.onFinish = function() {
			var b = new mt.fx.Blink(bonus, 27, 3, 3);
			b.onFinish = function() {
				if (bonus.parent != null)
					bonus.parent.removeChild(bonus);
			};
		};

		var bonusInfo = new Pop(4);
		bonus.addChild(bonusInfo);
		bonusInfo.x = 25;
		bonusInfo._text.text = "+" + Std.string(value);
		new mt.fx.Flash(bonus);

		spBonus = null;
	}

	public function setSwarmed(b = true, ?from:Coord) {
		curSwarmed = b;
		if (!curSwarmed) {
			if (clash != null)
				clash.kill();
		} else {
			if (clash == null)
				clash = new battlesheep.fx.Clash(this);
			clash.touch(from);
		}
	}

	public function hasBuilding(b:Building) {
		return building != null && Type.enumEq(b, building);
	}

	public function hasActiveBuilding(b:Building, with:Race) {
		if (!hasBuilding(b))
			return false;
		return !isNeutral() && !Type.enumEq(with, owner);
	}

	// (the scale of popField: 1.5 when hit, back to exactly 1 at the end of the Grow; gameplay: curSwarmed)
	public function unGrowPop() {
		if (popField.scaleX == 1.0 || popFx.grow != null)
			return;

		curSwarmed = false;

		popFx.grow = new mt.fx.Grow(popField);
		popFx.grow.onFinish = function() {
			popFx.grow = null;
		};
	}

	public function showPop(?forceVisility:Bool) {
		popField._text.text = Std.string(curPop);

		if (forceVisility == null)
			return;
		popField.alpha = (forceVisility) ? 1.0 : 0.0;
	}

	public function setPop(p:Int) {
		curPop = p;
		showPop();

		if (Type.enumEq(owner, None))
			return;
		killAnimals();
		insertAnimals(curPop, false);
	}

	public function setPos(px:Int, py:Int) {
		x = px;
		y = py;
		spBg.x = px;
		spBg.y = py;
		sp.x = px;
		sp.y = py;

		initPopField();
	}

	public function initPopField() {
		showPop();
		popField.x = x;
		popField.y = y - SIZES[size].s / 2;

		if (spBonus != null)
			placeBonus();
	}

	function placeBonus() {
		spBonus.x = popField.x + ((curPop > 9) ? 18 : 15);
		spBonus.y = popField.y;
	}

	public function initGround() {
		// clear
		if (sShadow != null && sShadow.parent != null)
			sShadow.parent.removeChild(sShadow);
		if (sGround != null && sGround.parent != null)
			sGround.parent.removeChild(sGround);
		if (spBg != null && spBg.parent != null)
			spBg.parent.removeChild(spBg);

		spBg = new Sprite();
		sGround = Game.me.tiles.getSprite("ground_" + size + "_" + Game.getSpriteName(owner, true));
		sGround.x += SIZES[size].dx;
		sGround.y += SIZES[size].dy;
		spBg.addChild(sGround);

		sShadow = Game.me.tiles.getSprite("shadow_" + size);
		sShadow.x += SIZES[size].sx;
		sShadow.y += SIZES[size].sy;
		spBg.addChild(sShadow);

		if (sp != null) {
			spBg.x = x;
			spBg.y = y;
		}

		Game.me.dm.add(spBg, Game.DP_SPOT_BG);
	}

	public function setOwner(o:Race) {
		Game.me.ia.onNewOwner(this, o);
		owner = o;
		ennemy = Game.me.isEnnemy(owner);

		if (hiddenBuilding != null)
			revealBuilding();

		initGround();

		var lastScale = popField.scaleX;
		popField.parent.removeChild(popField);
		popField = new Pop(ennemy ? 1 : 2);
		popField.scaleX = lastScale;
		popField.scaleY = lastScale;
		Game.me.dm.add(popField, Game.DP_POP);
		initPopField();

		popField.alpha = (ennemy) ? 0.0 : 1.0;

		killAnimals();

		waitPop = getPopCooldown();

		Game.me.updateWatch();
	}

	function killAnimals(?n:Int, ?noAnim = false) {
		var tokill = (n == null) ? 9999 : Math.abs(n);

		var avIdx = [];
		for (i in 0...animals.length) {
			if (animals[i].a != null)
				avIdx.push(i);
		}

		while (avIdx.length > 0 && tokill > 0) {
			var idx = avIdx[Seed.randomVfx(avIdx.length)];
			avIdx.remove(idx);
			var a = animals[idx];

			var fKill = function(aa:DSprite, ash:DSprite) {
				aa.destroy();
				ash.destroy();
			}

			if (!noAnim) {
				var aa = a.a, ash = a.sh;
				var s = new mt.fx.Spawn(aa, 0.2, false, true);
				var s2 = new mt.fx.Spawn(ash, 0.2, true, true);
				s.reverse();
				s2.reverse();
				s2.onFinish = function() fKill(aa, ash);
			} else
				fKill(a.a, a.sh);

			a.a = null;
			a.sh = null;
			if (a.jump != null)
				a.jump.kill();

			leftPlaces.push(idx);
			tokill--;
		}
	}

	function insertAnimals(n:Int, ?noAnim = false) {
		var spn = Game.getSpriteName(owner);
		if (spn == null)
			return;

		if (leftPlaces.length == 0)
			return;

		while (leftPlaces.length > 0 && n > 0) {
			var idx = leftPlaces[Seed.randomVfx(leftPlaces.length)];
			var a = animals[idx];

			if (a.a != null)
				continue;

			a.a = Game.me.tiles.getSprite(spn);
			if (Seed.randomVfx(2) == 0)
				a.a.scaleX = -1;

			a.a.x = a.c.x;
			a.a.y = a.c.y;
			ldm.add(a.a, DP_ANIMALS);

			a.sh = Game.me.tiles.getSprite("shadow_" + spn);
			a.sh.x = a.c.x;
			a.sh.y = a.c.y + 1;
			spBg.addChild(a.sh);

			if (!noAnim)
				new mt.fx.Blob(a.a);
			n--;
			leftPlaces.remove(idx);
		}

		ldm.ysort(DP_ANIMALS);
	}

	public function initAnimals() {
		var bInfos = (building != null) ? BUILDING_INFOS[Type.enumIndex(building)] : null;
		var dBorder = {x: 8, y: 4};

		var nl = size + 2 + Game.me.random(3);
		var from = {x: -1 * (getSize() / 2) + dBorder.x, y: -1 * (getSize() / 2) + 10};

		var line = from.y;
		var dy = (getSize() - (dBorder.y * 2)) / nl;
		for (i in 0...nl) {
			var n = size + 2 + Game.me.random(4);
			var pos = new Array();
			var w = from.x;
			var dx = (getSize() - (dBorder.x * 2)) / n;

			for (j in 0...n) {
				var x = Std.int(Math.round(w + Game.me.random(Std.int(Math.max(2, dx * 2 / 3)))));
				var y = Std.int(Math.round(line + Game.me.random(Std.int(Math.max(2, dy / 2)))));

				y = Std.int(Math.min(y, getSize() / 2 - dBorder.y));

				if (bInfos != null) {
					if (y < from.y + bInfos.da[1] && x > getSize() / 2 - bInfos.da[0])
						continue;
				}

				var p:Coord = {x: x, y: y};
				if (Game.me.random(2) == 0)
					pos.push(p)
				else
					pos.unshift(p);

				w += dx;
			}

			for (p in pos) {
				leftPlaces.push(animals.length);
				animals.push({a: null, sh: null, c: p, jump: null});
			}

			line += dy;
		}

		ldm.ysort(DP_ANIMALS);
	}

	public function recalAnimals() {
		if (building == null)
			return;

		if (animals.length == 0) {
			initAnimals();
			return;
		}

		var dBorder = {x: 8, y: 4};
		var nl = size + 2 + Game.me.random(3);
		var from = {x: -1 * (getSize() / 2) + dBorder.x, y: -1 * (getSize() / 2) + 10};
		var bInfos = BUILDING_INFOS[Type.enumIndex(building)];

		var test = {x: getSize() / 2 - bInfos.da[0], y: from.y + bInfos.da[1]};

		for (a in animals) {
			if (a.c.x <= test.x || a.c.y >= test.y)
				continue; // nothing to do

			var to = {x: a.c.x, y: a.c.y};
			if (a.c.y <= test.y - bInfos.da[1] / 4) // recal X only
				to.x = from.x + (test.x - from.x) / 2 + Seed.randomVfx(Std.int((test.x - from.x) / 4));
			else if (a.c.x > test.x + bInfos.da[0] / 4) // recal Y only
				to.y = test.y + Seed.randomVfx(Std.int(getSize() / 2 - dBorder.y - test.y / 2));
			else { // recal both X and Y
				to.x = from.x + (test.x - from.x) / 2 + Seed.randomVfx(Std.int((test.x - from.x) / 4));
				to.y = test.y + Seed.randomVfx(Std.int(getSize() / 2 - dBorder.y - test.y / 2));
			}

			a.c = to;

			if (a.a == null)
				continue;

			a.a.x = to.x;
			a.a.y = to.y;

			a.sh.x = to.x;
			a.sh.y = to.y + 1;
		}

		ldm.ysort(DP_ANIMALS);
	}

	public function getSendPop() {
		if (curPop < 2)
			return 0;

		return Std.int(Math.max(1, Math.floor(curPop / 2)));
	}

	public function select() {
		if (sSelect != null)
			unselect();

		drawSelection();

		jumpAll();
	}

	public function jumpAll() {
		for (a in animals) {
			if (a.a != null && Seed.randomVfx(8) > 0)
				jump(a);
		}
	}

	public function drawSelection(?dy = 0, ?alpha = 1.0) {
		if (sSelect != null)
			unselect();

		sSelect = {
			bg: Game.me.tiles.getSprite("select_" + size),
			fg: Game.me.tiles.getSprite("front_select_" + size),
			line: []
		};
		sSelect.bg.x = SIZES[size].selx;
		sSelect.bg.y = SIZES[size].sely + dy;
		sSelect.fg.x = SIZES[size].selfx;
		sSelect.fg.y = SIZES[size].selfy + dy;

		sSelect.bg.alpha = alpha;
		sSelect.fg.alpha = alpha;

		ldm.add(sSelect.bg, DP_SELECTION_BG);
		ldm.add(sSelect.fg, DP_SELECTION);
	}

	public function drawTargetSelection(?dy = 0, ?alpha = 1.0) {
		if (sSelect != null)
			unselect();

		sSelect = {
			bg: Game.me.tiles.getSprite("target_select_" + size),
			fg: Game.me.tiles.getSprite("target_front_select_" + size),
			line: []
		};
		sSelect.bg.x = SIZES[size].tselx;
		sSelect.bg.y = SIZES[size].tsely + dy;
		sSelect.fg.x = SIZES[size].tselfx;
		sSelect.fg.y = SIZES[size].tselfy + dy;

		sSelect.bg.alpha = alpha;
		sSelect.fg.alpha = alpha;

		ldm.add(sSelect.bg, DP_SELECTION_BG);
		ldm.add(sSelect.fg, DP_SELECTION);

		var from = Game.me.selectedSpot;
		if (from == null)
			return;

		// the line (a LAYER) and the masks cut out of it (ERASE): drawn into a picture of the stage
		var line = new Sprite();
		var masks = new Sprite();

		var toLine = [
			{c: 0x000000, dy: 9, dx: -3, a: 0.3},
			{c: 0x47b5b5, dy: 6, dx: 0, a: 1.0},
			{c: 0x3da1a1, dy: 3, dx: 0, a: 1.0},
			{c: 0x348585, dy: 1, dx: 0, a: 1.0},
			{c: 0xFFFFFF, dy: 0, dx: 0, a: 1.0}
		];

		for (lInfo in toLine) {
			// lineStyle(6, c, a, pixelHinting, null, CapsStyle.SQUARE)
			(line.graphics : Dynamic).lineStyle({
				width: 6.0,
				color: lInfo.c,
				alpha: lInfo.a,
				cap: "square"
			});
			line.graphics.moveTo(from.x + lInfo.dx, from.y + lInfo.dy);
			line.graphics.lineTo(this.x + lInfo.dx, this.y + lInfo.dy);
		}

		var top = (from.y < this.y) ? from : this;

		var Y = Math.abs(from.y - this.y);
		var X = Math.abs(from.x - this.x);

		for (spot in [from, this]) {
			var m1Size = getMaskInfo(spot.size);
			var m1x = Std.int(Math.round(spot.x - m1Size.w / 2));
			var m1y = Std.int(Math.round(spot.y - m1Size.h / 2)) + m1Size.dy;
			masks.graphics.beginFill(0xCCCC);
			masks.graphics.drawRect(m1x, m1y, m1Size.w, m1Size.h);
			masks.graphics.endFill();

			if (spot.id != top.id)
				continue;
			var tTan = X / Y;
			var aTan = Math.atan(tTan);
			var dTan = aTan * 180 / Math.PI;

			if (dTan < 45) {
				var my = Std.int(Math.round(m1Size.h / 2)) + m1Size.dy;
				var mx = ((top.id != from.id) ? from.x - this.x : this.x - from.x) / (Y / my);

				var m2y = m1y + m1Size.h;

				var dx = 3 / Math.cos(aTan);

				var m2x = (mx < 0) ? top.x + mx + dx : top.x + mx - dx - 25;
				masks.graphics.beginFill(0x555555);
				masks.graphics.drawRect(m2x, m2y, 25, 6);
				masks.graphics.endFill();
			} else {
				masks.graphics.beginFill(0xAAAA);
				masks.graphics.drawRect(m1x, m1y + m1Size.h, m1Size.w, 6);
				masks.graphics.endFill();
			}
		}

		var bd = new BitmapData(Game.WIDTH, Game.HEIGHT, true, 0);
		bd.draw(line);
		bd.draw(masks, null, null, ERASE);
		var bmp = new Bitmap(null, 1, bd);
		Game.me.dm.add(bmp, Game.DP_INTER);
		sSelect.line.push(bmp);
	}

	function jump(a:SpotAnimal) {
		if (a.jump != null)
			return;
		var upY = 1 + Seed.randomVfx(7);
		a.jump = new mt.fx.Tween(a.a, a.a.x, a.a.y - upY, 0.13 + Seed.randomVfx(4) / 100);
		a.jump.curveIn(2);
		a.jump.reverse();
		a.jump.onFinish = function() {
			if (a.a == null) {
				a.jump = null;
				return;
			}
			a.jump = new mt.fx.Tween(a.a, a.a.x, a.a.y, 0.13 + Seed.randomVfx(4) / 100);
			a.jump.curveIn(2);
			a.jump.onFinish = function() {
				a.jump = null;
			};
		};
	}

	// ROLL_OVER of the click box (Game.pollMouse)
	public static function onRollOver(sp:Spot) {
		if (sp.isNeutral() || sp.ennemy) {
			if (Game.me.selectedSpot != null) {
				sp.drawTargetSelection();
			}
		} else {
			if (Game.me.selectedSpot == null) {
				sp.drawSelection(-6, 0.5);
			} else {
				if (sp != Game.me.selectedSpot)
					sp.drawTargetSelection();
			}
		}

		if (sp.building != null)
			Game.me.showBuildingInfo(sp);
	}

	// ROLL_OUT of the click box
	public static function onRollOut(sp:Spot) {
		if (sp.isNeutral() || sp.ennemy) {
			sp.unselect();
		} else {
			if (Game.me.selectedSpot != sp)
				sp.unselect();
		}

		if (sp.building != null)
			Game.me.hideBuildingInfo();
	}

	public function unselect() {
		if (sSelect != null) {
			if (sSelect.bg.parent != null)
				sSelect.bg.parent.removeChild(sSelect.bg);
			if (sSelect.fg.parent != null)
				sSelect.fg.parent.removeChild(sSelect.fg);
			for (l in sSelect.line) {
				if (l.parent != null)
					l.parent.removeChild(l);
				var bd = l.bitmapData;
				l.bitmapData = null;
				bd.dispose();
			}
			sSelect = null;
		}
	}

	public function getBoundingBox() {
		var r = hitRect();
		return {
			xMin: x - r.width / 2,
			yMin: y - r.height / 2,
			xMax: x + r.width / 2,
			yMax: y + r.height / 2
		};
	}

	public function getSize() {
		return SIZES[size].s;
	}

	public function getCoord():Coord {
		return {x: x, y: y};
	}

	public function getPopCooldown():Int {
		var c = switch (size) {
			case 0: 40;
			case 1: 30;
			case 2: 20;
			case 3: 10;
			default: 1000;
		}

		if (hasBuilding(MoreSex))
			c = Std.int(Math.round(c * 3 / 4));

		return c;
	}

	public static function getMaskInfo(s:Int) {
		return switch (s) {
			case 0: {w: 44, h: 41, dy: 3};
			case 1: {w: 60, h: 56, dy: 3};
			case 2: {w: 68, h: 64, dy: -1};
			case 3: {w: 84, h: 80, dy: -1};
			default: {w: 44, h: 41, dy: 3};
		};
	}

	public static function getInitRadius(s:Int):Int {
		return Std.int(Math.round(switch (s) {
			case 0: 3.5 * 16 / 2;
			case 1: 4.2 * 16 / 2;
			case 2: 5 * 16 / 2;
			case 3: 5.5 * 16 / 2;
			default: 3.5 * 16 / 2;
		}));
	}

	public static function getMinDist(s0:Int, s1:Int):Int {
		return Std.int(Math.round(Game.MIN_DIST + SIZES[s0].s / 2 + SIZES[s1].s / 2));
	}
}
