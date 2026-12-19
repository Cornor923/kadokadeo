package battlesheep;

// The clips of gfx.swf the League shows: a field `_text` in its box (Data: the box and colour of each), the glyphs of the
// fonts of the SWF (Data.fonts).

// gfx.Pop1..4: the population of an enclosure, the counters of the bar (Arial Bold, centred on the origin of the clip; 1:
// the enemy, 2: the player, 3: neutral, 4: the League). The digits are 16 px (13 in the SWF), outlined, like the HTML5
// port of the game: the glyphs are drawn at 2 px per pixel, the field at half its size.
class Pop extends Sprite {
	static var COLORS = [0, Data.POP1_COLOR, Data.POP2_COLOR, Data.POP3_COLOR, Data.POP4_COLOR];
	static inline var FIELD_W = 400.0;

	public var _text:TextField;

	public function new(kind:Int) {
		super();
		_text = new TextField("pop");
		_text.align = "center";
		_text.fieldWidth = FIELD_W;
		_text.textColor = COLORS[kind];
		var k = 1 / Data.POP_Z;
		_text.scaleX = _text.scaleY = k;
		var f:Dynamic = Data.fonts().pop;
		_text.x = Data.POP_CX - FIELD_W / 2 * k;
		_text.y = Data.POP_BASE - (2 + (f.ascent : Float)) * k;
		addChild(_text);
	}
}

// gfx.Victoire: the text of a level won (Arista 2.0 50 px, centred in its box)
class Victoire extends Sprite {
	public var _text:TextField;

	public function new() {
		super();
		_text = new TextField("vic");
		_text.align = "center";
		_text.fieldWidth = Data.VICTOIRE_W;
		_text.textColor = Data.VICTOIRE_COLOR;
		_text.x = Data.VICTOIRE_X;
		_text.y = Data.VICTOIRE_Y;
		addChild(_text);
	}
}

// gfx.VictoireBonus: the points of a level won (Arista 2.0 25 px)
class VictoireBonus extends Sprite {
	public var _text:TextField;

	public function new() {
		super();
		_text = new TextField("bonus");
		_text.align = "center";
		_text.fieldWidth = Data.VICTOIRE_BONUS_W;
		_text.textColor = Data.VICTOIRE_BONUS_COLOR;
		_text.x = Data.VICTOIRE_BONUS_X;
		_text.y = Data.VICTOIRE_BONUS_Y;
		addChild(_text);
	}
}

// gfx.Tooltip: the band of the description of a building (Arial 11 px). Laid out like the HTML5 port of the game: the band
// 10 px higher (it fills the sky above the field), the icon on its left (Game.showBuildingInfo), the text on its right in a
// wider box, centred in the sky.
class Tooltip extends Sprite {
	public static inline var TEXT_X = 132;
	public static inline var TEXT_W = 415;
	static inline var BAND_Y = -10;

	public var _text:TextField;

	public function new() {
		super();
		var band = new Bitmap("tooltip");
		band.y = BAND_Y;
		addChild(band);
		_text = new TextField("tip");
		_text.fieldWidth = TEXT_W;
		_text.textColor = Data.TOOLTIP_COLOR;
		_text.x = TEXT_X;
		addChild(_text);
	}

	// the text wrapped in the box (Flash's word wrap: the lines broken at the spaces, 2 px of gutter on each side), its
	// lines centred in the sky (y 0 to 40 of the screen, the tip stops at 10)
	public function setText(s:String) {
		var f:Dynamic = Data.fonts().tip;
		var chars:String = f.chars;
		var adv:Array<Float> = f.adv;
		var width = function(t:String) {
			var w = 0.0;
			for (i in 0...t.length) {
				var j = chars.indexOf(t.charAt(i));
				if (j >= 0)
					w += adv[j];
			}
			return w;
		};
		var lines = [];
		var line = "";
		for (word in s.split(" ")) {
			var next = line == "" ? word : line + " " + word;
			if (line != "" && width(next) > TEXT_W - 4) {
				lines.push(line);
				line = word;
			} else
				line = next;
		}
		if (line != "")
			lines.push(line);
		_text.text = lines.join("\n");
		_text.y = (40 - (_text.textHeight + 4)) / 2 - 10;
	}
}
