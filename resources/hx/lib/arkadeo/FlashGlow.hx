package arkadeo;

import pixi.core.renderers.systems.FilterSystem;
import pixi.core.renderers.webgl.filters.Filter;
import pixi.core.textures.RenderTexture;

/**
 * Flash GlowFilter / DropShadowFilter (quality 1) at run time: the alpha of the object blurred by a box of blurX x blurY
 * stage pixels (moved by the offset of a drop shadow), multiplied by the strength, in the glow colour: drawn under the
 * object (outer), or over it inside its shape where the blurred alpha is low (inner) (schizofuzz/FlashGlow.hx). An
 * Arkadeo game is drawn at 1 canvas pixel per Flash pixel: the box is blurX x the resolution of the page, x the upscale
 * of a Buffer around the object (Flash filtered its scene in the BitmapData of the buffer, then scaled it up). The
 * GlowFilter of the games (GlowFilter.style FLASH), their DropShadowFilter, and Mel's platforms.
 */
class FlashGlow extends Filter {
	static inline var MAXN = 16;

	// the biggest upscale of a Buffer of the game (Flash.reset: 1): the padding of the filters drawn in it
	public static var maxStageScale:Float = 1;

	var blurX:Float;
	var blurY:Float;
	var dx:Float;
	var dy:Float;

	public function new(blurX:Float, blurY:Float, strength:Float, color:Int, alpha:Float = 1, inner:Bool = false, dx:Float = 0,
			dy:Float = 0) {
		super(null, FRAG, {
			uTexel: [0.0, 0.0],
			uN: [1.0, 1.0],
			uTapX: new js.lib.Float32Array(MAXN * 2),
			uTapY: new js.lib.Float32Array(MAXN * 2),
			uInner: inner ? 1.0 : 0.0,
			uStrength: strength,
			uColor: [((color >> 16) & 0xFF) / 255, ((color >> 8) & 0xFF) / 255, (color & 0xFF) / 255, alpha],
		});
		this.blurX = blurX;
		this.blurY = blurY;
		this.dx = dx;
		this.dy = dy;
		padding = (Math.ceil(Math.max(blurX, blurY) / 2) + Math.ceil(Math.max(Math.abs(dx), Math.abs(dy))) + 2) * maxStageScale;
	}

	// the upscale of the Buffers around a node (mt.deepnight.Buffer marks its scaled container)
	static function stageScale(node:Dynamic):Float {
		var s = 1.0;
		while (node != null) {
			if (node.flashStageScale != null)
				s *= node.flashStageScale;
			node = node.parent;
		}
		return s;
	}

	override public function apply(filterManager:FilterSystem, input:RenderTexture, output:RenderTexture, ?clear:Bool,
			?currentState:Dynamic):Void {
		var k = input.baseTexture.resolution * (currentState != null ? stageScale(currentState.target) : 1);
		// (the pixels drawn are the ones of the input, or not: a screen at 150 %)
		var target:Dynamic = output != null ? output : filterManager.renderer;
		var aligned = target.resolution == input.baseTexture.resolution;
		var tx = taps(blurX * k, dx * k, aligned), ty = taps(blurY * k, dy * k, aligned);
		// (not inputSize: highp in PIXI's vertex shader, a uniform shared with this mediump shader would not link)
		uniforms.uTexel = [1 / input.baseTexture.realWidth, 1 / input.baseTexture.realHeight];
		uniforms.uN = [tx.n, ty.n];
		uniforms.uTapX = tx.v;
		uniforms.uTapY = ty.v;
		filterManager.applyFilter(this, input, output, clear);
	}

	static var tapsOf:Map<String, {n:Int, v:js.lib.Float32Array}> = new Map();
	static var tapsCount = 0;

	// where the alpha is read along one axis, and the weight of each reading: a box of `box` pixels moved by `offset`, one
	// reading per pixel (at most MAXN). The linear filtering of the texture gives two neighbour pixels in one reading: the
	// same average with half the readings along each axis (a glow of 8 pixels in a Buffer x2: 81 readings instead of 256),
	// when the readings fall where they are computed (`aligned`; stripes in the glow otherwise)
	static function taps(box:Float, offset:Float, aligned:Bool) {
		var key = box + "/" + offset + "/" + aligned;
		var t = tapsOf.get(key);
		if (t != null)
			return t;
		var n = Std.int(Math.min(MAXN, Math.max(1, Math.ceil(box))));
		var at = [for (i in 0...n) (i + 0.5) * box / n - box * 0.5 - offset];
		var first = Math.floor(at[0]);
		// (the weight of each pixel in the readings)
		var w = [for (i in 0...Math.floor(at[n - 1]) - first + 2) 0.0];
		for (p in at) {
			var i = Math.floor(p) - first, f = p - Math.floor(p);
			w[i] += 1 - f;
			w[i + 1] += f;
		}
		var pos = [], sum = [];
		var i = 0;
		while (i < w.length) {
			if (w[i] < 1e-4) {
				i++;
				continue;
			}
			var next = i + 1 < w.length ? w[i + 1] : 0.0;
			pos.push(first + i + next / (w[i] + next));
			sum.push(w[i] + next);
			i += 2;
		}
		// (a box wider than MAXN pixels reads pixels apart from one another: nothing to group)
		if (!aligned || pos.length >= n) {
			pos = at;
			sum = [for (_ in at) 1.0];
		}
		var v = new js.lib.Float32Array(MAXN * 2);
		for (i in 0...pos.length) {
			v[i * 2] = pos[i];
			v[i * 2 + 1] = sum[i] / n;
		}
		// (a glow that grows step by step: the map does not keep every size)
		if (++tapsCount > 256) {
			tapsOf = new Map();
			tapsCount = 1;
		}
		t = {n: pos.length, v: v};
		tapsOf.set(key, t);
		return t;
	}

	static var FRAG = "varying vec2 vTextureCoord;
uniform sampler2D uSampler;
uniform vec2 uTexel;
uniform vec4 inputClamp;
uniform vec2 uN;
uniform vec2 uTapX[16];
uniform vec2 uTapY[16];
uniform float uInner;
uniform float uStrength;
uniform vec4 uColor;

void main(void) {
	vec4 src = texture2D(uSampler, vTextureCoord);
	float blurred = 0.0;
	for (int j = 0; j < 16; j++) {
		if (float(j) >= uN.y) break;
		for (int i = 0; i < 16; i++) {
			if (float(i) >= uN.x) break;
			vec2 uv = clamp(vTextureCoord + vec2(uTapX[i].x, uTapY[j].x) * uTexel, inputClamp.xy, inputClamp.zw);
			blurred += texture2D(uSampler, uv).a * uTapX[i].y * uTapY[j].y;
		}
	}
	if (uInner > 0.5) {
		// inside the shape, where the (moved) blurred alpha is low: the colour over the object
		float g = clamp((1.0 - blurred) * uStrength, 0.0, 1.0) * uColor.a;
		gl_FragColor = vec4(src.rgb * (1.0 - g) + uColor.rgb * g * src.a, src.a);
	} else {
		float g = clamp(blurred * uStrength, 0.0, 1.0) * uColor.a;
		gl_FragColor = src + vec4(uColor.rgb * g, g) * (1.0 - src.a);
	}
}
";
}
