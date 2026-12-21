package battlesheep;

import haxe.io.UInt16Array;
import common_haxe_avm1.display.ASprite;
import mt.deepnight.SpriteLib;
import battlesheep.Spot.Building;

typedef Coord = {
	var x:Float;
	var y:Float;
}

enum Race {
	None;
	Auk;
	Sheep;
	Pig;
}

enum Step {
	Init;
	Play;
	Transition;
	GameOver;
}

typedef Diff = {
	var iaLvl:Array<Int>;
	var pPop:Int;
	var oppPop:Int;
	var oppSpots:Int;
	var mPop:Int;
	var lEnd:Null<Array<Int>>;
}

// Battle Sheep (Arkadeo, Motion Twin, 600 x 460 at 40 frames/s), its League: 12 enclosures on a field, the sheep of the
// player against the penguins of the computer (IA). A click on an enclosure of the player then on another one sends half of
// its animals there: they take a neutral enclosure, fight an enemy one, reinforce one of the player. A level is won with
// enough enclosures (7 at first, then more), lost when the enemy has enough of them (11 at first, then fewer) or the player
// has none left. The neutral animals taken and the bonus of the neutral enclosures give points, a level won 6000. The
// buildings hidden in some enclosures (their box opens when the enclosure is taken) change the rules around them.
// The code is the original (Haxe 2, AS3) on the AS3 display list of the lib (arkadeo); this class is also the game
// KadoKadeo creates, steps and records (the mouse) instead of the Arkadeo loader (AKApi).
//
// What changes from the original, and why:
//  - the LvUP campaign (the choice of a building between two levels, the buildings built in the boxes, setProgression,
//    saveState), the Duel of the HTML5 port and the in-game prizes of Arkadeo (KPoint) are not ported: the League has none
//    of them; the status text of Arkadeo ("Niveau n", setStatusText) has no place on KadoKadeo;
//  - the inputs: the MOUSE_DOWN / MOUSE_UP of the click boxes of the enclosures and of the field (bgClick), whose events
//    (AKApi.emitEvent) the game read one per frame (getEvent), are the left button polled at each step of KadoKadeo and
//    tested against the same rectangles, their events played from the next frame; the ROLL_OVER / ROLL_OUT (the frames of
//    the selection, the description of a building) come from the recorded mouse, so a replay shows them too. A finger is
//    the mouse: pressed on an enclosure of the player, lifted on another one, it sends the animals;
//  - the click box of an enclosure is the bigger rectangle of the HTML5 port of the game (the whole fence and the top of
//    the field can be clicked), the polygon of the original is the hit box of the animals (hitTestObject: a test of
//    rectangles in Swarm);
//  - the random: `seed` is the gameplay random of KadoKadeo (Seed.random) instead of the mt.Rand of the seed of Arkadeo;
//    the effects (Std.random, Math.random) draw from the effects random (Seed.randomVfx); the sorts of the IA, whose
//    comparisons draw random numbers, are the merge sort of Haxe (the same comparisons in every browser);
//  - the 40 frames/s of the SWF on the 32 steps/s of KadoKadeo: 5 frames of the game every 4 steps, shown interpolated
//    (arkadeo.Flash);
//  - the pictures: the bitmaps of game.swf and the band of gfx.Tooltip on a sheet drawn without smoothing (pixel art), the
//    texts in the embedded fonts of gfx.swf; the counters of the enclosures and of the bar are 16 px (13 in the SWF) with a
//    black outline, the bar counters scaled 1.6 instead of 2, the description of a building laid out in the sky band, like
//    the HTML5 port of the game;
//  - the blend modes PIXI has not: the pesticide area (an inner glow, knocked out, in OVERLAY) is a radial gradient in
//    SCREEN, the mud (DARKEN, its glow faded with it) a gradient faded by a colour matrix in MULTIPLY; the line to a
//    target enclosure (a LAYER cut by ERASE masks) is drawn into a bitmap, its masks erased in it.
@:expose('GameBattleSheep')
class Game extends Sprite implements kado.GameInterface {
	public static var MIN_DIST = 30; // pixels between two statics elements
	public static var MIN_BORDER = 65;
	public static var MIN_Y = 45;

	// main dm
	public static var MDP_ARTWORK = 0;
	public static var MDP_SPOT_INFO = 1;
	public static var MDP_TIP = 2;
	public static var MDP_STAGE = 3;

	// local stage
	public static var DP_BG = 1;
	public static var DP_SLOW_FX = 2;
	public static var DP_SPOT_BG = 4;
	public static var DP_WAR_SHADOWS = 5;
	public static var DP_WARFIELD = 6;
	public static var DP_INTER = 7;
	public static var DP_MASK = 8;
	public static var DP_FX = 9;
	public static var DP_FX_2 = 10;
	public static var DP_POP = 11;
	public static var DP_BG_CLICK = 12;
	public static var DP_CLICK = 13;
	public static var DP_FG = 14;
	public static var DP_VICT = 15;

	public static var WIDTH = 600;
	public static var HEIGHT = 480;

	// (AKApi.const: the protected numbers of Arkadeo)
	public static var LEAGUE_POP_POINT = 100;
	public static var LEAGUE_BONUS_POINT = 30;
	public static var LEAGUE_STAGE_POINT = 6000;

	public var tiles:SpriteLib;
	public var ia:IA;

	public static var me:Game;

	public var mdm:DepthManager;
	public var dm:DepthManager;
	public var fxm:mt.fx.Manager;

	public var stages:Array<{st:Sprite, dm:DepthManager}>;

	public var leagueLevel:Int;
	public var leagueSpotInfo:Pop;

	var leagueLastCount:Int;

	public var leagueSpotInfoEnnemy:Pop;

	var timer:Null<Float>;

	public var level:Int;
	public var races:Array<Race>;
	public var spots:Array<Spot>;
	public var swarms:Array<Swarm>;

	var step:Step;

	public var curTip:Sprite;
	public var plagueSP:Sprite;
	public var slowSP:Sprite;

	public var gameOver:Bool;

