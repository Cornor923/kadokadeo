// Animoz: a bot plays a game with real mouse events (or taps of a finger: TOUCH=1), then its replay is played on a desktop
// browser and the end states compared. Each turn it takes an animal (a click on it, the mouse passing over others first:
// their cards show) and moves it to a square that makes a line of its kind when it finds one (4, 3 pandas), otherwise to
// a square at random; it also cancels a move (a click on the animal taken), clicks out of the board, and presses on an
// animal to release on another square or out of the game (no click, like the CLICK of Flash). The animals it can take and
// the squares it can go to are read in the debug build (window.__animoz: buts, the squares with a button, sel).
// usage: node a3.mjs <rng seed> [replay speed] [shots dir]     env: EXTRA (url params), TOUCH=1 (touch screen), PORT,
//   HPORT, MAXT (moves before the bot plays at random only: the board fills up, the game ends)
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
import { writeFileSync } from 'node:fs'
let rs = +(process.argv[2] || 1)
const speed = +(process.argv[3] || 8)
const shots = process.argv[4]
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
const URL0 = HOST + '/game.html?game=animoz&cls=GameAnimoz&h=500&seed=123' + (process.env.EXTRA || '')
const PORT = +(process.env.PORT || 9940)
const MAXT = +(process.env.MAXT || 40)
const TOUCH = process.env.TOUCH === '1'
// the board: 8 x 8 squares of 40 px at (140, 70); a square id is x * 8 + y
const N = 8
const CELL = (id) => [140 + 40 * Math.floor(id / N) + 20, 70 + 40 * (id % N) + 20]
const FROG = 17, PANDA = 20

