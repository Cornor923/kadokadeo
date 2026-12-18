// Iceway: a bot plays a League game with real inputs, then its replay is played and the end states compared.
// It reads the board (botState), finds the slides that take the girl to her brother then home (a search over the squares
// where she stops), and plays them: with the arrows (and ZQSD), by a click on the square where she will stop (the mouse
// shows the path first), or with a finger (TOUCH=1: a tap there). Now and then a useless slide (no perfect bonus), a reset
// (the button, or Enter), a click on a bubble; it clicks or presses a key (Space, Enter, an arrow) to skip the screens
// between the levels, and waits on some.
// usage: node --experimental-websocket i3.mjs <rng seed> [replay speed] [shots dir]
//        env: EXTRA (url params, e.g. '&test=iw&frames=6000&lvl=6'), PORT, TOUCH=1, KEYS=1 (keyboard only),
//             MOUSE=1 (mouse only), MAXT (actions)
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
import { writeFileSync } from 'node:fs'
let rs = +(process.argv[2] || 1)
const speed = +(process.argv[3] || 8)
const shots = process.argv[4]
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
const URL0 = HOST + '/game.html?game=iceway&cls=GameIceWay&seed=123&h=500' + (process.env.EXTRA || '')
const PORT = +(process.env.PORT || 9934)
const TOUCH = process.env.TOUCH === '1'
const KEYS = process.env.KEYS === '1'
const MOUSE = process.env.MOUSE === '1'
const MAXT = +(process.env.MAXT || 100000)
let b = await launch(PORT)
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1 })
const touch = (type, pts) => b.send('Input.dispatchTouchEvent', { type, touchPoints: pts })
const KEY = {
  37: ['ArrowLeft', 'ArrowLeft', 37], 38: ['ArrowUp', 'ArrowUp', 38], 39: ['ArrowRight', 'ArrowRight', 39], 40: ['ArrowDown', 'ArrowDown', 40],
  13: ['Enter', 'Enter', 13], 32: [' ', 'Space', 32], q: ['q', 'KeyA', 65], z: ['z', 'KeyW', 87], d: ['d', 'KeyD', 68], s: ['s', 'KeyS', 83],
}
const key = async (k, hold) => {
  const [kk, code, vk] = KEY[k]
  await b.send('Input.dispatchKeyEvent', { type: 'keyDown', key: kk, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk })
  await b.sleep(hold)
  await b.send('Input.dispatchKeyEvent', { type: 'keyUp', key: kk, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk })
}
const STATE = 'JSON.stringify(kk.game ? kk.game.botState() : null)'
const stats = { keys: 0, clicks: 0, taps: 0, wasted: 0, resets: 0, enter: 0, skips: 0, keySkips: 0, bubbles: 0, levels: 0 }
let mx = 300, my = 300
const moveTo = async (x, y) => {
  const n = 3 + rnd(4)
  for (let i = 1; i <= n; i++) { await mouse('mouseMoved', mx + (x - mx) * i / n, my + (y - my) * i / n); await b.sleep(10 + rnd(20)) }
  mx = x; my = y
}
// a click: moved there (the path shows), pressed, released (a finger: touched, held, lifted)
const click = async (x, y) => {
  if (TOUCH) {
    await touch('touchStart', [{ x: 8 + x, y: 8 + y, id: 1, radiusX: 4, radiusY: 4, force: 1 }])
    await b.sleep(90 + rnd(60))
    await touch('touchEnd', [])
    stats.taps++
    return
  }
  await moveTo(x, y)
  await b.sleep(60 + rnd(40))
  await mouse('mousePressed', x, y, 1)
  await b.sleep(50 + rnd(50))
  await mouse('mouseReleased', x, y)
  stats.clicks++
}

// ---------------------------------------------------------------- the board: where a slide stops (GridCellTools)
const CTOP = 1, CBOTTOM = 2, CLEFT = 4, CRIGHT = 8
const DIRS = [[0, -1, 38, CTOP, CBOTTOM, 'z'], [1, 0, 39, CRIGHT, CLEFT, 'd'], [0, 1, 40, CBOTTOM, CTOP, 's'], [-1, 0, 37, CLEFT, CRIGHT, 'q']]
const slide = (s, x, y, d) => {
  const [dx, dy, , from, to] = DIRS[d]
  for (let i = 0; i < 40; i++) {
    const nx = x + dx, ny = y + dy
    if (nx < 0 || ny < 0 || nx >= s.w || ny >= s.h) break
    if ((s.cells[y * s.w + x] & from) || (s.cells[ny * s.w + nx] & to)) break
    x = nx; y = ny
  }
  return [x, y]
}
// the shortest list of slides from a square to another: [[dir, stop x, stop y]...]
const solve = (s, from, goal) => {
  const k = (p) => p[0] + ',' + p[1]
  const prev = new Map([[k(from), null]])
  const q = [from]
  while (q.length) {
    const p = q.shift()
    if (p[0] === goal[0] && p[1] === goal[1]) {
      const path = []
      let c = k(p)
      while (prev.get(c)) { const [pk, d, stop] = prev.get(c); path.unshift([d, stop[0], stop[1]]); c = pk }
      return path
    }
    for (let d = 0; d < 4; d++) {
      const n = slide(s, p[0], p[1], d)
      if (!prev.has(k(n))) { prev.set(k(n), [k(p), d, n]); q.push(n) }
    }
  }
  return null
}
const cellXY = (s, cx, cy) => [s.ox + cx * 32 + 16, s.oy + cy * 32 + 16]

