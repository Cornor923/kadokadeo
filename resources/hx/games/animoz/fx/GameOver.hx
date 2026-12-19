package animoz.fx;

// The board full without a combo: the animals burst one a frame, then the end of the game
class GameOver extends mt.fx.Sequence {
	public function new() {
		super();
	}

	override function update() {
		super.update();
		var ball = Game.me.balls.pop();
		if (ball == null) {
			kill();
			Game.me.endGame();
		} else {
			ball.burst();
		}
	}
}
