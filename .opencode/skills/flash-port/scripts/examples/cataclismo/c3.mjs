// Cataclismo: a bot plays a game with real mouse events (or a finger: TOUCH=1), then its replay is played on a desktop
// browser and the end states compared. It reads the board (window.__cataclismo of the debug build), looks for the turns of
// the 4 rings that make the lines of the round, and turns them one after the other; it also turns a ring for nothing,
// lets go of it out of the game, clicks a ring held by a stone, touches a ring while the lines are being made (they are
// cancelled, then made again), and presses the bar under the game (nothing).
// usage: node c3.mjs <rng seed> [replay speed] [shots dir]     env: EXTRA (url params, e.g. '&test=cata&time=700'),
//   TOUCH=1 (touch screen), PORT, HPORT, ROUNDS (rounds made before the bot lets the time run out), SPEED (of the live game)
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
import { writeFileSync } from 'node:fs'
let rs = +(process.argv[2] || 1)
const speed = +(process.argv[3] || 8)
const shots = process.argv[4]
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
const URL0 = HOST + '/game.html?game=cataclismo&cls=GameCataclismo&h=500&seed=123' + (process.env.EXTRA || '')
const PORT = +(process.env.PORT || 9884)
const ROUNDS = +(process.env.ROUNDS || 6)
const TOUCH = process.env.TOUCH === '1'
const CX = 300, CY = 230
// the middle of each ring
const R = [62, 105, 148, 200]

