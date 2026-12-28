// Bad a Bloom: test modes. A test mode must do exactly the same thing in the live game and in its replay: only the frame
// counter of the game and the url decide.
//   test=bb  frames=<n>  game over at that frame of the game, through the game's own end (Game.gameOver)
//            lvl=<n>     the first board is the n-th of the League (its size: 7 to 11 squares, 3 pairs of trees from the 5th)
//            time=<n>    the time never under n frames (the time raised before each step): long games, every size of board
//            start=<n>   the time at the start, in frames
//            bonus=1     a time bonus on every board
TEST_MODES.bb = (P, q) => {
  const N = +(q.get('frames') || 0), lvl = +(q.get('lvl') || 0), time = +(q.get('time') || 0), start = +(q.get('start') || 0)
  const { update, init } = P
  P.init = function () {
    if (!this.__init) {
      this.__init = true
      if (lvl) this.gamelevel = lvl
      if (start) this.time = start
    }
    init.call(this)
  }
  P.update = function (d) {
    if (time && this.time < time) this.time = time
    update.call(this, d)
    if (N && this.frameCount >= N && !this.over) this.gameOver()
  }
  if (q.get('bonus')) {
    const initLevel = P.initLevel
    P.initLevel = function () {
      const random = this.rand.random
      this.rand.random = () => 0
      const orig = this.rand
      try {
        // (the first draw of initLevel only: the bonus)
        this.rand.random = function (n) { orig.random = random; random.call(orig, n); return 0 }
        initLevel.call(this)
      } finally { orig.random = random }
    }
  }
}

// fp=1: the gameplay state after every step (fp.mjs)
FP_STATE.badabloom = (g) => g.debugState()
