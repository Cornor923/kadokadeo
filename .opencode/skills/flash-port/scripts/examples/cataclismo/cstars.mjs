// Cataclismo: scores of simulated players, for the steps of the stars (GameSeeder). The game is played frame by frame in
// the page (test=cata&hold=1), the moves given to Level.input: a player needs `think` seconds to see how to make a round
// (longer with more colours) and `move` seconds to turn a ring, both drawn around these means; they turn the fewest rings
// that make the lines asked. Prints the median score and round reached for each kind of player.
// usage: node cstars.mjs [games] [first player] [last player + 1]      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const GAMES = +(process.argv[2] || 20)
const PLAYERS = [['discovers', 9, 1.6], ['beginner', 6, 1.2], ['usual', 4, 1], ['good', 2.5, 0.8], ['very good', 1.5, 0.6], ['best', 0.8, 0.4]]
const PLAY = `(think, move, k) => {
  let rs = 1000 + k * 7919
  const rnd = () => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 8) / 0x7fffff }
  const g = kk.game, l = g.level, add = g.addScore
  let score = 0, over = false
  g.addScore = (n) => { score += n }
  g.endGame = () => { over = true }
  // another game: more boards drawn before its first one
  for (let i = 0; i < k; i++) l.newBoard()
  l.withoutSix = k % 3 === 0
  l.redraw()
  const at = (r, a) => [300 + r * Math.cos(a), 230 + r * Math.sin(a)], R = [62, 105, 148, 200]
  const step = (n) => { for (let i = 0; i < n && !over; i++) g.__update(1) }
  const lines = (m) => {
    let n = 0
    for (let id = 0; id < 12; id++) {
      const c = [0, 1, 2, 3].map((r) => l.items[r][(id - m[r] + 24) % 12])
      if (c.every((i) => i.type === 2 && i.color === c[0].color)) n++
    }
    return n
  }
  while (!over && l.levelNum < 80) {
    if (l.roundTimer > l.roundDuration) { step(1); continue }
    const T = [0, 1, 2, 3].map((r) => (l.items[r].some((i) => i.type === 1) ? [0] : [0, 1, -1, 2, -2, 3, -3, 4, -4, 5, -5, 6]))
    let best = null
    for (const a of T[0]) for (const b of T[1]) for (const c of T[2]) for (const d of T[3]) {
      const cost = [a, b, c, d].filter((v) => v).length
      if (best && cost >= best[0]) continue
      const n = lines([a, b, c, d])
      if (n >= l.roundObjective) best = [cost, [a, b, c, d]]
    }
    const level = l.levelNum
    step(Math.round(think * (0.6 + rnd() * 0.8) * 32 * (1 + Math.min(level, 20) / 20)))
    if (best) for (let r = 0; r < 4 && !over; r++) if (best[1][r]) {
      l.input(...at(R[r], 0), true, false); step(Math.round(move * (0.7 + rnd() * 0.6) * 32)); l.input(...at(R[r], best[1][r] * Math.PI / 6), false, true); step(2)
    }
    for (let i = 0; i < 300 && !over && l.levelNum === level; i++) step(1)
    for (let i = 0; i < 100 && !over && l.roundTimer === 0; i++) step(1)
    if (!best || l.levelNum === level) step(4000)
  }
  return [score, l.levelNum]
}`
const med = (v) => v.sort((a, b) => a - b)[v.length >> 1]
const b = await launch(+(process.env.PORT || 9889))
try {
  for (const [name, think, move] of PLAYERS.slice(+(process.argv[3] || 0), +(process.argv[4] || 99))) {
    const out = []
    for (let k = 0; k < GAMES; k++) {
      await b.goto(HOST + '/game.html?game=cataclismo&cls=GameCataclismo&h=500&seed=123&test=cata&hold=1&p=' + k)
      await b.waitFor('!!(window.kk && kk.game && kk.game.level)', 60000)
      out.push(await b.eval(`(${PLAY})(${think}, ${move}, ${k})`))
    }
    const s = out.map((o) => o[0]).sort((x, y) => x - y)
    console.log(name.padEnd(10), 'think', think, 's, turn', move, 's: median', med(out.map((o) => o[0])), 'round', med(out.map((o) => o[1])), 'from', s[0], 'to', s[s.length - 1])
  }
} catch (e) { console.log('ERROR', e.message.slice(0, 500)) }
await b.close()
