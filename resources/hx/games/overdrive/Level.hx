package overdrive;

import overdrive.entities.Bonus;
import overdrive.entities.BulletImpact;
import overdrive.entities.Drop;
import overdrive.entities.Dropper;
import overdrive.entities.Entity;
import overdrive.entities.Explosion;
import overdrive.entities.Obstacle;
import overdrive.entities.Oil;
import overdrive.entities.Player;
import overdrive.entities.Rail;
import overdrive.entities.Shooter;
import overdrive.entities.Shot;
import overdrive.entities.WarningShot;
import overdrive.ui.Dashboard;
import overdrive.ui.Fx;
import overdrive.ui.Hint;

class Level extends Sprite {
	public static var instance:Level;

	public static inline var ROAD_DEPTH = 0;
	public static inline var FLOOR_DEPTH = 10;
	public static inline var VEHICLES_DEPTH = 20;
	public static inline var HELICO_DEPTH = 25;
	public static inline var FX_DEPTH = 40;

	public static var gridSize:Rectangle;

	var dm:DepthManager;

	public var gameIsOver:Bool;
	public var container:Sprite;

	var UIContainer:Sprite;

	public var road:Road;
	public var roadBD:BitmapData;
	public var roadB:Bitmap;
	// the size of the map of the road, in pixels
	public var roadWidth:Int;
	public var roadHeight:Int;

	public var baseObjects:RandList<ObjectType>;

	var bloodB:Bitmap;
	var flash:Sprite;

	public var player:Player;

	var dashboard:Dashboard;
	var entities:List<Entity>;
	var grid:Map<Int, List<Entity>>;
	var scroll:Int;

	public var level:Int; // Difficulty level

	var nextScore:Int; // Score to reach to increment level
	var allowedShooters:Int;
	var mouseTimer:Bool;
	var justClicked:Bool;

	public function new() {
		super();
		instance = this;
	}

	public function init() {
		gameIsOver = false;
		scroll = 0;
		level = 0;
		allowedShooters = 1;
		nextScore = Data.levelScore(level);

		// decor
		baseObjects = new RandList<ObjectType>();
		baseObjects.add(ORock, 3);
		baseObjects.add(OCrack, 6);
		baseObjects.add(OSkull, 1);

		container = new Sprite();
		addChild(container);
		// (HARDLIGHT in the original: its picture is made for this SCREEN, exactly the same)
		var light = new Bitmap("light");
		light.scaleX = Game.WID / light.width;
		light.blendMode = BlendMode.SCREEN;
		addChild(light);
		UIContainer = new Sprite();
		addChild(UIContainer);

		dm = new DepthManager(container);
		for (i in [ROAD_DEPTH, FLOOR_DEPTH, VEHICLES_DEPTH, HELICO_DEPTH, FX_DEPTH])
			dm.getPlan(i);

		RoadEngine.init();
		new Fx(dm);

		entities = new List<Entity>();
		grid = new Map();
		player = new Player();

		// ROAD
		road = new Road();
		RoadEngine.addSlice(road, level, true);
		for (i in 0...3)
			RoadEngine.addSlice(road, level);
		var ts = Game.TILE_SIZE;
		var map = road.getBD();
		gridSize = new Rectangle(0, 0, Math.ceil(map.width * ts / Game.GRID_SIZE), Math.ceil(map.height * ts / Game.GRID_SIZE));
		roadWidth = map.width * ts;
		roadHeight = map.height * ts;
		// (a row more than the original, under the screen: seen while the road slides from the row before)
		roadBD = new BitmapData(roadWidth, roadHeight + ts, false);
		roadB = new Bitmap(roadBD);
		dm.add(roadB, ROAD_DEPTH);
		container.x = (Game.WID - roadWidth) / 2;
		container.y = Game.HEI - roadHeight;
		RoadEngine.drawGround(map, roadBD, map.height - 1, map.height);
		for (i in 1...map.height + 1)
			RoadEngine.renderPart(road, roadBD, map.height - i);

		player.x = roadWidth / 2;
		player.y = roadHeight - Game.HEI / 4;
		dm.add(player, VEHICLES_DEPTH);

		// UI
		dashboard = new Dashboard();
		dashboard.y = Game.HEI;
		UIContainer.addChild(dashboard);

		// the red border of the overheat (6 px per pixel)
		bloodB = new Bitmap("overheat");
		bloodB.scaleX = bloodB.scaleY = 6;
		bloodB.visible = false;
		addChild(bloodB);

		flash = new Sprite();
		flash.graphics.beginFill(0xFFFFFF);
		flash.graphics.drawRect(0, 0, Game.WID, Game.HEI);
		flash.graphics.endFill();

		mouseTimer = false;
		justClicked = false;
	}

