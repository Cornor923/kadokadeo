package overdrive.entities;

import overdrive.ui.Fx;
import overdrive.ui.Hint;

// The helmet (a new car) and the overdrive
class Bonus extends Entity {
	static inline var BASE_DURATION = 60;

	public var hint:Hint;

	var yTarget:Float;
	var yOrigin:Float;
	var duration:Int;

	public function new(type:ObjectType) {
		super(type);
		// (drawn with its outline in the sheet)
		setPicture(type == OArmor ? "bonus_repair" : "bonus_od", 48, 48);
		dy = Game.SPEED;
		yOrigin = yTarget = Game.HEI * 0.2 + Game.sign() * Game.random(60);
		duration = -1;
	}

	override public function update(?ground:GroundType) {
		var sy = getScreenPos().y;
		var time = Std.int(BASE_DURATION * Game.RATIO);
		if (duration > 0) {
			duration--;
			if (duration < 20)
				visible = Math.floor(duration / 2) % 2 == 0;
			else
				Fx.instance.shine(center.x, center.y, dy, duration / time);
			if (duration == 0) {
				kill();
				return;
			}
		} else if (sy > -50 && sy < Game.HEI)
			Fx.instance.shine(center.x, center.y, dy);

		if (Math.abs(yTarget - sy) < 5) {
			if (duration == -1) {
				dy = 0;
				duration = time;
			}
			yTarget = yOrigin + Game.random(10) * Game.sign();
		} else
			dy = Math.min(Game.SPEED, (yTarget - sy) * 0.15);

		super.update(ground);

		if (hint != null) {
			hint.update();
			if (getScreenPos().y > 0) {
				hint.alpha *= 0.9;
				if (hint.alpha < 0.1)
					removeHint();
			}
		}
	}

	public function use(player:Player) {
		if (type == OArmor)
			player.heal();
		else if (!player.isOD) {
			player.overdrive += Std.int(Player.MAXIMUM_OVERDRIVE / 3);
			if (player.overdrive < Player.MAXIMUM_OVERDRIVE) {
				var level = Level.instance;
				Fx.instance.text(Std.int(player.overdriveRatio * 100) + "% OVERDRIVE", Game.COL_BLUE, 60, Game.WID / 2 - level.container.x,
					Game.HEI / 2 - level.container.y - 24);
			}
		}
		// the others of its type go with it
		Level.instance.killBonuses(type, this);
		kill();
	}

	function removeHint() {
		if (hint != null)
			hint.detach();
		hint = null;
	}

	public function kill() {
		removeHint();
		Level.instance.killEntity(this);
	}
}
