package badabloom;

import badabloom.Game;

// The squares of a board and their points. (eatCell / cleanGrid of the original, which made holes in the board, were off
// in the released game)
class GridGenerator {
	var gridData:Array<Array<NodeData>>;

	public function new(wGrid:Int, hGrid:Int) {
		gridData = [];
		for (i in 0...hGrid) {
			gridData[i] = [];
			for (j in 0...wGrid) {
				var pts:Null<Int> = null;
				if (MLib.frand(Game.me.rand.rand) > 0.6)
					pts = MLib.randRange(1, 10, Game.me.rand.rand) * Cs.GRID_POINTS_COEF;
				gridData[i][j] = {left: null, right: null, top: null, bottom: null, points: pts};
			}
		}
	}

	public function generate():Array<Array<NodeData>> {
		return gridData;
	}
}