	public function update() {
		if (gameIsOver)
			return;

		// Scroll road
		scroll += Game.SPEED;
		roadB.y += Game.SPEED;
		while (scroll >= Game.TILE_SIZE) {
			scroll -= Game.TILE_SIZE;
			if (road.scroll(1)) {
				roadB.shift(0, -Game.TILE_SIZE);
				if (!KadoKadeoManager.kkm.headless)
					roadBD.scroll(0, Game.TILE_SIZE);
				RoadEngine.renderPart(road, roadBD);
			}
		}

		// Player input
		if (player.ctrlLock == 0) {
			var d = Game.MOUSE_MODE ? mouseControls() : keyboardControls();
			if (d.x != 0)
				player.dx = d.x;
			if (d.y != 0)
				player.dy = d.y;
		}

		// Detect if player is on sand
		var gt = getGroundType(player.center.x, player.center.y);
		if (gt == Sand) {
			dashboard.shake();
			player.doOverheat();
			if (Seed.randomVfx(100) < 33) {
				var gray = RoadEngine.land == "b";
				Fx.instance.sandTex(player.x - 12, player.bottomRight.y, 1, gray);
				Fx.instance.sandTex(player.x + 12, player.bottomRight.y, -1, gray);
			}
			player.dragSand = Player.MAX_DRAG_SAND;
		} else
			dashboard.y = Game.HEI;

		// Player update
		removeFromGrid(player);
		player.update(gt);
		player.x = MathEx.clamp(player.x, player.w / 2 + 4, roadWidth - player.w / 2 - 4);
		player.y = MathEx.clamp(player.y, roadHeight - Game.HEI + 4 - player.offset.y, roadHeight - player.h - 4 - player.offset.y);
		addToGrid(player);

		bloodB.visible = player.overheat < Player.MAXIMUM_OVERHEAT;
		bloodB.alpha = player.overheatRatio;

		if (flash.parent != null) {
			if (flash.alpha > 0)
				flash.alpha = 0;
			else
				flash.detach();
		}

		// Update entities
		for (e in entities)
			updateEntity(e);

		// Collisions
		if (player.health > 0)
			checkCollisions();

		// Center cam on player
		var cx = MathEx.clamp(Game.WID / 2 - player.center.x, -(roadWidth - Game.WID), 0);
		if (Math.abs(container.x - cx) < 0.1)
			container.x = cx;
		else
			container.x -= (container.x - cx) * 0.1;

		Fx.instance.update();
		dashboard.update(-player.speedRatio, player.overheatRatio, player.overdriveRatio);

		Game.me.addScore(Std.int(12 * player.scoreMod));

		// Reached next score
		if (Game.me.score() >= nextScore) {
			level += 2;
			nextScore += Data.levelScore(level);
			Game.setRatio(Game.RATIO + 0.03);
			road.upDifficulty();
		}
	}

	function updateEntity(e:Entity) {
		removeFromGrid(e);
		if (e.needGroundType)
			e.update(getGroundType(e.x + e.w / 2 + e.offset.x, e.y + e.h / 2 + e.offset.y));
		else
			e.update();
		if (e.y > roadHeight + 100) {
			killEntity(e);
			return;
		}
		var o = Std.downcast(e, Obstacle);
		if (o != null && e.colliding && e.protection == 0)
			checkCollisionsEntity(o);
		if (!e.dead && e.colliding)
			addToGrid(e);

		// Check avoid
		if (o == null || !o.canAvoid || !e.colliding || e.protection != 0 || o.behaviour != Leader)
			return;
		var c = e.center;
		if (getGroundType(c.x, c.y) == Sand || getColliding(e, 0, -100, true, true).length > 0) {
			var dist = 48;
			var xTargets = [];
			for (d in [dist, -dist])
				if (getGroundType(c.x + d, e.y - dist) == Asphalt && getColliding(e, d, -dist).length == 0)
					xTargets.push(c.x + d);
			if (xTargets.length == 0)
				xTargets.push(c.x >= roadWidth / 2 ? c.x - dist : c.x + dist);
			o.avoid(xTargets[Game.random(xTargets.length)]);
		}
	}

