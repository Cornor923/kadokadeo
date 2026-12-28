package cataclismo.ui;

// gfx.Tip: a text in the stone panel under the centre (its frame 1; the other belongs to the tutorial of the LvUP)
class Tip extends Sprite {
	public function new(text:String) {
		super();
		var panel = new Bitmap("tip");
		panel.scaleX = panel.scaleY = 0.5;
		addChild(panel);
		addChild(new Label("arial", text, Data.TIP, "center"));
	}
}
