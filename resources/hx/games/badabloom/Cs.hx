package badabloom;

// (AKApi.const of the original: the protected numbers of Arkadeo)
class Cs {
	public static inline var VIEW_WIDTH = 600;
	public static inline var VIEW_HEIGHT = 480;

	// the frames between a board cleared and the next one
	public static inline var WAIT_TIME = 80;

	public static inline var FPS = 30;
	// a crossing of two paths, of a path with itself
	public static inline var COMPLEX_COMBO = 5000;
	public static inline var SIMPLE_COMBO = 1000;

	public static inline var GRID_POINTS_COEF = 100;
	public static inline var LEAGUE_DURATION = 120 * FPS;
	public static inline var BONUS_TIME = 10 * FPS;

	public static inline var PADDING_TOP = 20;
	public static inline var PADDING_BOTTOM = 60;
}
