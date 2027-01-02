package arkadeo;

import pixi.core.display.Container;

// Small objects drawn once with their filters into pages shared by the whole game, then shown as plain pictures. A filter
// costs one or several render passes per object and per display (a BlurFilter: 4, a GlowFilter of 8 pixels: 256 reads per
// pixel), the pictures of a page go in one batch (Fafi 360: the trails, the sparks and the smokes, up to 250 passes).
// For an object whose drawing and filters do not change. mt.deepnight.Particle.bake.
class BakedPictures {
	static inline var PAGE = 512;
	// pixels left free around a picture (the smoothing of its edges reads them)
	static inline var GAP = 1;

	static var pictures:Map<String, {t:Dynamic, x:Float, y:Float, k:Float}> = new Map();
	static var pages:Array<Dynamic> = [];
	static var atX = 0;
	static var atY = 0;
	static var rowH = 0;

	public static inline function has(key:String):Bool {
		return pictures.exists(key);
	}

	// `o` (on no display list) drawn with its filters under `key`, without its own transform, at the scale its filters are
	// drawn at: the one of the Buffer of the game (FlashGlow.maxStageScale)
	public static function add(key:String, o:DisplayObject):Void {
		var k = FlashGlow.maxStageScale;
		var n:Dynamic = o.node;
		o.show(1);
		n.updateGraphics(1);
		n.position.set(0, 0);
		n.scale.set(1, 1);
		n.rotation = 0;
		n.alpha = 1;
		n.visible = true;
		var inner:Dynamic = new Container(), outer:Dynamic = new Container();
		inner.scale.set(k, k);
		inner.flashStageScale = k;
		inner.addChild(n);
		outer.addChild(inner);

		var pad = 0.0;
		if (n.filters != null)
			for (f in (n.filters : Array<Dynamic>))
				pad += f.padding;
		var b:Dynamic = outer.getBounds();
		var x0 = Math.floor(b.x - pad), y0 = Math.floor(b.y - pad);
		var w = Math.ceil(b.x + b.width + pad) - x0, h = Math.ceil(b.y + b.height + pad) - y0;
		var page = room(w + GAP * 2, h + GAP * 2);
		var x = atX + GAP, y = atY + GAP;
		atX += w + GAP * 2;
		inner.position.set(x - x0, y - y0);
		kado.KadoKadeoManager.kkm.renderer.render(outer, cast {renderTexture: page, clear: false});
		inner.removeChild(n);
		outer.destroy({children: true});

		var t = js.Syntax.code("new PIXI.Texture({0}.baseTexture, new PIXI.Rectangle({1}, {2}, {3}, {4}))", page, x, y, w, h);
		pictures.set(key, {t: t, x: x0 / k, y: y0 / k, k: k});
	}

	// the picture of `key`, at its place in the space of the object it was drawn from
	public static function get(key:String):Bitmap {
		var p = pictures.get(key);
		var b = new Bitmap();
		b.setTexture(p.t, p.t.width, p.t.height);
		b.x = p.x;
		b.y = p.y;
		b.scaleX = b.scaleY = 1 / p.k;
		return b;
	}

	// the page with room for w x h pixels at (atX, atY)
	static function room(w:Int, h:Int):Dynamic {
		if (atX + w > PAGE) {
			atX = 0;
			atY += rowH;
			rowH = 0;
		}
		if (pages.length == 0 || atY + h > PAGE) {
			pages.push(js.Syntax.code("PIXI.RenderTexture.create({width: {0}, height: {0}})", PAGE));
			atX = atY = rowH = 0;
		}
		rowH = Std.int(Math.max(rowH, h));
		return pages[pages.length - 1];
	}

	// (Flash.reset, and the end of a game that uses them)
	public static function clear():Void {
		for (p in pictures)
			p.t.destroy(false);
		for (p in pages)
			p.destroy(true);
		pictures = new Map();
		pages = [];
		atX = atY = rowH = 0;
	}
}
