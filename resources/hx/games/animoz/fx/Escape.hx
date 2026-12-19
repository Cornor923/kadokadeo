package animoz.fx;

import animoz.fx.TweenEnt.TweenFx;

// An animal of a combo jumps to the right of the board and runs out of it. Where it lands is the gameplay random: the
// length of the jump is the time the next wave waits for (endJump)
class Escape extends mt.fx.Sequence {
	var ball:animoz.ent.Ball;
	var vx:Float;
	var acc:Float;
	var wait:Int;

	public var endJump:Void->Void;

	public function new(b:animoz.ent.Ball, wait = 0) {
		super();
		ball = b;
		this.wait = wait;
	}

	function init() {
		Game.me.dm.add(ball.root, Game.DP_ENTS_FLY);
		var e = new TweenEnt(ball, Cs.WIDTH - (80 + Seed.rand() * 40), ball.y + (Seed.rand() * 2 - 1) * 40, 100);
		e.addFx(FLYING_PARTS);
		e.addFx(TWINKLE);
		e.addFx(UP_DOWN(ball));
		e.onFinish = run;
		//
		var e = new mt.fx.ShockWave(20, 50, 0.1);
		e.setPos(ball.root.x, ball.root.y);
		Game.me.dm.add(e.root, Game.DP_GROUND);
		//
		nextStep();
	}

	function run() {
		if (endJump != null)
			endJump();
		nextStep();
		acc = 0.2 + Seed.randVfx() * 0.7;
		vx = acc * 3;
		ball.bounce = true;
	}

	override function update() {
		super.update();
		switch (step) {
			case 0:
				if (timer > wait)
					init();
			case 2:
				ball.x += vx;
				ball.updatePos();
				vx += acc;
				if (ball.x > Cs.WIDTH + Cs.SQ) {
					ball.kill();
					kill();
				}
		}
	}
}
