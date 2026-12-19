// Battle Sheep test modes (see game.html, with h=500: the canvas of an Arkadeo game). They only patch the game from the
// url: the same in the live game and in its replay.
// bs: lvl=<N> the League starts at level N (0: the first; the difficulty, the enclosures to take and the IA of that
//     level), bld=<i> every hidden building is the building i where the enclosure is big enough for it (0 Bunker,
//     1 Watch, 2 Fast, 3 Rage, 4 Plague, 5 MoreSex, 6 Slow, 7 Bonus: its draw is made anyway), win=<N> a level is won
//     with N enclosures (the victory and the next levels sooner)
TEST_MODES.bs = (P, q) => {
  const C = window.GameBattleSheep
  const lvl = +(q.get('lvl') || 0), bld = q.get('bld'), win = +(q.get('win') || 0)
  if (lvl) {
    // (the first level of each game made: a replay makes its game again, a seek too)
    const set = P.setLeagueLevel
    P.setLeagueLevel = function (l) { const first = !this.__lvlSet; this.__lvlSet = true; set.call(this, first ? lvl : l) }
  }
  if (win) {
    const diff = P.getDifficulty
    P.getDifficulty = function () {
      const d = diff.call(this)
      d.lEnd[0] = Math.min(d.lEnd[0], win)
      return d
    }
  }
  // (Game.testBuilding of the debug build)
  C.testBuilding = bld != null ? +bld : null
}

// fp=1 (game.html, fp.mjs): the gameplay state after each step
FP_STATE.battlesheep = (g) => (g.spots ? [g.endState()] : null)
