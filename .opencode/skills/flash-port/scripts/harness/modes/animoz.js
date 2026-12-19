// Animoz test modes (see game.html, with h=500: the canvas of an Arkadeo game). They only patch the game from its
// counters and the url: the same in the live game and in its replay.
// az: types=<i,j,...> the animals that come (getPoolType: the board at the start, the queue) are these kinds in turn
//     (indexes of BallType: 0-2 the plain ones, 3 mouse, 4 ghost, 6 lion, 7 sheep, 8 gnu, 9 squirrel, 10 elephant,
//     11 koala, 12 hyena, 13 bear, 14 hen, 15 piouz, 17 frog, 18 chameleon, 19 snake, 20 panda; the draw of the game is
//     made anyway, its result replaced: the random stays the same), so every animal and its power shows in a few games;
//     bonus=<N> every Nth turn a bonus comes on the board (the draw of Game.newTurn answered 0); end=<N> the game ends at
//     its frame N (Game.endGame: two kinds of animals make lines for ever)
TEST_MODES.az = (P, q) => {
  const types = (q.get('types') || '').split(',').filter((x) => x !== '').map(Number)
  const bonus = +(q.get('bonus') || 0), end = +(q.get('end') || 0)
  if (end) {
    const update = P.updateGame
    P.updateGame = function () {
      update.call(this)
      if (this.frameCount + 1 >= end) this.endGame()
    }
  }
  if (types.length) {
    const get = P.getPoolType
    P.getPoolType = function () {
      get.call(this)
      this.__poolDraws = (this.__poolDraws || 0) + 1
      return window.__animozTypes[types[this.__poolDraws % types.length]]
    }
  }
  if (bonus) {
    // the draw random(FREQ_BONUS << bonuses on the board) after the queue moved (the first draw of newTurn is the
    // free square that says whether the board is full)
    const newTurn = P.newTurn, random = P.random
    P.newTurn = function () {
      let n = 0
      for (const sq of this.squares) if (sq.bonus != null) n++
      this.__bonusDraw = this.turns % bonus === bonus - 1 ? 14 << n : 0
      this.__draws = 0
      try { newTurn.call(this) } finally { this.__bonusDraw = 0 }
    }
    P.random = function (n) {
      const v = random.call(this, n)
      if (this.__bonusDraw && this.__draws++ > 0 && n === this.__bonusDraw) { this.__bonusDraw = 0; return 0 }
      return v
    }
  }
}

// fp=1 (game.html, fp.mjs): the gameplay state after each step
FP_STATE.animoz = (g) => (g.squares ? [g.endState()] : null)