let b = await launch(PORT)
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1, pointerType: 'mouse' })
const touch = (type, pts) => b.send('Input.dispatchTouchEvent', { type, touchPoints: pts.map(([x, y]) => ({ x: 8 + x, y: 8 + y, id: 1, radiusX: 4, radiusY: 4, force: 1 })) })
let mx = 300, my = 230
const down = (x, y) => (TOUCH ? touch('touchStart', [[x, y]]) : mouse('mousePressed', x, y, 1))
const move = async (x, y, held) => {
  if (TOUCH) { if (held) await touch('touchMove', [[x, y]]) } else await mouse('mouseMoved', x, y, held ? 1 : 0)
  mx = x; my = y
}
const up = () => (TOUCH ? touch('touchEnd', []) : mouse('mouseReleased', mx, my))
const at = (r, deg) => [CX + r * Math.cos(deg * Math.PI / 180), CY + r * Math.sin(deg * Math.PI / 180)]
const wait = 25 / speed0()
function speed0() { return +(process.env.SPEED || 1) }
// turn the ring by n cells (30 degrees each, clockwise), from a cell drawn at random
const turn = async (ring, n, out) => {
  const a0 = rnd(12) * 30 + rnd(9) - 4, a1 = a0 + n * 30 + rnd(9) - 4
  await move(...at(R[ring], a0)); await b.sleep(wait)
  await down(...at(R[ring], a0)); await b.sleep(wait)
  const steps = 2 + Math.abs(n)
  for (let i = 1; i <= steps; i++) { await move(...at(R[ring] + (out ? 0 : rnd(9) - 4), a0 + (a1 - a0) * i / steps), true); await b.sleep(wait) }
  if (out) { await move(...at(330, a1), true); await b.sleep(wait) }
  await up()
}
const lines = (cells, m) => {
  let n = 0
  for (let id = 0; id < 12; id++) {
    const c = [0, 1, 2, 3].map((r) => cells[r * 12 + (id - m[r] + 24) % 12])
    if (c[0] > 20 && c.every((v) => v === c[0])) n++
  }
  return n
}
// the turns (-6 ... 5 cells) of the rings making at least n lines, the least moves first; a ring with a stone cannot turn
const solve = (s) => {
  const locked = [0, 1, 2, 3].map((r) => s.cells.slice(r * 12, r * 12 + 12).some((c) => c >= 10 && c < 20))
  const T = (r) => (locked[r] ? [0] : [0, 1, -1, 2, -2, 3, -3, 4, -4, 5, -5, 6])
  let best = null
  for (const a of T(0)) for (const c of T(1)) for (const d of T(2)) for (const e of T(3)) {
    const m = [a, c, d, e], n = lines(s.cells, m)
    if (n < s.objective) continue
    const cost = m.filter((v) => v).length * 100 - n
    if (!best || cost < best.cost) best = { cost, m, n }
  }
  return { best, locked }
}
// (null: the game is over; the page of the browser lost: an error, not the end of the game)
const state = async () => {
  const s = await b.eval('window.__over ? null : window.__cataclismo || "lost: " + location.href')
  if (typeof s === 'string') throw new Error(s)
  return s
}
const stats = { turns: 0, rounds: 0, useless: 0, out: 0, stone: 0, cancelled: 0, bar: 0, stuck: 0, maxLevel: 0 }
let data, liveOver, snap = 0, lastLevel = 0
const t0 = Date.now()
const shot = async () => { if (shots && snap < 60) await b.screenshot(shots + '/c' + String(snap++).padStart(2, '0') + '.png', { x: 8, y: 8, width: 600, height: 500 }) }
try {
  if (TOUCH) await b.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 })
  await b.goto(URL0)
  await b.waitFor('!!(window.kk && kk.game && window.__cataclismo)', 60000)
  if (speed0() !== 1) await b.eval(`kk.setReplaySpeed(${speed0()})`)
  while (true) {
    const s = await state()
    if (!s) break
    if (process.env.DBG && s.level !== lastLevel) { lastLevel = s.level; console.log(((Date.now() - t0) / 1000).toFixed(1) + ' s', 'level', s.level, 'frame', s.frame, 'score', s.score) }
    stats.maxLevel = Math.max(stats.maxLevel, s.level)
    if (s.step !== 'GPlay' || stats.rounds >= ROUNDS) { if (stats.rounds >= ROUNDS && s.timer % 5 === 0) await shot(); await b.sleep(60); continue }
    await shot()
    const r = rnd(14)
    if (r === 0) { await turn(rnd(4), rnd(5) - 2); stats.useless++; continue }
    if (r === 1) { await turn(rnd(4), rnd(5) - 2, true); stats.out++; continue }
    if (r === 2) { await move(200 + rnd(200), 480); await down(mx, my); await b.sleep(wait); await up(); stats.bar++; continue }
    const { best, locked } = solve(s)
    const st = locked.indexOf(true)
    if (st >= 0 && r === 3) { await turn(st, 2); stats.stone++; continue }
    if (!best) { stats.stuck++; await turn(rnd(4), 1); await b.sleep(100); continue }
    const todo = best.m.map((n, i) => [i, n]).filter(([, n]) => n)
    for (const [ring, n] of todo) { await turn(ring, n); stats.turns++; await b.sleep(wait * 2) }
    await b.sleep(120 / speed0())
    let t = await state()
    if (t && t.step === 'GShake') {
      if (rnd(4) === 0) {
        // the lines being made cancelled by another turn, then made again
        await turn(rnd(4), 1); stats.cancelled++
        continue
      }
      for (let i = 0; i < 100 && t && t.step !== 'GPlay'; i++) { await b.sleep(80 / speed0()); await shot(); t = await state() }
      stats.rounds++
    }
  }
  await b.waitFor('!!window.__logs.find(l => l.includes("Replay data:"))', 60000)
  await shot()
  liveOver = await b.eval('window.__over')
  data = (await b.eval(`window.__logs.find(l => l.includes("Replay data:"))`)).split('Replay data: ')[1].trim()
} catch (e) { console.log('LIVE ERROR', e.message.slice(0, 300)) }
const errs = b.consoleLines.filter((l) => /EXCEPTION|CRASH|error/i.test(l) && !/Failed to load resource/.test(l))
if (errs.length) console.log('LIVE LOGS', errs.slice(0, 4).map((l) => l.slice(0, 400)))
await b.close()
if (!data) process.exit(1)
// (kept for cseek.mjs)
writeFileSync(gameDir('cataclismo', 'replays') + '/' + process.argv[2] + (TOUCH ? 't' : '') + '.txt', data + '\n' + JSON.stringify(liveOver))
// (another port: the first browser may still be closing)
b = await launch(PORT + 50)
let rep
try {
  await b.goto(URL0 + '&replay=' + encodeURIComponent(data))
  await b.waitFor('!!(window.kk && kk.game)', 60000)
  await b.eval(`kk.setReplaySpeed(${speed})`)
  await b.waitFor('!!window.__over', 240000)
  rep = await b.eval('window.__over')
} catch (e) { console.log('REPLAY ERROR', e.message.slice(0, 300)) }
const errs2 = b.consoleLines.filter((l) => /EXCEPTION|CRASH|error/i.test(l) && !/Failed to load resource/.test(l))
if (errs2.length) console.log('REPLAY LOGS', errs2.slice(0, 4).map((l) => l.slice(0, 400)))
await b.close()
const same = JSON.stringify(rep) === JSON.stringify(liveOver)
console.log(same ? 'MATCH' : 'MISMATCH', 'seed', process.argv[2], 'score', liveOver.score, 'level', liveOver.level, 'frames', liveOver.frame, JSON.stringify(stats), 'replay', data.length)
if (!same) { console.log('live  ', JSON.stringify(liveOver)); console.log('replay', JSON.stringify(rep)); process.exit(1) }
