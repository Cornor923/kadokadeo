package mt.bumdum9;
import mt.bumdum9.Lib;

// (JS: the pictures of arkadeo, the AS3 display list of the Arkadeo games; the random of the cuts is the effects random
// of KadoKadeo)
class Tools {//}



	public static function slice(mc:arkadeo.DisplayObject, max):Array < mt.fx.Part < arkadeo.Sprite >> {


		var b = mc.getRect(mc.parent);
		b.x -= mc.x;
		b.y -= mc.y;

		//var b = mc.getBounds(mc);

		var base = new Polygon( [ b.left, b.top, b.right, b.top, b.right, b.bottom, b.left, b.bottom ] );
		var pols = [base];

		var order = function (a:Polygon, b:Polygon) {
			if( a.getCirc() > b.getCirc() ) return -1;
			return 1;
		}

		for( i in 0...max) {
			pols.sort(order);
			var p = pols[0];
			pols.push( p.equiSlice() );
		}


		var bmp = new arkadeo.BitmapData( Math.ceil(b.width), Math.ceil(b.height), true, 0);
		var m = mc.transform.matrix;
		m.translate( -mc.x, -mc.y );
		m.translate( -b.x, -b.y );


		bmp.draw(mc, m,mc.transform.colorTransform);

		var a = [];
		for( pol in pols ) {

			var ce = pol.getCenter();
			var p = new mt.fx.Part(new arkadeo.Sprite());
			p.setPos(mc.x + ce.x, mc.y + ce.y);
			m.identity();
			m.translate(b.x,b.y);
			m.translate(-ce.x,-ce.y);
			p.root.graphics.beginBitmapFill(bmp, m, false, true);
			pol.draw(p.root, -ce.x, -ce.y);
			p.root.graphics.endFill();
			a.push(p);

		}

		// (JS: the pieces share one texture of the GPU, which no garbage collector frees: disposed when the last piece
		// ends; a caller that sets their onFinish must dispose it itself)
		var left = a.length;
		for( p in a )
			p.onFinish = function() { if( --left == 0 ) bmp.dispose(); };

		return a;

	}

	/*

	static function slice2(mc:flash.display.DisplayObject, max) {


		var b = mc.getBounds(mc.parent);
		b.x -= mc.x;
		b.y -= mc.y;

		//var b = mc.getBounds(mc);

		var base = new Polygon( [ b.left, b.top, b.right, b.top, b.right, b.bottom, b.left, b.bottom ] );
		var pols = [base];

		var order = function (a:Polygon, b:Polygon) {
			if( a.getCirc() > b.getCirc() ) return -1;
			return 1;
		}

		for( i in 0...max) {
			pols.sort(order);
			var p = pols[0];
			pols.push( p.equiSlice() );
		}


		var bmp = new BMP( Math.ceil(b.width), Math.ceil(b.height), true, 0);
		var m = mc.transform.matrix;
		m.translate( -mc.x, -mc.y );
		m.translate( -b.x, -b.y );


		bmp.draw(mc, m,mc.transform.colorTransform);



		var a = [];
		for( pol in pols ) {

			var ce = pol.getCenter();
			var p = new mt.fx.Part(new SP());
			p.setPos(mc.x + ce.x, mc.y + ce.y);
			m.identity();
			m.translate(b.x,b.y);
			m.translate(-ce.x,-ce.y);
			p.root.graphics.beginBitmapFill(bmp, m);
			pol.draw(p.root, -ce.x, -ce.y);
			p.root.graphics.endFill();
			a.push(p);

		}

		return a;

	}

	*/

	// (getMcPos: hitTestPoint of a shape, not in arkadeo)


	public static function getScreenshot(mc:arkadeo.DisplayObject) {
		var b = mc.getRect(mc);

		var ss = new arkadeo.Bitmap();
		ss.bitmapData = new arkadeo.BitmapData(Math.ceil(b.width), Math.ceil(b.height), true, 0x00FF0000);
		var m = new arkadeo.Matrix();
		m.rotate( mc.rotation * 0.0174);
		m.scale(mc.scaleX, mc.scaleY);
		m.translate( -b.x, -b.y);
		ss.bitmapData.draw(mc, m, mc.transform.colorTransform, mc.blendMode);

		ss.x = mc.x + b.x;
		ss.y = mc.y + b.y;
		return ss;
	}



//{
}


private typedef PolPoint = { x:Float, y:Float, d:Float, next:PolPoint };
class Polygon {

	public var first:PolPoint;

