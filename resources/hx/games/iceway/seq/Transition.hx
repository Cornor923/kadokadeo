package iceway.seq;

// The screens between the levels: the intro of the first level, the score of a level, then the circle that shows the
// level from the girl. AKApi.isClicked(Game.me / blackMask): a click in the game, or a key (Game.isSkipped).
class Transition extends mt.fx.Sequence {
	public static inline var OUT = 0;
	public static inline var WAIT = 1;
	public static inline var VANISH = 2;
	public static inline var IN = 3;

	var blackMask:Sprite;
	var scoreView:iceway.gfx.ScoreScreen;
	var introView:iceway.gfx.IntroScreen;
	var wait:Int;

	// (Arkadeo HTML5 port) onHidden (the generation of the level, heavy) called a few frames later than the screen that
	// hides it, so that the screen is shown first; -1: none
	var genDelay:Int = -1;

	// (KadoKadeo, the choice of the player of the port) the intro of the first level waits for a click: the original went
	// on by itself after its 300 frames
	var holdIntro:Bool = false;

	public var onHidden:Void->Void;

	public function new() {
		super();
	}

	public function init() {
		if (Game.me.gameLevel == 0) {
			drawBlackMask();
			showIntro();
			setStep(WAIT);
			genDelay = 3;
			holdIntro = true;
			introView.toFront();
		} else {
			wait = 25;
			setStep(OUT, 0.1);
		}
	}

	function showIntro() {
		var root = Game.me;
		//
		introView = new iceway.gfx.IntroScreen();
		// (setText: the fields with filters drawn with them)
		introView.setText("_intro1TF", Lang.level_intro_1);
		introView.setText("_intro2TF", Lang.level_intro_2);
		introView.setText("_intro3TF", Lang.level_intro_3);
		introView.setText("_intro4TF", Lang.level_intro_4);
		introView.setText("_labelTF", Lang.intro_start);
		//
		root.addChild(introView);
		//
		wait = 120;
	}

	function showScore() {
		var root = Game.me;
		var infos = root.levelInfos;
		//
		scoreView = new iceway.gfx.ScoreScreen();
		scoreView.setText("_titleTF", Lang.level_cleared);
		scoreView.setText("_levelTF", Lang.prochain_niveau({_level: infos._nextLevel}));
		scoreView.setText("_pointsTF", Lang.level_points({_points: infos._score}));
		scoreView.setText("_bonusResetTF", Lang.bonus_orientation_points({_points: infos._bonusReset}));
		scoreView.setText("_bonusPerfectTF", Lang.bonus_perfect_points({_points: infos._bonusPerfect}));
		//
		root.addChild(scoreView);
		//
		wait = 120;
	}

	// (GM_LEAGUE: the vanish of the screen)
	public function levelInit() {
		var cb = setStep.bind(VANISH);
		//
		if (Game.me.gameLevel == 0) {
			wait = 300;
		}
		//
		cb();
	}

	function drawBlackMask() {
		if (blackMask != null) {
			return;
		}

		blackMask = new Sprite();
		blackMask.graphics.beginFill(0);
		blackMask.graphics.drawRect(0, 0, Lib.STAGE_WIDTH, Lib.STAGE_HEIGHT);
		blackMask.graphics.endFill();
		Game.me.addChild(blackMask);
	}

	// (the screens of the transition over the game: nothing under them can be clicked, Game.pollInputs)
	public function covers():Bool {
		return !dead && blackMask != null && blackMask.parent != null
			&& Game.me.getChildIndex(blackMask) > Game.me.getChildIndex(Game.me.container)
			|| (introView != null && introView.parent != null)
			|| (scoreView != null && scoreView.parent != null);
	}

	override public function setStep(step:Int, ?spc:Float) {
		super.setStep(step, spc);
		switch (step) {
			case OUT:
				drawBlackMask();
				blackMask.alpha = 0;
			case IN:
				drawBlackMask();
				var ox = Game.me.gameContainer.x;
				var oy = Game.me.gameContainer.y;
				var pos = Lib.getCoord_XY(Game.me.player.cell.x, Game.me.player.cell.y, true);
				var fx = new CircleTransition(Game.me.container, 50, Std.int(pos.x + ox), Std.int(pos.y + oy));
				fx.onFinish = end;
				Game.me.swapChildren(Game.me.container, blackMask);
		}
	}

	override public function update() {
		// (Arkadeo HTML5 port) the generation, behind the screen shown
		if (genDelay >= 0) {
			if (genDelay == 0 && onHidden != null)
				onHidden();
			genDelay--;
		}
		if (holdIntro) {
			// (the level made: its vanish waits for the click, then goes on like a click of the original)
			if (step == VANISH && Game.me.isSkipped()) {
				holdIntro = false;
				wait = 0;
			}
			return;
		}
		if (--wait >= 0) {
			if (Game.me.isSkipped())
				wait = 0;
			else if (blackMask != null && Game.me.isSkipped())
				wait = 0;

			return;
		}
		//
		super.update();
		switch (step) {
			case OUT:
				blackMask.alpha = coef;
				if (coef == 1) {
					showScore();
					setStep(WAIT);
					// (Arkadeo HTML5 port) onHidden a few frames later, behind the score shown
					genDelay = 3;
				}
			case IN:
			case VANISH:
				setStep(WAIT);
				var view:Sprite = scoreView == null ? introView : scoreView;
				var fx = new mt.fx.Vanish(view, 20, 10, true);
				fx.onFinish = setStep.bind(IN);
		}
	}

	function end() {
		Game.me.removeChild(blackMask);
		if (introView != null && introView.parent != null)
			introView.parent.removeChild(introView);
		if (scoreView != null && scoreView.parent != null)
			scoreView.parent.removeChild(scoreView);
		kill();
	}

	override function kill() {
		scoreView = null;
		introView = null;
		blackMask = null;
		super.kill();
	}
}
