package iceway.gfx;

// gfx.IntroScreen of gfx.swf: the icon of the reset button (its picture) and its text fields (_titleTF keeps its text of
// the SWF, "ICEWAY")
class IntroScreen extends Screen {
	public var _intro1TF(get, never):TextField;
	public var _intro2TF(get, never):TextField;
	public var _intro3TF(get, never):TextField;
	public var _intro4TF(get, never):TextField;
	public var _labelTF(get, never):TextField;

	public function new() {
		super("IntroScreen", {_titleTF: "ICEWAY"});
		var pic = new MovieClip("IntroScreen");
		pic.dispose();
		addChildAt(pic, 0);
	}

	inline function get__intro1TF()
		return field("_intro1TF");

	inline function get__intro2TF()
		return field("_intro2TF");

	inline function get__intro3TF()
		return field("_intro3TF");

	inline function get__intro4TF()
		return field("_intro4TF");

	inline function get__labelTF()
		return field("_labelTF");
}