let live, data, liveOver, t = 0, lastLevel = -1
try {
  if (TOUCH) await b.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 })
  await b.goto(URL0)
  await b.waitFor('!!(window.kk && kk.game && kk.game.frameCount > 0)', 60000)
  let snap = 0
  for (; t < MAXT; t++) {
    const s = JSON.parse(await b.eval(STATE))
    if (!s || s.over) break
    if (shots && t % 40 === 0 && snap < 40) await b.screenshot(shots + '/i' + String(snap++).padStart(2, '0') + '.png', { x: 8, y: 8, width: 600, height: 500 })
    // the screens between the levels (and the intro: a click is needed)
    if (s.step !== 3 || s.transition) {
      if (s.transition && (s.step === 1 || s.step === 5 || s.step === 0) && rnd(100) < (s.level === 0 ? 30 : 8)) {
        if (!TOUCH && !MOUSE && rnd(2)) { await key([32, 13, 37, 38, 39, 40][rnd(6)], 60 + rnd(40)); stats.keySkips++ }
        else { await click(100 + rnd(400), 100 + rnd(250)); stats.skips++ }
      }
      await b.sleep(80)
      continue
    }
    if (s.moving) { await b.sleep(30); continue }
    if (s.level !== lastLevel) { lastLevel = s.level; stats.levels++ }
    const r = rnd(100)
    // a reset now and then (the button or Enter): the girl back at her start
    if (r < 4) {
      if (KEYS || (!MOUSE && !TOUCH && rnd(2))) { await key(13, 70 + rnd(40)); stats.enter++ }
      else { await click(s.button[0] + 29, s.button[1] + 22); stats.resets++ }
      await b.sleep(150)
      continue
    }
    // the next slide of the solution, or a useless one
    const goal = s.boyFound ? s.home : s.boy
    let plan = solve(s, s.girl, goal)
    let d
    if (!plan || !plan.length || r < 12) {
      d = rnd(4)
      const stop = slide(s, s.girl[0], s.girl[1], d)
      if (stop[0] === s.girl[0] && stop[1] === s.girl[1]) continue
      plan = [[d, stop[0], stop[1]]]
      stats.wasted++
    }
    const [dir, sx, sy] = plan[0]
    const useKeys = KEYS || (!MOUSE && !TOUCH && rnd(100) < 45)
    if (useKeys) {
      const k = rnd(3) ? DIRS[dir][2] : DIRS[dir][5]
      await key(k, 50 + rnd(60)); stats.keys++
    } else {
      // a square of the path: where she stops, or one on the way
      const [gx, gy] = s.girl, len = Math.abs(sx - gx) + Math.abs(sy - gy)
      const i = rnd(3) ? len : 1 + rnd(len)
      const [px, py] = cellXY(s, gx + DIRS[dir][0] * i, gy + DIRS[dir][1] * i)
      await click(px + rnd(9) - 4, py + rnd(9) - 4)
      // a bubble over the girl, clicked
      if (!TOUCH && rnd(100) < 5) { const [bx, by] = cellXY(s, sx, sy); await click(bx + 30, by - 40); stats.bubbles++ }
    }
    await b.sleep(120 + rnd(80))
  }
  await b.waitFor('!!window.__over', 900000)
  await b.waitFor('!!(window.__logs.find(l => l.includes("Replay data:")))', 60000)
  liveOver = await b.eval('JSON.stringify(window.__over)')
  data = (await b.eval(`window.__logs.find(l => l.includes("Replay data:"))`)).split('Replay data: ')[1].trim()
  live = JSON.parse(liveOver).score
  console.log('live', liveOver, JSON.stringify(stats), 'actions', t, 'replay chars', data.length)
  writeFileSync(gameDir('iceway', 'replays') + '/i_replay_' + process.argv[2] + (TOUCH ? 't' : '') + '.txt', data + '\n' + liveOver)
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
b = await launch(PORT + 50)
try {
  await b.goto(URL0 + '&replay=' + encodeURIComponent(data))
  await b.waitFor('!!(window.kk && kk.game)', 60000)
  await b.eval(`kk.setReplaySpeed(${speed})`)
  await b.waitFor('!!window.__over', 900000)
  const rep = await b.eval('JSON.stringify(window.__over)')
  console.log('replay', rep, rep === liveOver ? 'MATCH' : 'MISMATCH')
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
