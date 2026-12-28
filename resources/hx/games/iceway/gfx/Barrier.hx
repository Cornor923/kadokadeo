package iceway.gfx;

// gfx.Barrier of gfx.swf: a picture of the decor, stopped on its frame by the code with its `sub` (their timelines never
// ticked)
class Barrier extends MovieClip {
	public var sub(get, never):Clip;

	inline function get_sub()
		return clip.getClip("sub_");

	public function new() {
		super("Barrier");
		dispose();
	}
}
