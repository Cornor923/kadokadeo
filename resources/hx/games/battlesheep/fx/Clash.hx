package battlesheep.fx;

import mt.deepnight.SpriteLib;
import battlesheep.Game;
import battlesheep.Game.Coord;
import battlesheep.Spot;

typedef LocalClash = {
	var coord:Coord;
	var duration:Int;
	var nextPart:Int;
	var avCoords:Array<Coord>;
	var curClouds:Array<mt.fx.Part<DSprite>>;
}

// The fight in an enclosure taken by the other side: clouds and hits (pictures only, the effects random).
class Clash {
	static var DEFAULT_DURATION = 25;
	static var DEFAULT_SHAKE = 5;
	static var MIN_DIST = 15;

	var spot:Spot;
	var nextShake:Int;
	var lclashes:Array<LocalClash>;

	public function new(s:Spot) {
		spot = s;
		nextShake = DEFAULT_SHAKE;
		lclashes = new Array();
	}

	public function touch(from:Coord) {
		for (lc in lclashes) {
			if (Game.dist(lc.coord, from) < MIN_DIST) {
				lc.duration = DEFAULT_DURATION;
				return;
			}
		}

		initLocal(from);
	}

	public function initLocal(from:Coord) {
		var lc:LocalClash = {
			coord: from,
			duration: DEFAULT_DURATION,
			nextPart: 5 + Seed.randomVfx(5),
			avCoords: [],
			curClouds: []
		};

		if (spot.size == 0)
			lc.coord = spot.getCoord();

		var c = {x: lc.coord.x - (lc.coord.x - spot.x) / 3, y: lc.coord.y - (lc.coord.y - spot.y) / 3};
		var md = 9; // dist min
		var delta = 12; // random

		lc.avCoords.push(c);
		lc.avCoords.push({x: c.x + md + Seed.randomVfx(delta), y: c.y + md + Seed.randomVfx(delta)});
		lc.avCoords.push({x: c.x - md - Seed.randomVfx(delta), y: c.y + md + Seed.randomVfx(delta)});
		lc.avCoords.push({x: c.x + md + Seed.randomVfx(delta), y: c.y - md - Seed.randomVfx(delta)});
		lc.avCoords.push({x: c.x - md - Seed.randomVfx(delta), y: c.y - md - Seed.randomVfx(delta)});

		for (i in 0...3)
			makeCloud(lc);

		lclashes.push(lc);
	}

	public function makeCloud(lc:LocalClash) {
		if (lc.avCoords.length == 0)
			return;

		var cc = lc.avCoords[Seed.randomVfx(Std.int(Math.min(1, lc.avCoords.length - 1)))]; // choose coord
		lc.avCoords.remove(cc);

		var cloud = Game.me.tiles.getSpriteAnimated("cloud_" + Seed.randomVfx(3), "cloud_anim");
		cloud.offsetAnimFrame();

		cloud.x = cc.x;
		cloud.y = cc.y;

		switch (Seed.randomVfx(3)) {
			case 0: // nothing to do
			case 1: cloud.scaleX = cloud.scaleY = 1.25;
			case 2: cloud.scaleX = cloud.scaleY = 1.5;
		}

		Game.me.dm.add(cloud, Game.DP_FX);

		var p = new mt.fx.Part(cloud);
		p.timer = 25 + Seed.randomVfx(15);
		p.fadeType = 1;

		p.onFinish = function() {
			lc.avCoords.push({x: p.x, y: p.y});
			p.root.destroy();
			lc.curClouds.remove(p);
		};

		lc.curClouds.push(p);
	}

	function addPart(lc:LocalClash) {
		var delta = 5;
		var sp:DSprite = null;
		if (Seed.randomVfx(5) == 0) {
			sp = Game.me.tiles.getSpriteAnimated("clash_" + Game.getSpriteName(spot.owner), "clash_anim", 1);
			sp.fl_killOnEndPlay = true;
			delta = 0;
		} else {
			sp = Game.me.tiles.getSpriteAnimated("hit", "hit_anim", 1);
			sp.fl_killOnEndPlay = true;

			switch (Seed.randomVfx(3)) {
				case 0: sp.scaleX = sp.scaleY = 1.25;
				case 1: sp.scaleX = sp.scaleY = 1.5;
				case 2: sp.scaleX = sp.scaleY = 2.0;
			}
		}

		Game.me.dm.add(sp, Game.DP_FX_2);

		var cloud = lc.curClouds[Seed.randomVfx(lc.curClouds.length)];

		// (no cloud left: the hit where the clash began; Flash stopped the frame on the null cloud)
		var cx = cloud != null ? cloud.x : lc.coord.x;
		var cy = cloud != null ? cloud.y : lc.coord.y;
		sp.x = cx + Seed.randomVfx(delta) * (Seed.randomVfx(2) * 2 - 1);
		sp.y = cy + Seed.randomVfx(delta) * (Seed.randomVfx(2) * 2 - 1);
		sp.rotation = Seed.randVfx();

		lc.nextPart = 10 + Seed.randomVfx(10);
	}

	public function update() {
		var newCloudProb = [0, 20, 5, 1, 1, 1];

		for (lc in lclashes.copy()) {
			lc.duration--;

			if (lc.avCoords.length > 0 && Seed.randomVfx(newCloudProb[lc.avCoords.length]) == 0)
				makeCloud(lc);

			lc.nextPart--;
			if (lc.nextPart <= 0)
				addPart(lc);

			if (lc.duration <= 0)
				lclashes.remove(lc);
		}

		nextShake--;
		if (nextShake <= 0) {
			spot.shakeAnimals();
			nextShake = DEFAULT_SHAKE;
		}

		if (lclashes.length == 0)
			kill();
	}

	public function kill() {
		if (spot.clash == this)
			spot.clash = null;
	}
}