	// ---------------------------------------------------------------- controls
	function message(txt:String) {
		Fx.instance.plainText(txt, 0xFFFFFF, 14, Game.WID / 2 - container.x, 10 - container.y);
	}

	// the car follows the mouse, a click starts the overdrive, an arrow gives the hand back to the keyboard
	function mouseControls():{x:Int, y:Int} {
		var dx = 0;
		var dy = 0;
		var pos = player.getScreenPos();
		var mx = Game.me.mouseX() - Std.int(pos.x + player.w / 2 + player.offset.x);
		var my = Game.me.mouseY() - Std.int(pos.y + player.h / 2 + player.offset.y);
		var fast = Std.int(Game.SPEED * 0.5);
		var slow = Std.int(Game.SPEED * 0.25);
		if (mx < -32)
			dx -= fast;
		else if (mx < -16)
			dx -= slow;
		if (mx > 32)
			dx += fast;
		else if (mx > 16)
			dx += slow;
		if (my < -40)
			dy -= fast;
		if (my > 40)
			dy += fast;

		if (Game.me.clicked && !justClicked && !player.isOD)
			player.startOD();
		if (isDown(KeyboardManager.LEFT) || isDown(KeyboardManager.RIGHT) || isDown(KeyboardManager.UP) || isDown(KeyboardManager.DOWN)) {
			Game.MOUSE_MODE = false;
			mouseTimer = false;
			message(Text.mouseModeOff);
		}
		return {x: dx, y: dy};
	}

	// two clicks within a second: the mouse mode
	function keyboardControls():{x:Int, y:Int} {
		var dx = 0;
		var dy = 0;
		if ((isDown(KeyboardManager.SPACE) || isDown(KeyboardManager.CONTROL)) && !player.isOD)
			player.startOD();
		var fast = Std.int(Game.SPEED * 0.5);
		if (isDown(KeyboardManager.LEFT))
			dx -= fast;
		if (isDown(KeyboardManager.RIGHT))
			dx += fast;
		if (isDown(KeyboardManager.UP))
			dy -= fast;
		if (isDown(KeyboardManager.DOWN))
			dy += fast;

		if (!Game.me.clicked)
			justClicked = false;
		else if (!justClicked) {
			justClicked = true;
			if (mouseTimer) {
				Game.MOUSE_MODE = true;
				message(Text.mouseModeOn);
				FTimer.delay(() -> justClicked = false, 3);
			} else {
				mouseTimer = true;
				FTimer.delay(() -> mouseTimer = false, 30);
				message(Text.mouseModeClick);
			}
		}
		return {x: dx, y: dy};
	}

	static inline function isDown(k:Int):Bool
		return KeyboardManager.isDown(k);

	// ---------------------------------------------------------------- grid
	function removeFromGrid(v:Entity) {
		for (k in v.getKeys()) {
			var l = grid.get(k);
			if (l != null)
				while (l.remove(v)) {}
		}
	}

	function addToGrid(v:Entity) {
		if (!v.colliding)
			return;
		for (k in v.getKeys()) {
			var l = grid.get(k);
			if (l == null)
				grid.set(k, l = new List<Entity>());
			else
				while (l.remove(v)) {}
			l.add(v);
		}
	}

	function getGroundType(x:Float, y:Float):GroundType {
		return switch (road.getBD().getPixel(Std.int(x / Game.TILE_SIZE), Std.int(y / Game.TILE_SIZE)) & 0xFF0000) {
			case RoadEngine.SAND_COLOR: Sand;
			case RoadEngine.ROAD_COLOR: Asphalt;
			default: Unknown;
		}
	}

