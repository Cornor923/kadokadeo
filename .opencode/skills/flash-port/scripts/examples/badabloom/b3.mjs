// Bad a Bloom: a bot plays a League game with real inputs, then its replay is played and the end states compared.
// It reads the board (botState), looks for a root between the two trees of each colour (random detours by the squares, the
// best one kept: points, crossings), and draws it with the mouse, or with a finger (TOUCH=1). Now and then it draws too fast
// (squares jumped: Game.slope), goes back on its steps, lets the root go and takes it again in the middle, clicks an empty
// square, leaves the game with the button held.
// usage: node --experimental-websocket b3.mjs <rng seed> [replay speed] [shots dir]
//        env: EXTRA (url params, e.g. '&test=bb&lvl=9'), PORT, TOUCH=1, SKILL (detours tried, default 60: a good player;
//             0: the shortest roots), CELL (ms per square, default 45),
//             THINK (ms before each root, default 0: a player looks first), CLEAN=1 (no mistake), NOREPLAY=1
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
import { writeFileSync, mkdirSync } from 'node:fs'
let rs = +(process.argv[2] || 1)
const speed = +(process.argv[3] || 8)
const shots = process.argv[4]
const rnd = (n) => { rs = (Math.imul(rs, 1103515245) + 12345) & 0x7fffffff; return (rs >> 16) % n }
const URL0 = HOST + '/game.html?game=badabloom&cls=GameBadaBloom&seed=123&h=500' + (process.env.EXTRA || '')
const PORT = +(process.env.PORT || 9951)
const TOUCH = process.env.TOUCH === '1', CLEAN = process.env.CLEAN === '1'
const SKILL = +(process.env.SKILL || 60), CELL = +(process.env.CELL || 45), THINK = +(process.env.THINK || 0)
if (shots) mkdirSync(shots, { recursive: true })
let b = await launch(PORT)
const at = (x, y) => [{ x: 8 + x, y: 8 + y, id: 1, radiusX: 4, radiusY: 4, force: 1 }]
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' && !buttons ? 'none' : 'left', buttons, clickCount: 1 })
// (nothing pressed on the end screen: it would start another game)
let pressed = false
const down = async (x, y) => {
  if (await b.eval('!!window.__over')) return
  pressed = true
  if (TOUCH) return b.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: at(x, y) })
  await mouse('mouseMoved', x, y)
  await mouse('mousePressed', x, y, 1)
}
const move = (x, y) => !TOUCH ? mouse('mouseMoved', x, y, pressed ? 1 : 0) : pressed ? b.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: at(x, y) }) : null
const up = async (x, y) => {
  if (!pressed) return
  pressed = false
  await (TOUCH ? b.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }) : mouse('mouseReleased', x, y))
}
const state = async () => JSON.parse(await b.eval('JSON.stringify(kk.game && !window.__over ? kk.game.botState() : null)'))
const stats = { roots: 0, fast: 0, back: 0, retake: 0, empty: 0, out: 0, boards: 0, failed: 0 }
let snap = 0
const shot = async (n) => { if (shots) await b.screenshot(`${shots}/${n || 'b' + String(snap++).padStart(2, '0')}.png`, { x: 8, y: 8, width: 600, height: 500 }) }

