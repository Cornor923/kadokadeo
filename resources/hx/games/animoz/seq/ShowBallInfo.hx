package animoz.seq;

// The card of the animal under the mouse (gfx.CardAnim, at the bottom right corner of the game): its animal, its name and
// what it does. It comes (label "start") half a second after the mouse came over an animal and goes (label "end") 0.3 s
// after it left: the haxe.Timer of the original counted in frames (15 and 9 at 30 frames/s), so a replay shows it too
class ShowBallInfo extends mt.fx.Sequence {
	static inline var STEP_SHOW = 0;
	static inline var STEP_HIDE = 1;

	static inline var SHOW_DELAY = 15;
	static inline var HIDE_DELAY = 9;

	var root:MovieClip;
	var smc:Clip;
	var ball:Null<animoz.ent.Ball>;
	var title:TextField;
	var txt:TextField;
	// haxe.Timer.delay: the function and the frames left
	var delayed:Null<Void->Void>;
	var delay:Int;

	public function new() {
		super();
		root = new MovieClip(Data.CARD_ANIM);
		smc = root.getClip("_smc");
		Game.me.dm.add(root, Game.DP_UI);
		root.mouseEnabled = false;

		// the fields _title and _txt of gfx.Card (Fredoka One embedded), in the card
		title = new TextField("title");
		title.textColor = Data.TITLE_COLOR;
		title.fieldWidth = Data.TITLE_W;
		title.align = "center";
		title.filters = [
			new DropShadowFilter(1, 90, 0xFFFFFF, 1, 1.2, 1.2, 1, 1, true),
			new GlowFilter(0x64702F, 1, 4, 4, 10),
			new GlowFilter(0xFFFFFF, 1, 3, 3, 10)
		];
		smc.attach(title);
		title.node._x = Data.TITLE_X;
		title.node._y = Data.TITLE_Y;

		txt = new TextField("txt");
		txt.textColor = Data.TXT_COLOR;
		txt.fieldWidth = Data.TXT_W;
		smc.attach(txt);
		txt.node._x = Data.TXT_X;
		txt.node._y = Data.TXT_Y;

		init();
	}

	function init() {
		root.x = Cs.WIDTH;
		root.y = Cs.HEIGHT;
	}

	override function update() {
		super.update();
		if (delayed != null && --delay <= 0) {
			var f = delayed;
			delayed = null;
			f();
		}
	}

	function updateInfos() {
		if (ball == null)
			return;

		var cardBall = smc.getClip("_ball");
		cardBall.gotoAndStop(Type.enumIndex(ball.type) + 1);
		cardBall.getClip("smc").gotoAndStop("stand");

		var id = Type.enumConstructor(ball.type);
		title.text = Text.resolve(id + "_NAME");
		txt.text = wrap(Text.resolve(id + "_DESC"), Data.TXT_W - 4);
	}

	// the wordWrap of the field: its lines broken at the spaces like Flash, at its width less its gutters
	static function wrap(s:String, width:Float):String {
		var fonts:Dynamic = Data.fonts();
		var def:Dynamic = fonts.txt;
		var chars:String = def.chars;
		var adv:Array<Float> = def.adv;
		function w(t:String) {
			var n = 0.0;
			for (i in 0...t.length) {
				var j = chars.indexOf(t.charAt(i));
				if (j >= 0)
					n += adv[j];
			}
			return n;
		}
		var lines = [];
		var line = "";
		for (word in s.split(" ")) {
			var next = line == "" ? word : line + " " + word;
			if (line != "" && w(next) > width) {
				lines.push(line);
				line = word;
			} else {
				line = next;
			}
		}
		lines.push(line);
		return lines.join("\n");
	}

	override public function setStep(step:Int, ?spc:Float) {
		super.setStep(step, spc);
		switch (step) {
			case STEP_SHOW:
				if (root.currentLabel != "start")
					root.gotoAndPlay("start");
			case STEP_HIDE:
				if (root.currentLabel != "end")
					root.gotoAndPlay("end");
		}
	}

	function clean() {
		delayed = null;
	}

	function later(f:Void->Void, frames:Int) {
		delayed = f;
		delay = frames;
	}

	public function show() {
		setStep(STEP_SHOW);
	}

	public function hide() {
		setStep(STEP_HIDE);
		delayed = null;
	}

	public function hideInfo() {
		clean();
		ball = null;
		if (root.currentLabel == "start") {
			later(hide, HIDE_DELAY);
		}
	}

	public function showInfo(pBall:Null<animoz.ent.Ball>) {
		clean();
		if (pBall == null) {
			hideInfo();
			return;
		}
		//
		if (ball == null) {
			later(show, SHOW_DELAY);
		}
		ball = pBall;
		updateInfos();
	}

	override function kill() {
		if (root.parent != null)
			root.parent.removeChild(root);
		root.dispose();
		super.kill();
	}
}
