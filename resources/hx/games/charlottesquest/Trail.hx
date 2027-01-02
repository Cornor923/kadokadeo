package charlottesquest;

import pixi.core.renderers.systems.FilterSystem;
import pixi.core.renderers.webgl.filters.Filter;
import pixi.core.textures.RenderTexture;

// The trail of Charlotte and of her shots (Game.rainbow of the original: a bitmap of 1 pixel for 6, in ADD over the
// game). At each frame the original multiplied its colours by 0.99 (colorTransform), and blurred it by 2 pixels every
// other frame: on the whole numbers of Flash, cut down, a colour always loses at least 1 and the trail is gone after 3
// seconds. The GPU rounds to the nearest: under 50 a colour never changed any more, a grey veil stayed over the whole
// screen. Both are done here by one filter on whole numbers (TrailFade), from one picture into the other.
class Trail extends Bitmap {
	// the frames after which nothing is left of what was drawn (a wide white area, the longest)
	static inline var LIFE = 160;

	public var fade(default, null):TrailFade;

	var back:BitmapData;
	// the shots of the frame, drawn together
	var dots:Sprite;
	var hasDots = false;
	// the frames before the trail is empty: nothing is computed then
	var left = 0;

	public function new(width:Int, height:Int) {
		super(new BitmapData(width, height, true, 0x0));
		back = new BitmapData(width, height, true, 0x0);
		fade = new TrailFade();
		dots = new Sprite();
	}

	// a square of `size` pixels of the trail
	public function dot(x:Float, y:Float, size:Int, color:Int) {
		dots.graphics.beginFill(color & 0xFFFFFF, 1);
		dots.graphics.drawRect(x, y, size, size);
		dots.graphics.endFill();
		hasDots = true;
		left = LIFE;
	}

	public function stamp(picture:Bitmap, m:Matrix, ct:ColorTransform) {
		flushDots();
		bitmapData.draw(picture, m, ct);
		left = LIFE;
	}

	function flushDots() {
		if (!hasDots)
			return;
		hasDots = false;
		bitmapData.draw(dots);
		dots.graphics.clear();
	}

	// one frame of the original
	public function step(blur:Bool) {
		if (left <= 0)
			return;
		flushDots();
		left--;
		fade.blur(blur);
		var from = bitmapData;
		back.applyFilter(from, from.rect, new Point(0, 0), fade);
		bitmapData = back;
		back = from;
	}

	public function clear() {
		hasDots = false;
		dots.graphics.clear();
		left = 0;
		bitmapData.fillRect(bitmapData.rect, 0x0);
	}

	public function dispose() {
		var b = bitmapData;
		bitmapData = null;
		b.dispose();
		back.dispose();
		dots.node.destroy({children: true});
	}
}

// (Trail) the blur of 2 pixels and the multiplier 0.99 (253 / 256) of Flash, on its whole numbers: the colours without
// their alpha, each result cut down. Compared with a SWF of the same two calls: 135, 62, 23, 2, 0 for the brightest pixel
// every 20 frames, here 143, 62, 22, 0
class TrailFade extends BitmapFilter {
	var filter:TrailFilter;

	public function new() {
		filter = new TrailFilter();
	}

	public function blur(on:Bool) {
		filter.uniforms.uBlur = on ? 1.0 : 0.0;
	}

	override public function toPixi():Dynamic {
		return filter;
	}
}

class TrailFilter extends Filter {
	public function new() {
		super(null, FRAG, {uBlur: 0.0, uTexel: [0.0, 0.0]});
	}

	override public function apply(filterManager:FilterSystem, input:RenderTexture, output:RenderTexture, ?clear:Bool,
			?currentState:Dynamic):Void {
		uniforms.uTexel = [1 / input.baseTexture.width, 1 / input.baseTexture.height];
		filterManager.applyFilter(this, input, output, clear);
	}

	// (highp: the whole numbers up to 65025 are not exact in the mediump of a phone)
	static var FRAG = "precision highp float;
varying vec2 vTextureCoord;
uniform sampler2D uSampler;
uniform vec4 inputClamp;
uniform vec2 uTexel;
uniform float uBlur;

vec4 at(float x, float y) {
	return texture2D(uSampler, clamp(vTextureCoord + vec2(x, y) * uTexel, inputClamp.xy, inputClamp.zw)) * 255.0;
}

void main(void) {
	vec4 c = at(0.0, 0.0);
	if (uBlur > 0.5)
		c = floor((c * 4.0 + (at(-1.0, 0.0) + at(1.0, 0.0) + at(0.0, -1.0) + at(0.0, 1.0)) * 2.0
			+ at(-1.0, -1.0) + at(1.0, -1.0) + at(-1.0, 1.0) + at(1.0, 1.0)) / 16.0 + 0.01);
	else
		c = floor(c + 0.5);
	vec3 colour = min(vec3(255.0), floor(c.rgb * 255.0 / max(c.a, 1.0) + 0.01));
	colour = floor(colour * 253.0 / 256.0 + 0.001);
	gl_FragColor = vec4(floor(colour * c.a / 255.0 + 0.3), c.a) / 255.0;
}
";
}
