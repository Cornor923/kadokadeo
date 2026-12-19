package animoz;

// The constants of the original (mt.flash.VarSecure / AKApi.const: the protected numbers of Arkadeo, plain here). The
// objectives of the levels of the LvUP (SCORE_OBJECTIVE...) and its pool (RUN_UPG_THRESHOLDS) are not ported.
class Cs {
	// SPACE
	public static inline var WIDTH = 600;
	public static inline var HEIGHT = 460;
	public static var DIR = [[1, 0], [0, 1], [-1, 0], [0, -1]];
	public static inline var SQ = 40;

	// GAMEPLAY
	public static inline var COMBO_MINIMUM = 4;
	public static inline var WAVE_SIZE = 1;
	public static inline var FIRST_FILL = 25;
	public static inline var FREQ_BONUS = 14;

	public static inline var SCORE_BALL = 100;
	public static inline var SCORE_COMBO_INC = 100;

	public static var SIZE_UP_INTERVAL = [3, 8, 15, 35, 50, 100, 150];
	public static var POOL_UP_INTERVAL = [5, 20, 100];

	public static var RUN_POOL = [STANDARD_A, STANDARD_B, STANDARD_C];
	public static var DISABLED_POOL = [HIPPO, CHEETAH];

	public static inline var BONUS_ESCAPE_POINTS = 25;
}