	public function new( ?a:Array<Float> ) {

		if( a == null ) a = [];
		while( a.length > 0 ) pushPoint(a.shift(), a.shift());

		/*
		var p = first;
		while(true){
			p = p.next;
			if( p == first ) break;
		}
		*/
	}
	public function pushPoint(x:Float, y:Float) {
		if( first == null ) {
			first = { x:x, y:y, d:0.0 , next:null };
			first.next = first;
			return;
		}
		var last = getLast();
		var point = { x:x, y:y, d:0.0 , next:first };
		majPoint(point);
		last.next = point;
		majPoint(last);
	}
	public function majPoint(p:PolPoint) {
		var dx = p.x - p.next.x;
		var dy = p.y - p.next.y;
		p.d =  Math.sqrt(dx * dx + dy * dy);
	}

	public function getLast() {
		var p = first;
		while(true) {
			p = p.next;
			if( p.next == first ) return p;
		}
		return null;

	}
	public function getCirc() {
		var circ = 0.0;
		var p = first;
		while(true) {
			circ += p.d;
			p = p.next;
			if( p == first ) return circ;
		}
		return -1;
	}

	public function insertPointOnCirc(c:Float) {
		var circ = getCirc();
		var pos = c * circ;
		var cur = 0.0;

		var p = first;
		while(true) {

			if( cur + p.d > pos ) {
				return insertPointAt(p, (pos - cur) / p.d);
			}
			cur += p.d;
			p = p.next;
			if( p == first ) break;
		}
		return null;
	}
	public function insertPointAt(p:PolPoint, co:Float) {

		var dx = p.next.x - p.x;
		var dy = p.next.y - p.y;
		var a = Math.atan2(dy, dx);
		var dist = Math.sqrt(dx * dx + dy * dy)*co;

		var point = {
			x:p.x + Math.cos(a) * dist,
			y:p.y + Math.sin(a) * dist,
			d:dist,
			next:p.next,
		}
		p.next = point;
		majPoint(p);
		majPoint(point);
		return point;
	}

	// SLICE
	public function equiSlice2(?a:Float) {
		if( a == null ) a = kado.Seed.randVfx();
		var b = (a + 0.5) % 1;
		return slice(a, b);
	}

	public function equiSlice(?rnd=0.25) {

		//return equiSlice();
		var segments = getSortedPoints();
		var a = [];
		for ( i in 0...2 ) {
			var p = segments[i];
			var np = insertPointAt(p, 0.5 + (kado.Seed.randVfx() * 2 - 1) * rnd);
			a.push(np);
		}
		return spliceInTwo(a[0], a[1]);

	}
	function getSortedPoints() {
		var a = [];
		var p = first;
		while ( true ) {
			a.push(p);
			p = p.next;
			if ( p == first ) break;
		}
		a.sort(sortPoints);
		return a;
	}
	function sortPoints(a:PolPoint,b:PolPoint) {
		if ( a.d > b.d ) return -1;
		return 1;
	}




	public function slice(a:Float, b:Float) {
		var start = insertPointOnCirc(a);
		var end = 	insertPointOnCirc(b);
		return spliceInTwo( start, end );
	}

	public function spliceInTwo(start:PolPoint,end:PolPoint) {
		var pol = new Polygon();
		var p = start;

		while(true) {
			pol.pushPoint(p.x, p.y);
			if( p == end ) break;
			p = p.next;
		}

		start.next = end;
		majPoint(start);
		first = start;


		return pol;
	}

	public function draw(mc:arkadeo.Sprite, dx=0.0, dy=0.0) {
		var p = first;
		mc.graphics.moveTo( p.x+dx, p.y+dy );
		while(true){
			p = p.next;
			mc.graphics.lineTo(p.x+dx, p.y+dy);
			if( p == first ) break;
		}
	}


	public function getCenter() {
		var box = getBox();
		return {
			x: box.x + box.width * 0.5,
			y: box.y + box.height * 0.5,
		}

	}

	public function getBox() {
		// (the sides of arkadeo.Rectangle are read only)
		var left = 9999.0;
		var top = 9999.0;
		var right = -9999.0;
		var bottom = -9999.0;

		var p = first;
		while( true ) {
			left = Math.min( p.x, left );
			top = Math.min( p.y, top );
			right = Math.max( p.x, right );
			bottom = Math.max( p.y, bottom );
			p = p.next;
			if( p == first ) break;
		}
		return new arkadeo.Rectangle(left, top, right - left, bottom - top);

	}




	public function traceIn( mc:arkadeo.Sprite, ?color, pray=2, pcol=0x0000FF ) {
		if( first == null ) return;
		if( color == null ) color = kado.Seed.randomVfx(0xFFFFFF);// Col.shuffle(0xFF0000, 150);
		var gfx = mc.graphics;

		// SHAPE
		gfx.beginFill(color);
		draw(mc);
		gfx.endFill();

		// POINTS
		var p = first;
		while( true ) {
			gfx.beginFill(pcol);
			gfx.drawCircle(p.x, p.y, pray);
			gfx.endFill();
			p = p.next;
			if( p == first ) break;
		}

	}

}