// ---------------------------------------------------------------- the search of a root
const D = [[1, 0], [-1, 0], [0, 1], [0, -1]]
// h / v: the squares a root crosses along x / y; the shortest way from `a` to `b`, no other tree on it
const bfs = (s, occ, a, b, blocked) => {
  const W = s.w, start = a[1] * W + a[0], goal = b[1] * W + b[0]
  const prev = new Map([[start, -1]]), q = [start]
  while (q.length) {
    const c = q.shift()
    if (c === goal) { const p = []; for (let k = c; k !== start; k = prev.get(k)) p.unshift([k % W, (k / W) | 0]); return p }
    const o = rnd(4)
    for (let i = 0; i < 4; i++) {
      const [dx, dy] = D[(i + o) % 4], x = (c % W) + dx, y = ((c / W) | 0) + dy, n = y * W + x
      if (x < 0 || y < 0 || x >= W || y >= s.h || prev.has(n) || (n !== goal && blocked.has(n))) continue
      if (dx ? occ.h[n] : occ.v[n]) continue
      prev.set(n, c); q.push(n)
    }
  }
  return null
}
const lay = (s, occ, from, p, type) => {
  let [x, y] = from
  for (const [nx, ny] of p) {
    const k = nx !== x ? 'h' : 'v'
    occ[k][y * s.w + x] = occ[k][ny * s.w + nx] = type
    x = nx; y = ny
  }
}
const value = (s, occ) => {
  let t = 0
  for (let i = 0; i < s.squares.length; i++) {
    const h = occ.h[i], v = occ.v[i]
    if (h && v && occ.fullH(i) && occ.fullV(i)) t += h !== v ? 5000 : 1000
    else if (h || v) t += s.squares[i].p
  }
  return t
}
const newOcc = (s, o) => {
  const occ = { h: o ? o.h.slice() : s.squares.map(() => 0), v: o ? o.v.slice() : s.squares.map(() => 0), links: new Set(o ? o.links : []) }
  occ.fullH = (i) => occ.links.has(i + 'l') && occ.links.has(i + 'r')
  occ.fullV = (i) => occ.links.has(i + 't') && occ.links.has(i + 'b')
  return occ
}
const layLinks = (s, occ, from, p, type) => {
  let [x, y] = from
  for (const [nx, ny] of p) {
    const a = y * s.w + x, c = ny * s.w + nx
    if (nx > x) { occ.links.add(a + 'r'); occ.links.add(c + 'l') } else if (nx < x) { occ.links.add(a + 'l'); occ.links.add(c + 'r') }
    else if (ny > y) { occ.links.add(a + 'b'); occ.links.add(c + 't') } else { occ.links.add(a + 't'); occ.links.add(c + 'b') }
    x = nx; y = ny
  }
  lay(s, occ, from, p, type)
}
// the roots of the whole board: [[from, squares]...]
const plan = (s) => {
  const types = [...new Set(s.trees.map((t) => t.type))], pair = (t) => s.trees.filter((o) => o.type === t).map((o) => [o.x, o.y])
  const blocked = new Set(s.trees.map((t) => t.y * s.w + t.x))
  const tries = SKILL ? SKILL * 12 : 30
  let best = null, bestV = -1
  for (let n = 0; n < tries; n++) {
    const occ = newOcc(s), roots = []
    let ok = true, len = 0
    for (const t of types) {
      const [a, c] = pair(t)
      let cur = a, p = []
      for (let w = SKILL ? rnd(5) : 0; w > 0 && ok; w--) {
        const to = [rnd(s.w), rnd(s.h)]
        if (blocked.has(to[1] * s.w + to[0]) || (to[0] === cur[0] && to[1] === cur[1])) continue
        const leg = bfs(s, occ, cur, to, blocked)
        if (!leg || !leg.length) continue
        layLinks(s, occ, cur, leg, t + 1); p = p.concat(leg); cur = to
      }
      const leg = bfs(s, occ, cur, c, blocked)
      if (!leg) { ok = false; break }
      layLinks(s, occ, cur, leg, t + 1)
      p = p.concat(leg); roots.push([a, p, t]); len += p.length
    }
    if (!ok) continue
    // (points per second: the time to draw it + the slide of the next board)
    const v = SKILL ? value(s, occ) / (len * CELL / 1000 + 5.5) : 1000 - len
    if (v > bestV) { bestV = v; best = roots }
  }
  return best
}