	public var selectedSpot:Null<Spot>;
	public var canUnselectOnUp:Null<Spot>;

	public var spVict:{bg:Sprite, txt:Victoire, bonus:VictoireBonus};

	#if debug
	// (test mode bs of the harness: the building of every enclosure big enough for it, its draw made anyway)
	public static var testBuilding:Null<Int> = null;
	#end

	// ---------------------------------------------------------------- the port
	public static inline var VISIBLE_HEIGHT = 460;
	// the top of the field (bgClick, initBg)
	static inline var FIELD_Y = 43;

	var gameRoot:ASprite;
	var gameMask:pixi.core.graphics.Graphics;
	var isReplay:Bool;
	var frameAcc:Int;
	var frameCount:Int;
	var over:Bool;
	// AKApi.emitEvent / getEvent
	var events:Array<Int>;
	// the enclosure under the mouse (ROLL_OVER / ROLL_OUT of its click box)
	var hover:Null<Spot>;
	var onPointerDown:Dynamic->Void;

	public function new(mc:ASprite, ?isReplay:Bool = false) {
		super();
		this.isReplay = isReplay;
		var buttons = new UInt16Array(1);
		buttons[0] = MouseManager.BUTTON_LEFT;
		KadoKadeoManager.kkm.replay.init({
			recordedKeys: new UInt16Array(0),
			recordInputs: true,
			recordEvents: false,
			recordMousePosition: true,
			recordedMouseButtons: buttons,
		});

		resetStatics();
		frameAcc = 0;
		frameCount = 0;
		over = false;
		events = [];
		hover = null;

		// pixel art: the sheet of the bitmaps drawn without smoothing (the glyphs of the texts keep theirs), the moves at
		// whole pixels
		for (s in findSheets())
			s.baseTexture.scaleMode = 0;
		Tex.init("/battlesheep");
		TextField.init(Data.fonts);

		gameRoot = mc;
		mc.addChild(node);
		// the game area of Arkadeo (600 x 460): what goes out of it is not drawn (under the bar of KadoKadeo)
		gameMask = new pixi.core.graphics.Graphics();
		gameMask.beginFill(0xFFFFFF);
		gameMask.drawRect(0, 0, WIDTH, VISIBLE_HEIGHT);
		gameMask.endFill();
		mc.addChild(gameMask);
		node.mask = gameMask;

		// the mouse stays with the game while the button is held (Flash kept it out of the stage)
		if (!isReplay) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null) {
				onPointerDown = function(e:Dynamic) {
					try {
						canvas.setPointerCapture(e.pointerId);
					} catch (_:Dynamic) {}
				};
				canvas.addEventListener("pointerdown", onPointerDown);
			}
		}

		// ---- the constructor of the original (GM_LEAGUE)
		me = this;
		level = 0;
		gameOver = false;
		stages = [];
		step = Init;

		races = [Sheep, Auk];

		fxm = new mt.fx.Manager();
		mdm = new DepthManager(this);

		var artwork = new Sprite();
		artwork.addChild(new Bitmap("bg"));
		mdm.add(artwork, MDP_ARTWORK);

		initTiles();

		leagueLastCount = 0;
		leagueSpotInfo = new Pop(2);
		mdm.add(leagueSpotInfo, Game.DP_POP);
		leagueSpotInfo.scaleX = leagueSpotInfo.scaleY = 1.6;
		leagueSpotInfo.x = 35;
		leagueSpotInfo.y = 15;

		leagueSpotInfoEnnemy = new Pop(1);
		mdm.add(leagueSpotInfoEnnemy, Game.DP_POP);
		leagueSpotInfoEnnemy.scaleX = leagueSpotInfoEnnemy.scaleY = 1.6;
		leagueSpotInfoEnnemy.x = WIDTH - 35;
		leagueSpotInfoEnnemy.y = 15;

		setLeagueLevel(0);
		start();
		checkEnd();

		warmShaders();
		Flash.display(this, 1);
	}

	// (AKApi.setStatusText: the level shown by Arkadeo)
	function setLeagueLevel(l:Int) {
		leagueLevel = l;
	}

	function start() {
		initLevel();
		step = Play;
	}

	public function isPlaying():Bool {
		return Type.enumEq(step, Play);
	}

	public function initTiles() {
		var w = 16;
		var h = 16;

		tiles = new SpriteLib(Tex.one("tiles"));
		// (the auras of the animals leaving a skating rink or a drinking trough: mt.fx.Radiate at every frame on each of them)
		tiles.bakeColours = true;
		tiles.setDefaultCenter(0.5, 0.5);
		tiles.setUnit(w, h);

		tiles.sliceUnit("sheep", 0, 0);
		tiles.sliceUnit("sheep_run", 1, 0, 4);
		tiles.setAnim("sheep_run_anim", 0, [0, 1, 2, 3], [3, 3, 3, 4]);

		tiles.sliceUnit("pig", 0, 1);
		tiles.sliceUnit("pig_run", 1, 1, 4);
		tiles.setAnim("pig_run_anim", 0, [0, 1, 2, 3], [3, 3, 3, 3]);

		tiles.sliceUnit("auk", 0, 2);
		tiles.sliceUnit("auk_run", 1, 2, 5);
		tiles.setAnim("auk_run_anim", 0, [0, 1, 2, 3, 4], [3, 3, 3, 3, 3]);

		tiles.sliceUnit("shadow_sheep", 0, 3);
		tiles.sliceUnit("shadow_pig", 1, 3);
		tiles.sliceUnit("shadow_auk", 2, 3);
		tiles.sliceUnit("footprint", 3, 3);

		tiles.sliceUnit("hit", 4, 3, 3);
		tiles.setAnim("hit_anim", 0, [0, 1, 2], [2, 2, 4]);

		tiles.sliceUnit("heart", 7, 3);
		tiles.sliceUnit("bonusHead", 8, 3);

		tiles.slice("field_0", w, 8 * h, 2 * w, 3 * h);
		tiles.slice("field_1", w, 12 * h, 3 * w, 4 * h);
		tiles.slice("field_2", w, 17 * h, 56, 64);
		tiles.slice("field_3", w, 22 * h, 72, 80);

		tiles.slice("fence_0", w, 10 * h + 6, 2 * w, 10);
		tiles.slice("fence_1", w, 15 * h + 6, 3 * w, 10);
		tiles.slice("fence_2", w, 20 * h + 6, 56, 10);
		tiles.slice("fence_3", w, 26 * h + 6, 72, 10);

		tiles.slice("shadow_0", 6 * w, 9 * h, 3 * w, 3 * h);
		tiles.slice("shadow_1", 6 * w, 13 * h, 4 * w, 4 * h);
		tiles.slice("shadow_2", 6 * w, 17 * h, 4 * w, 5 * h);
		tiles.slice("shadow_3", 6 * w, 22 * h, 5 * w, 6 * h);

		tiles.slice("ground_0_sheep", 18 * w, 8 * h, 4 * w, 4 * h);
		tiles.slice("ground_1_sheep", 18 * w, 12 * h, 5 * w, 5 * h);
		tiles.slice("ground_2_sheep", 18 * w, 17 * h, 5 * w, 5 * h);
		tiles.slice("ground_3_sheep", 18 * w, 22 * h, 6 * w, 6 * h);

		tiles.slice("ground_0_none", 11 * w, 8 * h, 4 * w, 4 * h);
		tiles.slice("ground_1_none", 11 * w, 12 * h, 5 * w, 5 * h);
		tiles.slice("ground_2_none", 11 * w, 17 * h, 5 * w, 5 * h);
		tiles.slice("ground_3_none", 11 * w, 22 * h, 6 * w, 6 * h);

		tiles.slice("ground_0_auk", 25 * w, 8 * h, 4 * w, 4 * h);
		tiles.slice("ground_1_auk", 25 * w, 12 * h, 5 * w, 5 * h);
		tiles.slice("ground_2_auk", 25 * w, 17 * h, 5 * w, 5 * h);
		tiles.slice("ground_3_auk", 25 * w, 22 * h, 6 * w, 6 * h);

		tiles.slice("select_0", 32 * w - 4, 8 * h, 48, 37);
		tiles.slice("select_1", 32 * w - 4, 12 * h, 64, 52);
		tiles.slice("select_2", 32 * w - 4, 17 * h, 72, 60);
		tiles.slice("select_3", 32 * w - 4, 22 * h, 88, 76);

		tiles.slice("front_select_0", 32 * w - 4, 10 * h + 5, 48, 13);
		tiles.slice("front_select_1", 32 * w - 4, 15 * h + 4, 64, 13);
		tiles.slice("front_select_2", 32 * w - 4, 20 * h + 12, 72, 13);
		tiles.slice("front_select_3", 32 * w - 4, 26 * h + 12, 88, 13);

		tiles.slice("target_select_0", 39 * w - 7, 8 * h - 4, 60, 41);
		tiles.slice("target_select_1", 39 * w - 7, 12 * h - 4, 76, 56);
		tiles.slice("target_select_2", 39 * w - 7, 17 * h - 4, 84, 64);
		tiles.slice("target_select_3", 39 * w - 7, 22 * h - 4, 100, 80);

		tiles.slice("target_front_select_0", 39 * w - 7, 10 * h + 5, 60, 16);
		tiles.slice("target_front_select_1", 39 * w - 7, 15 * h + 4, 76, 16);
		tiles.slice("target_front_select_2", 39 * w - 7, 20 * h + 12, 84, 16);
		tiles.slice("target_front_select_3", 39 * w - 7, 26 * h + 12, 100, 16);

		tiles.slice("sheep_explode", 11 * w, 0, 2 * w, 2 * h, 7);
		tiles.slice("pig_explode", 11 * w, 2 * h, 2 * w, 2 * h, 7);
		tiles.slice("auk_explode", 11 * w, 4 * h, 2 * w, 2 * h, 7);
		tiles.setAnim("race_explode", 0, [0, 1, 2, 3, 4, 5, 6], [2, 2, 2, 2, 2]);

		tiles.slice("sheep_art", 31 * w, 32 * h, 3 * w, 3 * h);
		tiles.slice("auk_art", 35 * w + 9, 32 * h, 50, 3 * h);

		// CLASH
		tiles.slice("cloud_0", 0, 29 * h, 3 * w, 3 * h, 5);
		tiles.slice("cloud_1", 0, 32 * h, 3 * w, 3 * h, 5);
		tiles.slice("cloud_2", 0, 35 * h, 3 * w, 3 * h, 5);
		tiles.setAnim("cloud_anim", 0, [0, 1, 2, 3, 4], [3, 3, 3, 3, 3]);

		tiles.slice("clash_sheep", 15 * w, 29 * h, 3 * w, 3 * h, 5);
		tiles.slice("clash_pig", 15 * w, 32 * h, 3 * w, 3 * h, 5);
		tiles.slice("clash_auk", 15 * w, 35 * h, 3 * w, 3 * h, 5);
		tiles.setAnim("clash_anim", 0, [0, 1, 2, 3, 4], [3, 3, 3, 3, 3]);

		// BUILDINGS
		tiles.slice("bld_Bunker", w - 3, 39 * h, 2 * w + 3, 3 * h + 3);
		tiles.slice("bld_Watch", 4 * w - 3, 38 * h, 2 * w + 3, 4 * h + 3);
		tiles.slice("bld_Fast", 7 * w - 3, 40 * h, 2 * w + 3, 2 * h + 3);
		tiles.slice("bld_Bonus", 10 * w - 7, 40 * h, w + 8, 2 * h + 7);

		tiles.slice("bld_Box", 24 * w - 3, 39 * h, 2 * w + 3, 3 * h + 3);
		tiles.slice("bld_TinyBox", 24 * w - 3, 44 * h, w + 7, 2 * h + 3);

		tiles.slice("bld_Rage", 9 * w, 43 * h - 3, w + 6, 3 * h + 3, 7);
		tiles.setAnim("bld_Rage_anim", 0, [0, 1, 2, 3, 4, 5, 6], [5, 5, 5, 5, 5, 5, 5]);

		tiles.slice("bld_Plague", w - 9, 46 * h, w + 9, 3 * h + 9, 8);
		tiles.setAnim("bld_Plague_anim", 0, [0, 1, 2, 3, 4, 5, 6, 7], [120, 6, 6, 12, 3, 3, 3, 3]);

		tiles.slice("bld_MoreSex", w - 3, 50 * h, 2 * w + 3, 3 * h + 3, 8);
		tiles.setAnim("bld_MoreSex_anim", 0, [0, 1, 2, 1, 0, 1, 2, 1, 4, 5, 6], [18, 18, 18, 18, 18, 18, 240, 40, 12, 12, 12]);

		tiles.slice("bld_Slow", w - 3, 54 * h, 2 * w + 3, 2 * h + 11, 5);
		tiles.setAnim("bld_Slow_anim", 0, [0, 1, 2, 3, 4], [6, 6, 6, 6, 6]);
	}

	// seed.random of the original
	public function random(n:Int):Int {
		return Seed.random(n);
	}

	public function updateWatch() {
		var canSee = hasActiveBuilding(Watch);

		for (s in spots) {
			if (s.ennemy)
				s.showPop(canSee);
		}
	}

	public function hasActiveBuilding(b:Building) {
		for (s in spots) {
			if (s.isNeutral() || s.ennemy)
				continue;
			if (s.hasBuilding(b))
				return true;
		}
		return false;
	}

	public function isEnnemy(r:Race):Bool {
		return !Type.enumEq(r, races[0]);
	}

	function initStage() {
		spots = new Array();
		swarms = new Array();

		var st = new Sprite();
		st.x = stages.length * WIDTH;
		st.y = 0;

		mdm.add(st, MDP_STAGE);

		dm = new DepthManager(st);
		stages.push({st: st, dm: dm});
	}

	// (bgClick, the field under the sky: the rectangle FIELD_Y..HEIGHT of pollMouse)
	function initBg() {
		var bg = new Bitmap("plateau");
		bg.y = FIELD_Y;
		dm.add(bg, DP_BG);
	}

	function initLevel() {
		// (MBut.removeAllEvents: the click boxes of the previous level)
		hover = null;

		var diff = getDifficulty();

		initStage();
		initBg();

		ia = new IA(WIDTH, diff.iaLvl[0], diff.iaLvl[1]);

		var xZones = [180, 260, 180];

		var sizeProbs = [30, 30, 25, 15];

		var nSpots = 12;

		var zones = [];

		var minX = 0;
		var maxX = 0;
		for (i in 0...xZones.length) {
			maxX += xZones[i];
			var localSpots = [];
			zones.push(localSpots);

			var ns = Std.int(Math.round(nSpots / xZones.length));

			for (j in 0...ns) {
				var m = minX;
				var w = maxX - minX;

				var coord = null;
				var count = 200;

				var sz = randomProbs(sizeProbs);
				sizeProbs[sz] = Std.int(Math.max(1, sizeProbs[sz] - 3));

				while (coord == null && count > 0) {
					count--;
					var c:Coord = {x: m + random(w), y: MIN_Y + random(HEIGHT - MIN_Y)};

					var fail = false;

					var iRadius = Spot.getInitRadius(sz);

					// BORDER X CHECK
					var rd = 10;
					if (i == 0) {
						if (c.x < iRadius)
							c.x = iRadius + MIN_DIST + random(rd);
					} else if (i == xZones.length - 1) {
						if (c.x > WIDTH - iRadius)
							c.x = WIDTH - iRadius - MIN_DIST - random(rd);
					}
					// BORDER Y CHECK
					if (c.y < MIN_Y + iRadius)
						c.y = MIN_Y + iRadius + random(rd);
					else if (c.y > HEIGHT - iRadius - 60) { // extra pixels for spot buttons
						c.y = HEIGHT - iRadius - 60 - random(rd);
					}

					// SPOT DIST CHECK
					for (s in spots) {
						if (dist(c, s.getCoord()) >= Spot.getMinDist(sz, s.size))
							continue;
						fail = true;
						break;
					}

					if (!fail) {
						coord = c;
						break;
					}
				}

				if (coord != null) {
					var spot = new Spot(spots.length, sz);
					spot.setPos(Std.int(Math.round(coord.x)), Std.int(Math.round(coord.y)));

					spots.push(spot);
					localSpots.push(spot);
				}
			}

			minX = maxX;
		}

		var n = diff.mPop;
		var pops = new Array();
		for (i in 0...spots.length) {
			var r = 1 + ((n <= 0) ? random(5) : ((random(3) == 0) ? random(55) : random(30)));
			if (n > 0)
				n -= r;
			pops.push(r);
		}

		while (n > 0) {
			var r = 2 + random(6);
			n -= r;
			pops[random(pops.length)] += r;
		}

		var sp = spots.copy();
		while (pops.length > 0) {
			var p = pops.shift();
			var s = sp[random(sp.length)];
			sp.remove(s);
			s.setPop(p);
		}

		// BUILDINGS
		var tn = [1, 2, 1];
		for (i in 0...tn.length) {
			var n = tn[i];
			var debug = 50;
			while (n > 0 && debug > 0) {
				var spot = zones[i][random(zones[i].length)];
				debug--;

				if (!spot.isNeutral() || spot.building != null)
					continue;

				spot.initBuilding(null, true);
				n--;
			}
		}

		for (s in spots)
			s.initAnimals();

		// you :
		sortSpots(zones[0], function(a, b) {
			return (a.size >= b.size) ? -1 : 1;
		});
		for (i in 0...zones[0].length) {
			if (zones[0][i].building != null)
				continue;
			zones[0][i].setOwner(races[0]);
			zones[0][i].setPop(diff.pPop);
			break;
		}

		// ennemy
		sortSpots(zones[2], function(a, b) {
			return (a.size >= b.size) ? -1 : 1;
		});

		var totalSpots = diff.oppSpots;
		var ePop = Std.int(Math.round(diff.oppPop / totalSpots));

		for (j in 0...totalSpots) {
			for (i in 0...zones[2].length) {
				if (zones[2][i].building != null && totalSpots == 1)
					continue;
				if (!zones[2][i].isNeutral())
					continue;
				zones[2][i].setOwner(races[1]);
				zones[2][i].setPop(ePop);
				break;
			}
		}

		for (s in spots) {
			if (!s.isNeutral())
				continue;
			s.initBonus();
		}
		checkEnd();
	}

	// Array.sort of the original: the merge sort of Haxe, the same order in every browser (the comparisons of the IA draw
	// random numbers)
	public static inline function sortSpots<T>(a:Array<T>, f:T->T->Int) {
		haxe.ds.ArraySort.sort(a, f);
	}

	public function addLeagueScore(s:Int, ?inGame = true) {
		if (inGame && hasActiveBuilding(Bonus))
			s *= 2;

		addScore(s);
	}

	public function selectFrom(sp:Spot) {
		if (sp.isNeutral() || sp.ennemy)
			return;

		if (selectedSpot != null) {
			selectedSpot.unselect();
		}

		canUnselectOnUp = null;

		selectedSpot = sp;
		selectedSpot.select();
	}

	public function selectTo(sp:Spot) {
		if (selectedSpot == null)
			return;

		if (!selectedSpot.ennemy)
			sendSwarm(selectedSpot, sp);

		sp.unselect();
		forceUnselect();
		hideBuildingInfo();
	}

	public function sendSwarm(from:Spot, to:Spot) {
		var pop = from.getSendPop();
		if (pop == 0)
			return;

		from.addPop(-1 * pop);
		new Swarm(from, to, pop);
	}

	function readClick(r:Int) {
		switch (step) {
			case Play:
				if (r == 0) { // unselect all
					if (selectedSpot != null) {
						forceUnselect();
						hideBuildingInfo();
					}
				} else if (r >= 1000) { // mouse up
					var spot = spots[r - 1001];
					if (selectedSpot != null) {
						if (selectedSpot != spot)
							selectTo(spot);
						else {
							if (canUnselectOnUp == selectedSpot) {
								forceUnselect();
								hideBuildingInfo();
							}
						}
					}
				} else { // mouse down
					var spot = spots[r - 1];
					if (selectedSpot != null) {
						if (selectedSpot != spot)
							selectTo(spot);
						else
							canUnselectOnUp = selectedSpot;
					} else
						selectFrom(spot);
				}

			default: // nothing to do
		}
	}

	// update(draw) of the original, one Flash frame
	function updateGame() {
		fxm.update();

		switch (step) {
			case Init:

			case Play:
				var rid = getEvent();
				if (rid != null)
					readClick(rid);

				ia.update();

				for (s in swarms.copy())
					s.update();

				for (s in spots)
					s.update();

				if (swarms.length > 0)
					dm.ysort(DP_WARFIELD);

				checkEnd();

				DSprite.updateAll();
				plaguePart();

			case Transition:
				if (timer != null) {
					timer--;
					if (timer <= 0) {
						timer = null;
						startTransition();
					}
				}

			case GameOver: // nothing to do
		}
	}

	function checkEnd() {
		var count = {you: {spot: 0, swarm: 0}, opp: {spot: 0, swarm: 0}};

		var yourRaces = getRaces();

		for (s in spots) {
			if (s.isNeutral())
				continue;

			if (Lambda.exists(yourRaces, function(x) {
				return Type.enumEq(x, s.owner);
			}))
				count.you.spot++;
			else
				count.opp.spot++;
		}

		for (s in swarms) {
			if (Lambda.exists(yourRaces, function(x) {
				return Type.enumEq(x, s.owner);
			}))
				count.you.swarm++;
			else
				count.opp.swarm++;
		}

		var toPossess = getDifficulty().lEnd;

		leagueSpotInfoEnnemy._text.text = Std.string(count.opp.spot) + "/" + Std.string(toPossess[1]);

		leagueSpotInfo._text.text = Std.string(count.you.spot) + "/" + Std.string(toPossess[0]);
		if (count.you.spot > leagueLastCount)
			new mt.fx.Flash(leagueSpotInfo);
		leagueLastCount = count.you.spot;

		if (count.opp.spot >= toPossess[1] || (count.you.swarm == 0 && count.you.spot == 0)) {
			endGame();
			gameOver = true;
		} else if ((count.you.spot >= toPossess[0]) || (count.opp.spot == 0 && count.opp.swarm == 0)) { // STAGE CLEAR
			gotoNextStage();
		}

		if (gameOver) {
			step = GameOver;
			forceUnselect();
			stopAllAnims();
		}
	}

	public function plaguePart() {
		var sprites = [[2], [1, 2, 4], [2, 4]];

		for (s in spots) {
			if (!s.hasBuilding(Plague))
				continue;

			if (Seed.randomVfx(10) > 0)
				continue;

			var idx = Seed.randomVfx(sprites.length);

			var sp = new Sprite();
			sp.graphics.beginFill(0x38e310);
			sp.graphics.drawRect(-2, 2, 2, 2);
			sp.graphics.endFill();

			sp.blendMode = OVERLAY;

			var x = s.sp.x + (Seed.randomVfx(2) * 2 - 1) * (Spot.BUILDING_RADIUS * 0.5) * Seed.randVfx();
			var y = s.sp.y + (Seed.randomVfx(2) * 2 - 1) * (Spot.BUILDING_RADIUS * 0.5) * Seed.randVfx();

			var pp = new Sprite();
			pp.addChild(sp);

			pp.x = x;
			pp.y = y;

			dm.add(pp, DP_FX);

			pp.alpha = 0.8;

			var p = new mt.fx.Part(pp);
			p.vy = -0.5;
			p.frict = 1.02;

			p.fadeType = 1;
			p.fadeLimit = 20;

			p.timer = 30 + Seed.randomVfx(30);

			new mt.fx.Flash(pp);
		}
	}

	// the area of a pesticide: in the original, a disc of the green with an inner glow knocked out (alpha 0.2, blur 80,
	// strength 3) blurred again (6, 0), in OVERLAY: what is left is the glow, from the edge of the disc to its middle. Here
	// a radial gradient of the green from the middle (transparent up to 40 % of the radius) to the edge (0.2 x 3, at most
	// 1: alpha 0.2), in SCREEN (PIXI has no OVERLAY)
	public function updatePlagueFx(sp:Spot) {
		var color = 0x38e310;

		if (plagueSP == null) {
			plagueSP = new Sprite();
			Game.me.dm.add(plagueSP, Game.DP_FX);
			plagueSP.blendMode = OVERLAY;
		}

		var circle = new Sprite();
		plagueSP.addChild(circle);
		// (the blend of the sprite reaches the pictures it holds when it is set)
		circle.blendMode = OVERLAY;
		var r = Spot.BUILDING_RADIUS;
		var m = new Matrix();
		m.createGradientBox(r * 2, r * 2, 0, -r, -r);
		circle.graphics.beginGradientFill(GradientType.RADIAL, [color, color, color], [0, 0.05, 0.2], [100, 190, 255], m);
		circle.graphics.drawCircle(0, 0, r);
		circle.graphics.endFill();
		circle.x = sp.sp.x;
		circle.y = sp.sp.y;

		var spawn = new mt.fx.Spawn(circle, 0.05, true, true);
		spawn.curveInOut();
	}

	// the mud: in the original, discs of the brown with a glow (alpha 0.5, blur 12, strength 5) in a sprite of alpha 0.22, in
	// DARKEN. Flash fades the filtered picture: here the glow is the edge of the disc (a gradient, the discs opaque), the
	// alpha a colour matrix, the only filter of the sprite, in MULTIPLY (PIXI has no DARKEN; a PIXI filter would see the
	// discs already faded)
	public function updateSlowFx(sp:Spot) {
		var color = 0x6f4700;

		if (slowSP == null) {
			var alpha = 0.22;
			slowSP = new Sprite();
			Game.me.dm.add(slowSP, Game.DP_SLOW_FX);

			slowSP.blendMode = MULTIPLY;
			slowSP.filters = [
				new ColorMatrixFilter([1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, alpha, 0])
			];
		}

		var circle = new Sprite();
		slowSP.addChild(circle);
		var r = Spot.BUILDING_RADIUS, rg = r + 8;
		var m = new Matrix();
		m.createGradientBox(rg * 2, rg * 2, 0, sp.sp.x - rg, sp.sp.y - rg);
		circle.graphics.beginGradientFill(GradientType.RADIAL, [color, color, color, color], [1, 1, 0.5, 0], [0, Std.int(255 * r / rg), Std.int(255 * r / rg) + 1, 255], m);
		circle.graphics.drawCircle(sp.sp.x, sp.sp.y, rg);
		circle.graphics.endFill();

		var spawn = new mt.fx.Spawn(circle, 0.01, true);
		spawn.curveInOut();
	}

	function stopAllAnims() {
		for (s in spots)
			if (s.sBld != null)
				s.sBld.stopAnim(s.sBld.getFrame());

		for (sw in swarms)
			sw.stopAnims();
	}

	function gotoNextStage() {
		setLeagueLevel(leagueLevel + 1);

		fxm.clean();

		if (plagueSP != null) {
			new mt.fx.Vanish(plagueSP, 10, 10, true);
			plagueSP = null;
		}
		if (slowSP != null) {
			new mt.fx.Vanish(slowSP, 10, 10, true);
			slowSP = null;
		}

		addLeagueScore(LEAGUE_STAGE_POINT);
		forceUnselect();
		initLevel();
		showVictory();
		step = Play;
	}

	function forceUnselect() {
		if (selectedSpot != null) {
			selectedSpot.unselect();
			selectedSpot = null;
		}
	}

	function showVictory() {
		step = Transition;

		spVict = {bg: new Sprite(), txt: new Victoire(), bonus: new VictoireBonus()};

		spVict.bg.graphics.beginFill(0x000000, 0.75);
		spVict.bg.graphics.drawRect(0, 0, WIDTH * 2, HEIGHT);
		spVict.bg.graphics.endFill();

		spVict.bg.x = -WIDTH;

		spVict.txt._text.text = Text.victory({_LVL: Std.int(leagueLevel)});
		spVict.bonus._text.text = "+" + Std.string(LEAGUE_STAGE_POINT) + " pts";

		spVict.txt.x = -WIDTH + WIDTH / 2;
		spVict.txt.y = 220 - 300;

		spVict.bonus.x = -WIDTH + 30;
		spVict.bonus.y = 220 + 300;

		ia.setPause(true);

		var black = new mt.fx.Spawn(spVict.bg, 0.065);
		black.curveIn(3);

		var g = this;
		black.onFinish = function() {
			var tw = new mt.fx.Tween(g.spVict.txt, g.spVict.txt.x, 200, 0.04);
			tw.curveIn(4);
			var tw2 = new mt.fx.Tween(g.spVict.bonus, g.spVict.bonus.x, 220, 0.04);
			tw2.curveIn(4);

			tw.onFinish = function() {
				new mt.fx.Flash(g.spVict.txt, 0.07);
				new mt.fx.Flash(g.spVict.bonus, 0.07);
				new mt.fx.Flash(g.spVict.bg, 0.1, null, 0.5);
				new mt.fx.Shake(g.stages[0].st, 3, 3);

				g.startTransition(true);
			};
		};

		dm.add(spVict.bg, DP_FG);
		dm.add(spVict.txt, DP_FG);
		dm.add(spVict.bonus, DP_FG);

		for (sw in swarms.copy())
			sw.kill(true);
	}

	function startTransition(?fromVictory = false) {
		step = Transition;

		if (stages.length < 2)
			return;

		if (fromVictory) {
			timer = 40;
			return;
		}

		if (spVict != null)
			new mt.fx.Vanish(spVict.bg, 20, 20, true);

		for (i in 0...stages.length) {
			var st = stages[i].st;
			var tw = new mt.fx.Tween(st, st.x - WIDTH, st.y, 0.038);
			tw.curveIn(2);

			if (i == stages.length - 1)
				tw.onFinish = endTransition;
		}
	}

	public function endTransition() {
		if (!Type.enumEq(step, Transition))
			return;

		if (spVict != null) {
			spVict.txt.parent.removeChild(spVict.txt);
			spVict.bonus.parent.removeChild(spVict.bonus);
		}

		while (stages.length > 1) {
			var st = stages.shift();
			st.st.parent.removeChild(st.st);

			for (i in 0...15)
				st.dm.clear(i);

			st.dm.destroy();
		}

		new mt.fx.Shake(stages[0].st, 3, 3);

		for (s in spots) {
			if (s.isNeutral())
				continue;
			s.jumpAll();
		}

		ia.setPause(false);
		step = Play;

		leagueSpotInfo.alpha = 1.0;
		new mt.fx.Spawn(leagueSpotInfo);
		leagueSpotInfoEnnemy.alpha = 1.0;
		new mt.fx.Spawn(leagueSpotInfoEnnemy);
	}

	public function showBuildingInfo(s:Spot) {
		if (curTip != null)
			hideBuildingInfo();

		curTip = new Sprite();
		curTip.y = 80;
		mdm.add(curTip, MDP_TIP);

		var b = s.building;

		var tip = new Tooltip();
		curTip.addChild(tip);
		var bld = tiles.getSprite("bld_" + Spot.BUILDING_INFOS[Type.enumIndex(b)].id);
		bld.x = 90;

		var bName = "";
		var bDesc = "";

		switch (b) {
			case Bunker:
				bld.y = 7;
				bName = Text.bld_Bunker_name;
				bDesc = Text.bld_Bunker({_PC: Std.string(Spot.BUNKER_PC)});
			case Watch:
				bld.y = 17;
				bName = Text.bld_Watch_name;
				bDesc = Text.bld_Watch;
			case Fast:
				bld.y = 13;
				bName = Text.bld_Fast_name;
				bDesc = Text.bld_Fast;
			case Rage:
				bld.y = 13;
				bName = Text.bld_Rage_name;
				bDesc = Text.bld_Rage({_PC: Std.string(Spot.RAGE_PC)});
			case MoreSex:
				bld.y = 17;
				bName = Text.bld_MoreSex_name;
				bDesc = Text.bld_MoreSex;
			case Slow:
				bld.y = 17;
				bName = Text.bld_Slow_name;
				bDesc = Text.bld_Slow;
			case Bonus:
				bld.y = 12;
				bName = Text.bld_Bonus_name;
				bDesc = Text.bld_Bonus;
			case Plague:
				bld.y = 7;
				bName = Text.bld_Plague_name;
				bDesc = Text.bld_Plague;
			case Box:
				bld.y = 7;
				bName = "";
				bDesc = Text.bld_Box_Unknown;
			case TinyBox:
				bld.y = 12;
				bName = "";
				bDesc = Text.bld_Box_Unknown;
		}

		// (<i>name : </i>: no italic font in gfx.swf, the name in the font of the text)
		tip.setText(((bName == "") ? "" : (bName + " : ")) + bDesc);

		// the picture of the building between the band and the text
		tip.addChildAt(bld, 1);

		var tw = new mt.fx.Tween(curTip, 0, curTip.y - 70, 0.15);
		tw.curveInOut();
	}

	public function hideBuildingInfo() {
		if (curTip == null)
			return;

		var sp = curTip;
		curTip = null;

		var tw = new mt.fx.Tween(sp, sp.x, sp.y + 100);
		tw.onFinish = function() {
			if (sp.parent != null)
				sp.parent.removeChild(sp);
		};
	}

	public function getRaces(ennemy = false):Array<Race> {
		if (ennemy)
			return [races[1]];
		else
			return [races[0]];
	}

	public static function getSpriteName(r:Race, ?forceDefault = false):String {
		return switch (r) {
			case None: (forceDefault) ? "none" : null;
			case Auk: "auk";
			case Sheep: "sheep";
			case Pig: "pig";
		}
	}

	static public function dist(c0:Coord, c1:Coord) {
		return Math.sqrt((c0.x - c1.x) * (c0.x - c1.x) + (c0.y - c1.y) * (c0.y - c1.y));
	}

	static public function randomProbs(t:Array<Int>):Int {
		var n = 0;
		for (e in t) {
			n += e;
		}
		n = Game.me.random(n);
		var i = 0;

		while (n >= t[i]) {
			n -= t[i];
			i++;
		}

		return i;
	}

	public function getDifficulty():Diff {
		var dfltPop = 80;
		var minPop = 50;

		var lvl = leagueLevel - 1;
		var diff = {
			iaLvl: [2, 2],
			pPop: dfltPop,
			oppPop: Std.int(dfltPop - 5),
			oppSpots: 1,
			mPop: 180,
			lEnd: [7, 11]
		};

		diff.iaLvl[1] += lvl;

		diff.pPop = Std.int(Math.max(minPop, dfltPop - 5 * lvl));

		diff.oppPop = diff.oppPop + (4 + lvl) * lvl;
		if (lvl > 6)
			diff.oppPop = diff.oppPop + 10 * (lvl - 6);

		var i = leagueLevel;
		while (diff.lEnd[0] < 12 && i > 0) {
			diff.lEnd[0]++;
			diff.lEnd[1]--;
			i--;
		}

		return diff;
	}

	// ---------------------------------------------------------------- inputs
	public var mouseX(get, never):Float;
	public var mouseY(get, never):Float;

	inline function get_mouseX():Float
		return Math.max(0, MouseManager.getX());

	inline function get_mouseY():Float
		return Math.max(0, MouseManager.getY());

	// AKApi.getEvent: one event a frame, in the order they were made
	function getEvent():Null<Int> {
		return events.length == 0 ? null : events.shift();
	}

	// the enclosure whose click box (a rectangle around its field, see Spot.clickRect) holds the point of the stage (the
	// last one added is above the others)
	function spotAt(x:Float, y:Float):Null<Spot> {
		if (spots == null)
			return null;
		var i = spots.length;
		while (i-- > 0) {
			var s = spots[i];
			if (s.clickHit(x, y))
				return s;
		}
		return null;
	}

	// The mouse of the click boxes (Spot: MOUSE_DOWN, MOUSE_UP, ROLL_OVER, ROLL_OUT) and of the field (bgClick:
	// MOUSE_DOWN), on the stage of the level (moved by the transitions and the shakes); nothing under the bar of KadoKadeo
	function pollMouse() {
		if (stages.length == 0)
			return;
		var st = stages[stages.length - 1].st;
		var inGame = mouseY < VISIBLE_HEIGHT && mouseX < WIDTH;
		var x = mouseX - st.x;
		var y = mouseY - st.y;
		var s = inGame ? spotAt(x, y) : null;
		if (s != hover) {
			if (hover != null)
				Spot.onRollOut(hover);
			hover = s;
			if (s != null)
				Spot.onRollOver(s);
		}
		if (MouseManager.isButtonJustPressed(MouseManager.BUTTON_LEFT) && inGame) {
			if (s != null)
				events.push(s.id);
			else if (x >= 0 && x < WIDTH && y >= FIELD_Y && y < HEIGHT)
				events.push(0);
		}
		if (MouseManager.isButtonJustReleased(MouseManager.BUTTON_LEFT) && s != null)
			events.push(1000 + s.id);
	}

	// ---------------------------------------------------------------- KadoKadeo
	public function getFrame():Int {
		return frameCount;
	}

	public function isReplayGame():Bool {
		return isReplay;
	}

	// a step of KadoKadeo: 5 frames of the game every 4 steps
	public function update(delta:Float) {
		pollMouse();
		frameAcc += 5;
		while (frameAcc >= 4) {
			frameAcc -= 4;
			flashFrame();
		}
		Flash.display(this, frameAcc / 4);
	}

	// one Flash frame (enterFrame): the events of the mouse are read by the steps that wait for them (Play), the others
	// are lost like the events no frame of Arkadeo read
	function flashFrame() {
		Flash.frameStart(this);
		updateGame();
		if (!Type.enumEq(step, Play))
			events = [];
		frameCount++;
		Flash.frameEnd(this);
		#if debug
		untyped js.Browser.window.__battlesheep = endState();
		#end
	}

	#if debug
	// the state compared between a game and its replay (test bots)
	public function endState():Dynamic {
		return {
			frame: frameCount,
			score: KadoKadeoManager.kkm.score.get(),
			step: Std.string(step),
			level: leagueLevel,
			spots: spots == null ? [] : [
				for (s in spots)
					[s.id, Type.enumIndex(s.owner), s.curPop, s.building == null ? -1 : Type.enumIndex(s.building), s.x, s.y]
			],
			swarms: swarms == null ? [] : [for (s in swarms) [s.from.id, s.to.id, s.pop, Type.enumIndex(s.owner)]],
			selected: selectedSpot == null ? 0 : selectedSpot.id,
			fx: fxm.fxs.length,
			over: over,
		};
	}
	#end

	// AKApi.addScore
	public function addScore(n:Int) {
		if (over)
			return;
		KadoKadeoManager.kkm.addScore(n);
	}

	// AKApi.gameOver(false): the League is never won
	function endGame() {
		if (over)
			return;
		over = true;
		#if debug
		untyped js.Browser.window.__over = endState();
		#end
		KadoKadeoManager.kkm.gameOver({});
	}

	static function findSheets():Array<Dynamic> {
		var sheets = [];
		var res = untyped PIXI.Loader.shared.resources;
		for (k in Reflect.fields(res)) {
			var r = Reflect.field(res, k);
			var url:String = r.url != null ? r.url : k;
			if (r.spritesheet != null && url.indexOf("/battlesheep-0.json") >= 0)
				sheets.push(r.spritesheet);
		}
		return sheets;
	}

	// the shaders of the filters used during the game, compiled now (a freeze of 10-80 ms otherwise)
	function warmShaders() {
		var renderer:Dynamic = KadoKadeoManager.kkm.renderer;
		var holder = new pixi.core.display.Container();
		var fl:Array<BitmapFilter> = [new ColorMatrixFilter(new mt.flash.ColorMatrix().matrix)];
		for (f in fl) {
			var d = new Shape();
			d.graphics.beginFill(0xFFFFFF);
			d.graphics.drawRect(0, 0, 8, 8);
			d.graphics.endFill();
			d.filters = [f];
			holder.addChild(d.node);
		}
		var rt:Dynamic = (cast pixi.core.textures.RenderTexture : Dynamic).create({width: 32, height: 32});
		renderer.render(holder, {renderTexture: rt, clear: true});
		holder.destroy({children: true});
		rt.destroy(true);
	}

	public function destroy():Void {
		if (onPointerDown != null) {
			var canvas:Dynamic = KadoKadeoManager.kkm.canvas;
			if (canvas != null)
				canvas.removeEventListener("pointerdown", onPointerDown);
			onPointerDown = null;
		}
		over = true;
		if (spots != null)
			for (s in spots)
				s.unselect();
		if (tiles != null)
			tiles.disposeColours();
		resetStatics();
		node.mask = null;
		if (gameMask.parent != null)
			gameMask.parent.removeChild(gameMask);
		gameMask.destroy();
		if (node.parent != null)
			node.parent.removeChild(node);
		node.destroy({children: true});
	}

	// statics of the game: one page plays several games and replays
	static function resetStatics() {
		Flash.reset();
		Flash.roundMoving = true;
		BitmapData.gpuScaleMode = 0;
		mt.fx.Fx.DEFAULT_MANAGER = null;
		DSprite.ALL = new List();
		me = null;
	}
}
