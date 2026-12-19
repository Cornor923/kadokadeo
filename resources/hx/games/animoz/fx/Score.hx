package animoz.fx;

import mt.bumdum9.Lib;

// The points of an animal rising from it (Rush.TField.get: the font "coaster" 22, its colour from gfx.ScoreGradient, an
// inner glow of it and a white glow), little triangles of light around them
class Score extends mt.fx.Part<Sprite> {
	var color:Int;

	public function new(x:Float, y:Float, score:Int) {
		var mc = new Sprite();
		Game.me.dm.add(mc, Game.DP_FX);
		super(mc);

		setPos(x, y);
		vy = -3.5;
		frict = 0.8;
		timer = 40;

		var gx = Std.int(Num.mm(0, (score - 30) * 0.75, 100));
		color = Data.SCORE_COLORS[gx];

		var f = new TextField("score");
		f.textColor = Col.brighten(color, -100);
		root.addChild(f);
		f.text = Std.string(score);

		Filt.glow(f, 4, 2, color, true);
		Filt.glow(f, 2, 6, 0xFFFFFF);

		f.x = -f.textWidth * 0.5;
		f.y = -12;

		fadeType = 2;
		fadeLimit = 16;
	}

	override function update() {
		super.update();
		if (Game.me.gtimer % 3 != 0)
			return;

		var mc = new MovieClip(Data.LIGHT_TRIANGLE);
		Filt.glow(mc, 4, 1, color);

		var ec = 10 * scale;
		var p = Game.part(mc);
		p.setPos(x + (Seed.randVfx() * 2 - 1) * ec, y + 4 + (Seed.randVfx() * 2 - 1) * ec);
		Game.me.dm.add(p.root, Game.DP_FX);
		p.weight = -(0.05 + Seed.randVfx() * 0.1);
		p.frict = 0.98;
		p.timer = 16;
		p.twist(10, 0.98);
		p.setScale(Seed.randVfx() + 0.5);

		p.fadeType = 2;
	}
}
