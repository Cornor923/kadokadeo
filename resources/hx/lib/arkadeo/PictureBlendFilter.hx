package arkadeo;

import pixi.core.textures.Texture;

/**
 * An OverlayFilter whose picture fades (alpha: Charlotte's Quest, the plasma faded in, alpha 0 to 0.4) and changes
 * (setPicture: a BitmapData drawn again), or is laid in Flash's DIFFERENCE instead of OVERLAY, |b - s| per channel
 * (BitmapData.draw with BlendMode.DIFFERENCE). The picture is placed like OverlayFilter's (apply); the shader is
 * OverlayFilter's with the two uniforms uAlpha and uMode.
 */
class PictureBlendFilter extends OverlayFilter {
	public function new(picture:Texture, width:Float, height:Float, ?difference:Bool = false) {
		super(picture, width, height);
		program = cast js.Syntax.code("PIXI.Program.from(PIXI.Filter.defaultVertexSrc, {0})", FRAG_BLEND);
		uniforms.uAlpha = 1.0;
		uniforms.uMode = difference ? 1.0 : 0.0;
	}

	// the alpha of the picture
	public var alpha(get, set):Float;

	inline function get_alpha():Float
		return uniforms.uAlpha;

	inline function set_alpha(v:Float):Float
		return uniforms.uAlpha = v;

	// another picture (a BitmapData drawn again: its texture)
	public function setPicture(picture:Texture) {
		var bt = picture.baseTexture;
		var f = picture.frame;
		uniforms.uPicture = picture;
		uniforms.uFrame = [f.x / bt.width, f.y / bt.height, f.width / bt.width, f.height / bt.height];
	}

	static var FRAG_BLEND = "varying vec2 vTextureCoord;
uniform sampler2D uSampler;
uniform sampler2D uPicture;
uniform mat3 uMap;
uniform vec4 uFrame;
uniform float uAlpha;
uniform float uMode;

void main(void) {
	vec4 b = texture2D(uSampler, vTextureCoord);
	vec2 uv = (uMap * vec3(vTextureCoord, 1.0)).xy;
	if (b.a <= 0.0 || uv.x < 0.0 || uv.y < 0.0 || uv.x > 1.0 || uv.y > 1.0) {
		gl_FragColor = b;
		return;
	}
	vec4 p = texture2D(uPicture, uFrame.xy + uv * uFrame.zw);
	if (p.a <= 0.0) {
		gl_FragColor = b;
		return;
	}
	vec3 cb = b.rgb / b.a;
	vec3 cs = p.rgb / p.a;
	vec3 lo = 2.0 * cs * cb;
	vec3 hi = 1.0 - 2.0 * (1.0 - cs) * (1.0 - cb);
	vec3 o = uMode > 0.5 ? abs(cb - cs) : mix(lo, hi, step(0.5, cb));
	gl_FragColor = vec4(mix(cb, o, p.a * uAlpha) * b.a, b.a);
}
";
}