	public function getColliding(v:Entity, xOffset:Int = 0, yOffset:Int = 0, ignoreSameType:Bool = false, ignoreBonuses:Bool = false,
			onlyBonuses:Bool = false):List<Entity> {
		var cl = new List<Entity>();
		for (k in v.getKeys(xOffset, yOffset)) {
			var l = grid.get(k);
			if (l == null)
				continue;
			for (e in l) {
				// doesn't collide with itself or the player
				if (e == v || e == player || (ignoreSameType && e.type == v.type))
					continue;
				var bonus = Std.isOfType(e, Bonus);
				if (ignoreBonuses && bonus)
					continue;
				// (a protected player still takes the bonuses and hits the rails)
				if (onlyBonuses && !bonus && !Std.isOfType(e, Rail))
					continue;
				if (!Lambda.has(cl, e))
					cl.add(e);
			}
		}
		return cl;
	}

	// ---------------------------------------------------------------- collisions
	function checkCollisions() {
		var cl = getColliding(player, 0, 0, false, false, player.protection != 0);
		if (cl.length == 0)
			return;
		removeFromGrid(player);
		for (e in cl) {
			var c = e.center;
			var right = player.center.x > c.x;
			if (Std.isOfType(e, Bonus))
				(cast e : Bonus).use(player);
			else if (Std.isOfType(e, Rail)) {
				var side = 1;
				if (player.center.x < c.x)
					player.x = e.topLeft.x - player.w - player.offset.x;
				else if (player.x > e.x) {
					player.x = e.bottomRight.x - player.offset.x;
					side = -1;
				}
				player.dx = 0;
				// Grind on the rail
				if (player.y > e.y)
					player.doGrind(Std.int(30 / Game.RATIO), side);
			} else if (Std.isOfType(e, Shot)) {
				player.dx = Game.SPEED * 0.5 * (cast e : Shot).direction;
				player.ctrlLock = 15;
				player.hit();
				e.colliding = false;
				cancelShots();
				doFlash();
			} else if (Std.isOfType(e, Drop)) {
				player.dx = Game.SPEED * 0.4 * (right ? 1 : -1);
				player.ctrlLock = 10;
				player.hit();
				killEntity(e);
				doFlash();
				addExplosion(c.x, c.y, e.dx, e.dy, 0, true);
			} else if (Std.isOfType(e, Oil))
				player.loseControl(Std.int(30 / Game.RATIO));
			else if (Std.isOfType(e, Obstacle) || Std.isOfType(e, Dropper)) {
				var o = Std.downcast(e, Obstacle);
				if (player.isOD || o == null || !o.monster)
					e.selfDestruct(right ? -1 : 1);
				player.hit();
				doFlash();
				// Points
				var pts = 981 + Game.random(19);
				var size = 36;
				if (o == null) {
					pts *= 4;
					size = 48;
				} else if (e.version == 666) {
					pts *= 2;
					size = 42;
				}
				Game.me.addScore(pts);
				Fx.instance.text("+" + pts, 0xFFFFFF, size, c.x, e.topLeft.y - size / 2);
			}
		}
		addToGrid(player);
	}

	function checkCollisionsEntity(o:Obstacle) {
		var cl = getColliding(o);
		if (cl.length == 0)
			return;
		removeFromGrid(o);
		for (e in cl) {
			if (Std.isOfType(e, Rail))
				o.selfDestruct();
			else if (Std.isOfType(e, Oil))
				o.loseControl(Std.int(30 / Game.RATIO));
			else if (Std.isOfType(e, Shot))
				o.selfDestruct((cast e : Shot).direction);
			else if (Std.isOfType(e, Drop)) {
				var c = e.center;
				o.selfDestruct(o.center.x > c.x ? 1 : -1);
				killEntity(e);
				addExplosion(c.x, c.y, e.dx, e.dy, 0, true);
			} else if (Std.isOfType(e, Obstacle)) {
				var other:Obstacle = cast e;
				if (other.monster && o.monster) {
					if (o.center.y > e.center.y)
						e.selfDestruct();
					else
						o.selfDestruct();
				} else {
					if (!other.monster)
						e.selfDestruct();
					if (!o.monster)
						o.selfDestruct();
				}
			} else if (Std.isOfType(e, Dropper))
				o.selfDestruct();
		}
		if (o.colliding)
			addToGrid(o);
	}

