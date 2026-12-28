package badabloom;

// The sky and its three clouds
class BackgroundView extends Sprite {
	var clouds:Array<{gfx:Bitmap, speed:Float}>;

	public function new() {
		super();
		// gfx.Background, stretched to the stage
		addChild(new Bitmap("background"));

		clouds = [];
		for (i in 0...3) {
			var cloud = new Bitmap("cloud");
			var x = MLib.randRange(0, Cs.VIEW_WIDTH);
			var y = MLib.randRange(50, Cs.VIEW_HEIGHT - 50);
			var k = MLib.frandRange(0.4, 1.0);
			// (Lib.flatten: a bitmap at the top left of its bounds)
			cloud.x = x + Data.CLOUD_X * k;
			cloud.y = y + Data.CLOUD_Y * k;
			cloud.scaleX = cloud.scaleY = k;
			clouds.push({gfx: cloud, speed: MLib.frandRange(0.1, 0.8)});
			addChild(cloud);
		}
	}

	public function updateFrame() {
		for (cloud in clouds) {
			cloud.gfx.x += cloud.speed;
			if (cloud.gfx.x > Cs.VIEW_WIDTH) {
				cloud.gfx.x = -Data.CLOUD_W * cloud.gfx.scaleX;
				cloud.gfx.snap();
			}
		}
	}
}
