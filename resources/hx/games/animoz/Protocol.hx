package animoz;

// The animals (the sheet "animals" of data.ods, ods.Data.build in the original: its order is the frame of gfx.Ball, index
// + 1), their names and texts in the catalog of the game (Text: <ID>_NAME, <ID>_DESC)
enum BallType {
	STANDARD_A;
	STANDARD_B;
	STANDARD_C;
	MOUSE;
	GHOST;
	CHEETAH;
	LION;
	SHEEP;
	GNU;
	SQUIRREL;
	ELEPHANT;
	KOALA;
	HYENA;
	BEAR;
	HEN;
	PIOUZ;
	HIPPO;
	FROG;
	CHAMELEON;
	SNAKE;
	PANDA;
}

typedef RoundRules = {
	notPlayable:Array<BallType>,
	blockEffect:Array<BallType>,
}
