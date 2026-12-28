// Cataclismo test modes (see game.html, with h=500: the canvas of an Arkadeo game). They only patch the game from the url:
// the same in the live game and in its replay.
// cata: level=<N> the game starts at the round N (its board is made for that round: time, colours, stones)
//       time=<N> every round lasts at most N frames (40 a second), so a game ends sooner
//       solved=1 the rings are not turned at the start of a round but the outer one, by one cell: one move makes the round
//       hold=1 the game does not run by itself: a measure script plays its frames one by one (game.flashFrame())
TEST_MODES.cata = (P, q) => {
  const T = window.GameCataclismo.TEST
  const level = +(q.get('level') || 0), time = +(q.get('time') || 0)
  if (level) T.level = level
  if (time) T.maxTime = time
  if (q.get('solved')) T.solved = true
  if (q.get('hold')) { P.__update = P.update; P.update = function () {} }
}

// fp=1 (game.html, fp.mjs): the gameplay state after each step
FP_STATE.cataclismo = (g) => (g.level && g.endState ? [g.endState()] : null)