// ---------------------------------------------------------------- the drawing
const xy = (s, [x, y], j = 0) => [s.ox + (x + 0.5) * s.tile + (j ? rnd(2 * j + 1) - j : 0), s.oy + (y + 0.5) * s.tile + (j ? rnd(2 * j + 1) - j : 0)]
const draw = async (s, [from, p, type]) => {
  const all = [from, ...p]
  const j = CLEAN ? 0 : Math.floor(s.tile / 5)
  await down(...xy(s, from, j))
  await b.sleep(75)
  let i = 1
  while (i < all.length) {
    const r = CLEAN ? 50 : rnd(100)
    if (r < 2 && i > 3 && i < all.length - 2) {
      // back on its steps, then on again
      stats.back++
      for (let k = i - 2; k >= i - 3; k--) { await move(...xy(s, all[k], j)); await b.sleep(CELL + 25) }
      i -= 2
      continue
    }
    if (r < 4 && i > 2 && i < all.length - 2) {
      // let go, taken again on the last square
      stats.retake++
      await b.sleep(80); await up(...xy(s, all[i - 1])); await b.sleep(90)
      await down(...xy(s, all[i - 1], j)); await b.sleep(75)
    }
    if (r === 4 && !TOUCH) { stats.out++; await move(rnd(2) ? 5 : 595, 470); await b.sleep(60); await move(...xy(s, all[i - 1])); await b.sleep(70); return false }
    let step = 1
    if (r > 94 && i + 1 < all.length && all[i + 1][0] !== all[i - 1][0] && all[i + 1][1] === all[i - 1][1]) { step = 2; stats.fast++ }
    i += step - 1
    await move(...xy(s, all[i], j))
    await b.sleep(CELL)
    i++
  }
  await b.sleep(70)
  await up(...xy(s, all[all.length - 1]))
  // (a hand takes longer than a step of the game to press again)
  await b.sleep(90)
  const n = await state()
  const ok = !n || n.over || n.state !== 'PLAY' || n.paths.some((q) => q.type === type && q.completed)
  if (!ok && process.env.DEBUG) console.log('failed', JSON.stringify(all), JSON.stringify(n.paths), JSON.stringify(n.trees))
  return ok
}

let live, data, liveOver, lastLevel = 0
try {
  if (TOUCH) await b.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 })
  await b.goto(URL0)
  await b.waitFor('!!(window.kk && kk.game && kk.game.frameCount > 1)', 60000)
  for (;;) {
    let s = await state()
    if (!s || s.over) break
    if (s.state !== 'PLAY') { await b.sleep(30); continue }
    if (s.level !== lastLevel) { lastLevel = s.level; stats.boards++; if (snap < 30) await shot() }
    const roots = plan(s)
    if (!roots) { console.log('no root', JSON.stringify(s.trees)); break }
    if (!CLEAN && rnd(6) === 0) { stats.empty++; const e = [rnd(s.w), rnd(s.h)]; if (!s.trees.some((t) => t.x === e[0] && t.y === e[1])) { await down(...xy(s, e)); await b.sleep(60); await up(...xy(s, e)); await b.sleep(50) } }
    let done = true
    for (const r of roots) { stats.roots++; await b.sleep(THINK); if (!(await draw(s, r))) { done = false; stats.failed++; break } if (snap < 30 && r === roots[0]) await shot() }
    if (done) { if (snap < 30) { await b.sleep(120); await shot(); await b.sleep(400); await shot() } }
    else {
      // a tree clicked takes its root away
      for (const [from] of roots) { await up(0, 0); await b.sleep(50); await down(...xy(s, from)); await b.sleep(75); await up(...xy(s, from)); await b.sleep(50) }
    }
    await b.sleep(40)
  }
  await b.waitFor('!!window.__over', 60000)
  await b.waitFor('!!(window.__logs.find(l => l.includes("Replay data:")))', 60000)
  liveOver = await b.eval('JSON.stringify(window.__over)')
  data = (await b.eval(`window.__logs.find(l => l.includes("Replay data:"))`)).split('Replay data: ')[1].trim()
  live = JSON.parse(liveOver)
  console.log('live', liveOver, JSON.stringify(stats), 'replay chars', data.length)
  writeFileSync(gameDir('badabloom', 'replays') + '/b_replay_' + process.argv[2] + (TOUCH ? 't' : '') + '.txt', data + '\n' + liveOver)
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
if (!process.env.NOREPLAY) {
  b = await launch(PORT + 50)
  try {
    await b.goto(URL0 + '&replay=' + encodeURIComponent(data))
    await b.waitFor('!!(window.kk && kk.game)', 60000)
    await b.eval(`kk.setReplaySpeed(${speed})`)
    await b.waitFor('!!window.__over', 300000)
    const rep = await b.eval('JSON.stringify(window.__over)')
    console.log('replay', rep, rep === liveOver ? 'MATCH' : 'MISMATCH')
  } finally {
    const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
    await b.close()
  }
}