	// the shots and the lines of sight all stop (a hit on the player)
	function cancelShots() {
		for (e in Lambda.array(entities)) {
			if (Std.isOfType(e, Shot))
				(cast e : Shot).cancel();
			else if (Std.isOfType(e, WarningShot))
				(cast e : WarningShot).cancel();
		}
	}

	public function killBonuses(type:ObjectType, but:Bonus) {
		for (e in Lambda.array(entities))
			if (e != but && e.type == type)
				(cast e : Bonus).kill();
	}

	public function addExplosion(x:Float, y:Float, dx:Float, dy:Float, size:Int, hole:Bool = false) {
		var e = new Explosion(size);
		e.x = x - e.w / 2;
		e.y = y - e.h / 2;
		e.dx = dx;
		e.dy = dy;
		spawnEntity(e, false);
		if (hole)
			paint("hole_" + (Seed.randomVfx(3) + 1), x, y);
	}

	function doFlash() {
		if (player.isOD)
			return;
		flash.alpha = 1;
		UIContainer.addChild(flash);
		flash.snap();
	}

	// ---------------------------------------------------------------- road and entities
	public function paint(frame:String, x:Float, y:Float) {
		if (!KadoKadeoManager.kkm.headless)
			Frames.draw(roadBD, frame, x, y);
	}

	public function paintMultiply(frame:String, x:Float, y:Float) {
		if (!KadoKadeoManager.kkm.headless)
			Frames.multiply(roadBD, frame, x, y);
	}

	public function spawnEntity(e:Entity, adaptY:Bool = true) {
		if (adaptY)
			e.y += roadB.y - Game.SPEED;

		if (Std.isOfType(e, Dropper)) {
			if (getCount(Dropper) > 0) {
				e.destroy();
				return;
			}
			(cast e : Dropper).init(roadHeight - Game.HEI);
		} else if (Std.isOfType(e, Shooter)) {
			if (allowedShooters <= 0) {
				e.destroy();
				return;
			}
			allowedShooters--;
			(cast e : Shooter).init(roadHeight - Game.HEI);
		} else if (Std.isOfType(e, Rail)) {
			// the stripes before a rail
			var ty = Std.int(e.y + e.h + Game.TILE_SIZE);
			for (i in 0...7) {
				paint(i == 0 ? "zebra_top" : i == 6 ? "zebra_bottom" : "zebra", Std.int(e.x + 16), ty);
				ty += 32;
			}
		} else if (Std.isOfType(e, Bonus)) {
			var h = new Hint(e.center.x);
			h.y = -container.y + 10;
			dm.add(h, FX_DEPTH);
			(cast e : Bonus).hint = h;
		}
		dm.add(e, e.layer);
		entities.add(e);
	}

	public function setAllowedShooters(v:Int) {
		if (getCount(Shooter) == 0)
			allowedShooters = v;
	}

	public function killEntity(e:Entity) {
		if (e.dead)
			return;
		if (e.colliding)
			removeFromGrid(e);
		entities.remove(e);
		e.detach();
		e.destroy();
	}

	function getCount(type:Class<Entity>):Int {
		return Lambda.count(entities, e -> Std.isOfType(e, type));
	}

	public function gameOver() {
		gameIsOver = true;
		Game.me.gameOver();
	}

	public function destroy() {
		road.destroy();
		roadB.bitmapData = null;
		roadBD.dispose();
	}

	#if debug
	// state compared between a game and its replay (test harness)
	public function debugState():Dynamic {
		var h = 0;
		for (e in entities)
			// (what is only for the eye left out)
			if (!Std.isOfType(e, BulletImpact) && !Std.isOfType(e, Explosion))
				h = (h * 31 + Math.round(e.x * 20) * 7 + Math.round(e.y * 20)) | 0;
		return {
			level: level,
			ratio: Math.round(Game.RATIO * 100),
			x: player.x,
			y: player.y,
			health: player.health,
			overheat: player.overheat,
			overdrive: player.overdrive,
			od: player.isOD,
			camera: container.x,
			entities: entities.length,
			pos: h,
		};
	}
	#end
}