let b = await launch(PORT)
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1, pointerType: 'mouse' })
const touch = (type, pts) => b.send('Input.dispatchTouchEvent', { type, touchPoints: pts })
let mx = 300, my = 230
const moveTo = async (x, y) => {
  if (TOUCH) { mx = x; my = y; return }
  const n = 2 + rnd(4)
  for (let i = 1; i <= n; i++) { await mouse('mouseMoved', mx + (x - mx) * i / n, my + (y - my) * i / n); await b.sleep(15 + rnd(35)) }
  mx = x; my = y
}
// press at (x, y), release at (x2, y2) (a finger: no hover, the press is the first position)
const press = async (x, y, x2, y2, hold) => {
  if (TOUCH) {
    await touch('touchStart', [{ x: 8 + x, y: 8 + y, id: 1, radiusX: 4, radiusY: 4, force: 1 }])
    if (x2 !== x || y2 !== y) { await b.sleep(hold / 2); await touch('touchMove', [{ x: 8 + x2, y: 8 + y2, id: 1, radiusX: 4, radiusY: 4, force: 1 }]) }
    await b.sleep(hold)
    await touch('touchEnd', [])
  } else {
    await moveTo(x, y)
    await mouse('mousePressed', x, y, 1)
    await b.sleep(hold / 2)
    if (x2 !== x || y2 !== y) await moveTo(x2, y2)
    await b.sleep(hold / 2)
    await mouse('mouseReleased', x2, y2)
  }
}
const jit = () => rnd(21) - 10
const clickSquare = async (id) => {
  const [px, py] = CELL(id)
  await press(px + jit(), py + jit(), px + jit() / 2, py + jit() / 2, 40 + rnd(90))
  await b.sleep(60 + rnd(80))
}
// the length of the line of kind `t` through `to` once the animal of `from` is there (cells: id -> kind, -1 empty)
const lineLen = (cells, from, to, t) => {
  const c = cells.slice()
  c[from] = -1
  c[to] = t
  const x0 = Math.floor(to / N), y0 = to % N
  let best = 0
  for (const [dx, dy] of [[1, 0], [0, 1]]) {
    let n = 1
    for (let k = 1; ; k++) { const x = x0 + dx * k, y = y0 + dy * k; if (x >= N || y >= N || c[x * N + y] !== t) break; n++ }
    for (let k = 1; ; k++) { const x = x0 - dx * k, y = y0 - dy * k; if (x < 0 || y < 0 || c[x * N + y] !== t) break; n++ }
    best = Math.max(best, n)
  }
  return best
}
const state = () => b.eval('window.__over ? null : window.__animoz')
const stats = { moves: 0, lines: 0, cancels: 0, outside: 0, dragOut: 0, dragOther: 0, maxScore: 0 }
let data, liveOver, t = 0, snap = 0
// the animals that could not move this turn (taken, then the move cancelled): not taken again before the next turn
let blocked = new Set(), blockedTurn = -1
try {
  if (TOUCH) await b.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 })
  await b.goto(URL0)
  await b.waitFor('!!(window.kk && kk.game && window.__animoz)', 60000)
  for (;;) {
    const s = await state()
    if (!s) break
    if (s.buts.length === 0 || s.buts.length === N * N) {
      // the game plays (or a move waits: SelectTarget, every square a button, left over by a click that did not take)
      if (s.buts.length === N * N) { await clickSquare(s.sel.length ? s.sel[rnd(s.sel.length)] : rnd(N * N)); continue }
      if (!TOUCH && rnd(3) === 0) await moveTo(...CELL(rnd(N * N)))
      await b.sleep(80)
      continue
    }
    // SelectBall: the buttons are the animals that can be taken
    if (s.turns !== blockedTurn) { blocked = new Set(); blockedTurn = s.turns }
    const free = s.buts.filter((id) => !blocked.has(id))
    if (!free.length) { await clickSquare(s.buts[rnd(s.buts.length)]); continue }
    if (shots && snap < 60) await b.screenshot(shots + '/a' + String(snap++).padStart(2, '0') + '.png', { x: 8, y: 8, width: 600, height: 500 })
    const r = rnd(20)
    if (r === 0) {
      await press(10 + rnd(110), 80 + rnd(300), 10 + rnd(110), 80 + rnd(300), 40 + rnd(80))
      stats.outside++
      continue
    }
    if (r === 1 && !TOUCH) {
      // a press on an animal released out of the game: no click
      const [x, y] = CELL(s.buts[rnd(s.buts.length)])
      await press(x, y, 610 + rnd(40), 20 + rnd(400), 80 + rnd(120))
      stats.dragOut++
      continue
    }
    if (r === 2) {
      // a press on an animal released on another one: no click
      const [x, y] = CELL(s.buts[rnd(s.buts.length)])
      const [x2, y2] = CELL(s.buts[rnd(s.buts.length)])
      if (x2 !== x || y2 !== y) { await press(x, y, x2, y2, 80 + rnd(120)); stats.dragOther++; continue }
    }
    // the cards: the mouse passes over a few animals
    if (!TOUCH) for (let i = rnd(3); i > 0; i--) { await moveTo(...CELL(s.buts[rnd(s.buts.length)])); await b.sleep(150 + rnd(300)) }
    // the move that makes the longest line, else an animal at random
    let pick = free[rnd(free.length)], target = -1, len = 0
    if (t < MAXT) {
      // (the squares an animal can reach are only known once it is taken: the bot tries the free squares, the game
      // shows the right ones)
      for (const from of free) {
        const k = s.cells[from]
        if (k === FROG) continue
        for (let to = 0; to < N * N; to++) {
          if (s.cells[to] !== -1) continue
          const l = lineLen(s.cells, from, to, k)
          const need = k === PANDA ? 3 : 4
          if (l >= need && l > len) { len = l; pick = from; target = to }
        }
      }
    }
    await clickSquare(pick)
    // SelectTarget: every square is a button, the ones it can reach (sel) take it there, the others cancel
    let s2
    for (let i = 0; i < 40; i++) { s2 = await state(); if (!s2 || s2.buts.length === N * N || !s2.buts.length) break; await b.sleep(50) }
    if (!s2) break
    const targets = s2.buts.length === N * N ? s2.sel : []
    // (an animal that cannot move: a click cancels)
    if (!targets.length) { blocked.add(pick); if (s2.buts.length === N * N) { await clickSquare(pick); stats.cancels++ } continue }
    t++
    if (rnd(14) === 0) {
      // cancel: a click on the animal taken or on a square it cannot reach
      if (!TOUCH) await moveTo(...CELL(targets[rnd(targets.length)]))
      const other = [...Array(N * N).keys()].filter((id) => !targets.includes(id))
      await clickSquare(rnd(2) ? pick : other[rnd(other.length)])
      stats.cancels++
      continue
    }
    // the path shows under the mouse
    if (!TOUCH) for (let i = rnd(3); i > 0; i--) { await moveTo(...CELL(targets[rnd(targets.length)])); await b.sleep(100 + rnd(200)) }
    const to = targets.includes(target) ? target : targets[rnd(targets.length)]
    if (to === target) stats.lines++
    await clickSquare(to)
    stats.moves++
    await b.sleep(200)
  }
  await b.waitFor('!!(window.__logs.find(l => l.includes("Replay data:")))', 60000)
  liveOver = await b.eval('JSON.stringify(window.__over)')
  data = (await b.eval(`window.__logs.find(l => l.includes("Replay data:"))`)).split('Replay data: ')[1].trim()
  stats.maxScore = JSON.parse(liveOver).score
  console.log('live', liveOver.slice(0, 160), JSON.stringify(stats), 'replay chars', data.length)
  writeFileSync(gameDir('animoz', 'replays') + '/a_replay_' + process.argv[2] + (TOUCH ? '_touch' : '') + '.txt', data + '\n' + liveOver)
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
b = await launch(PORT + 50)
try {
  await b.goto(URL0 + '&replay=' + encodeURIComponent(data))
  await b.waitFor('!!(window.kk && kk.game && window.__animoz)', 60000)
  await b.eval(`kk.setReplaySpeed(${speed})`)
  await b.waitFor('!!window.__over', 900000)
  const rep = await b.eval('JSON.stringify(window.__over)')
  console.log('replay', rep === liveOver ? 'MATCH' : 'MISMATCH ' + rep.slice(0, 300))
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
