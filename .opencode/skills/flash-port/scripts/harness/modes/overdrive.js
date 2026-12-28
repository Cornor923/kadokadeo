// Overdrive: test modes. A test mode must do exactly the same thing in the live game and in its replay: only the frame
// counter of the game and the url decide.
//   test=od  inv=1       the car never breaks (its health comes back at each step)
//            lvl=<n>     the level of the League from the start (it goes up by 2: 4 the helicopters, 14 the mine trucks...), with
//                        its speed
//            land=<a|b>  the ground (screenshots)
//            od=<n>      a full overdrive every n frames of the game
//            put=<kind:dx:y[:version],...>  objects put on the road at the first frame (Game.testSpawn)
//            every=<n>   the same objects every n frames
//            empty=1     nothing but them on the road
//            frames=<n>  game over at that frame of the game, through the game's own end
//            hold=<n>    from that frame of the game, the game is not played any more and shown as it is (screenshots)
TEST_MODES.od = (P, q) => {
  const orig = P.update
  const inv = q.get('inv') === '1', lvl = +(q.get('lvl') || 0), od = +(q.get('od') || 0), empty = q.get('empty') === '1'
  const put = (q.get('put') || '').split(',').filter(Boolean).map((s) => s.split(':')), every = +(q.get('every') || 0)
  const N = +(q.get('frames') || 0), hold = +(q.get('hold') || 0), land = q.get('land')
  P.update = function (d) {
    if (!this.__init) {
      this.__init = true
      this.__last = -1
      if (lvl) this.testLevel(lvl)
    }
    const f = this.frameCount
    // (once per frame of the game: a step of KadoKadeo plays 0 to 2 of them)
    if (f !== this.__last && !this.level.gameIsOver) {
      this.__last = f
      if (f === 0 && land) this.testLand(land)
      if (empty) this.testEmpty()
      if (put.length && (f === 0 || (every && f % every === 0))) for (const [k, x, y, v] of put) this.testSpawn(k, +(x || 0), +(y || -100), v == null ? -1 : +v)
      if (inv) this.testInvincible()
      if (od && f > 0 && f % od === 0) this.testOverdrive()
      if (N && f >= N) this.level.gameOver()
    }
    if (hold && f >= hold) this.frameAcc = 0
    orig.call(this, d)
  }
}

// fp=1 (game.html, fp.mjs): the gameplay state after each step
FP_STATE.overdrive = (g) => g.level && g.level.player ? [g.debugState(), g.botState()] : null
