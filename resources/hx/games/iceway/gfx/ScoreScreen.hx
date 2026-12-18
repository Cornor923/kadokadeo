package iceway.gfx;

// gfx.ScoreScreen of gfx.swf: its text fields
class ScoreScreen extends Screen {
	public var _titleTF(get, never):TextField;
	public var _levelTF(get, never):TextField;
	public var _pointsTF(get, never):TextField;
	public var _bonusResetTF(get, never):TextField;
	public var _bonusPerfectTF(get, never):TextField;

	public function new() {
		super("ScoreScreen");
	}

	inline function get__titleTF()
		return field("_titleTF");

	inline function get__levelTF()
		return field("_levelTF");

	inline function get__pointsTF()
		return field("_pointsTF");

	inline function get__bonusResetTF()
		return field("_bonusResetTF");

	inline function get__bonusPerfectTF()
		return field("_bonusPerfectTF");
}
