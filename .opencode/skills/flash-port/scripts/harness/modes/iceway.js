// Iceway: test modes. A test mode must do exactly the same thing in the live game and in its replay: only the frame counter
// of the game and the url decide.
//   test=iw  frames=<n>  game over at that frame of the game, through the game's own end (Game.gameOver)
//            lvl=<n>     the level of the League from the start (gameLevel: the difficulty, the length of the path)
//            time=<n>    the time never under n frames (the timer raised before each step): long games, every level
TEST_MODES.iw = (P, q) => {
  const orig = P.update
  const N = +(q.get('frames') || 0), lvl = +(q.get('lvl') || 0), time = +(q.get('time') || 0)
  P.update = function (d) {
    if (!this.__init) {
      this.__init = true
      if (lvl) this.gameLevel = lvl
    }
    if (time && this.started && this.timer < time) this.timer = time
    orig.call(this, d)
    if (N && this.frameCount >= N && !this.over) this.gameOver()
  }
}

// fp=1: the gameplay state after every step (fp.mjs)
FP_STATE.iceway = (g) => g.debugState()
