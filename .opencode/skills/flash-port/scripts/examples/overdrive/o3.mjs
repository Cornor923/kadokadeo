// Overdrive: a bot plays a League game with real inputs: it steers with the arrows (and ZQSD-WASD at times) between the
// vehicles, the mines and the edges of the road, goes for the bonuses, drives up the screen when the road is clear, starts the
// overdrive with Space or Control; at times it switches the mouse mode on (two clicks), steers and clicks, then gives the hand
// back to the arrows. TOUCH=1: the joystick and the button of a touch screen. Then its replay is played and the end states
// compared.
// usage: node o3.mjs <rng seed> [replay speed] [shots dir]    env: EXTRA (url params, e.g. '&test=od&lvl=12'), PORT, TOUCH=1,
//        MAXT (actions), CLUMSY=<n> (one move out of n is random: a short game)
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
import { writeFileSync, mkdirSync } from 'node:fs'
let rs = +(process.argv[2] || 1)
const speed = +(process.argv[3] || 8)
const shots = process.argv[4]
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
const URL0 = HOST + '/game.html?game=overdrive&cls=GameOverdrive&seed=123&h=500' + (process.env.EXTRA || '')
const PORT = +(process.env.PORT || 9660)
const TOUCH = process.env.TOUCH === '1'
const MAXT = +(process.env.MAXT || 40000)
const CLUMSY = +(process.env.CLUMSY || 0)
const K = { left: [37, 'ArrowLeft'], up: [38, 'ArrowUp'], right: [39, 'ArrowRight'], down: [40, 'ArrowDown'], space: [32, ' ', 'Space'],
  ctrl: [17, 'Control', 'ControlLeft'] }
const ALT = { left: [65, 'q', 'KeyA'], right: [68, 'd', 'KeyD'], up: [87, 'z', 'KeyW'], down: [83, 's', 'KeyS'] }
let b = await launch(PORT)
const send = (type, [code, k, c]) => b.send('Input.dispatchKeyEvent', { type, windowsVirtualKeyCode: code, nativeVirtualKeyCode: code, key: k, code: c || k })
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1 })
const touch = (type, pts) => b.send('Input.dispatchTouchEvent', { type, touchPoints: pts })
const held = new Map()
const down = async (name, alt) => {
  const kk = alt && ALT[name] ? ALT[name] : K[name]
  if (held.has(name)) { if (held.get(name) === kk) return; await send('keyUp', held.get(name)) }
  await send('keyDown', kk); held.set(name, kk)
}
const up = async (name) => { if (held.has(name)) { await send('keyUp', held.get(name)); held.delete(name) } }
const click = async (x, y) => { await mouse('mousePressed', x, y, 1); await b.sleep(50); await mouse('mouseReleased', x, y) }
const STATE = 'JSON.stringify(kk.game && kk.game.level ? kk.game.botState() : null)'
const stats = { mouse: 0, alias: 0, od: 0, touch: 0 }
const JX = 8 + 96, JY = 8 + 390
let joy = false, btn = false
const touchSet = async (dx, dy, press) => {
  const pts = []
  if (dx || dy) pts.push({ x: JX + dx * 40, y: JY + dy * 40, id: 1, radiusX: 4, radiusY: 4, force: 1 })
  if (press) pts.push({ x: 8 + 600 - 16 - 42, y: 8 + 500 - 16 - 42, id: 2, radiusX: 4, radiusY: 4, force: 1 })
  const was = joy || btn
  if (!pts.length) { if (was) await touch('touchEnd', []) }
  else if (!was) {
    // the joystick's centre is where the finger lands (dynamicCenter): first at the centre, then moved
    if (dx || dy) await touch('touchStart', [{ x: JX, y: JY, id: 1, radiusX: 4, radiusY: 4, force: 1 }])
    else await touch('touchStart', pts)
    await touch('touchMove', pts)
  } else await touch('touchMove', pts)
  joy = !!(dx || dy)
  btn = press
}
const BONUS = ['OArmor', 'OOverdrive']
// the way to go: [dx, dy] from -1 to 1
const steer = (s) => {
  const l = Math.max(s.road[0], s.ahead[0]) + 24, r = Math.min(s.road[1], s.ahead[1]) - 24
  const reach = 180 + s.speed * 6
  let best = null
  for (let x = Math.max(30, l); x <= Math.min(570, r); x += 16) {
    let c = Math.abs(x - s.x) * 0.25
    for (const t of s.things) {
      const dy = s.y - t.y
      if (t.k === 'OShooter' || t.k === 'OWarningShot' || t.k === 'PlayerCar') continue
      if (BONUS.includes(t.k)) { if (Math.abs(t.x - x) < 24 && dy > -60 && dy < 260) c -= 90; continue }
      if (t.k === 'OShot') continue
      const near = Math.abs(t.x - x) - t.w / 2 - 22
      if (dy > -t.h / 2 - 50 && dy < reach && near < 8) c += (s.od && t.k !== 'ORail' ? -20 : 1) * (reach - Math.max(0, dy)) * (near < 0 ? 1 : 0.4)
    }
    if (best === null || c < best[1]) best = [x, c]
  }
  const x = best ? best[0] : (s.road[0] + s.road[1]) / 2, danger = best ? best[1] : 200
  const shot = s.things.find((t) => t.k === 'OShot' || t.k === 'OWarningShot')
  let ty = danger > 120 ? 380 : danger > 40 ? 270 : 130
  if (shot && Math.abs(shot.y - ty) < 70) ty = shot.y > 230 ? shot.y - 110 : shot.y + 110
  return [x - s.x > 10 ? 1 : x - s.x < -10 ? -1 : 0, ty - s.y > 14 ? 1 : ty - s.y < -14 ? -1 : 0]
}
let data, liveOver, t = 0
try {
  if (TOUCH) await b.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 })
  await b.goto(URL0)
  await b.waitFor('!!(window.kk && kk.game && kk.game.level)', 60000)
  if (shots) mkdirSync(shots, { recursive: true })
  let snap = 0, mouseUntil = -1, aliasUntil = -1, odKey = 'space'
  for (; t < MAXT; t++) {
    const s = JSON.parse(await b.eval(STATE))
    if (!s || s.over) break
    if (shots && t % 40 === 0 && snap < 60) await b.screenshot(shots + '/o' + String(snap++).padStart(2, '0') + '.png', { x: 8, y: 8, width: 600, height: 500 })
    let [dx, dy] = steer(s)
    if (CLUMSY && rnd(CLUMSY) === 0) { dx = rnd(3) - 1; dy = rnd(3) - 1 }
    const od = !s.od && s.overdrive >= 147 && rnd(60) === 0
    if (TOUCH) {
      await touchSet(dx, dy, od); stats.touch++; if (od) stats.od++
      await b.sleep(25 + rnd(20))
      continue
    }
    // the mouse mode for a while
    if (mouseUntil < 0 && rnd(500) === 0) {
      for (const k of [...held.keys()]) await up(k)
      await click(s.x, Math.max(20, s.y - 60)); await b.sleep(150); await click(s.x, Math.max(20, s.y - 60))
      mouseUntil = t + 80 + rnd(100); stats.mouse++
    }
    if (mouseUntil >= 0) {
      const mx = Math.max(2, Math.min(597, s.x + dx * 60)), my = Math.max(2, Math.min(450, s.y + dy * 60))
      await mouse('mouseMoved', mx, my)
      if (od) { await click(mx, my); stats.od++ }
      if (t >= mouseUntil) mouseUntil = -1
      await b.sleep(25 + rnd(20))
      continue
    }
    if (aliasUntil < t && rnd(300) === 0) { aliasUntil = t + 50 + rnd(100); stats.alias++ }
    const alt = aliasUntil >= t
    if (dx > 0) { await up('left'); await down('right', alt) } else if (dx < 0) { await up('right'); await down('left', alt) } else { await up('left'); await up('right') }
    if (dy > 0) { await up('up'); await down('down', alt) } else if (dy < 0) { await up('down'); await down('up', alt) } else { await up('up'); await up('down') }
    if (od) { odKey = rnd(2) ? 'space' : 'ctrl'; await down(odKey); stats.od++ } else await up(odKey)
    await b.sleep(20 + rnd(20))
  }
  for (const k of [...held.keys()]) await up(k)
  if (TOUCH) await touchSet(0, 0, false)
  await b.waitFor('!!window.__over', 60000)
  await b.waitFor('!!(window.__logs.find(l => l.includes("Replay data:")))', 60000)
  liveOver = await b.eval('JSON.stringify(window.__over)')
  data = (await b.eval(`window.__logs.find(l => l.includes("Replay data:"))`)).split('Replay data: ')[1].trim()
  console.log('live', liveOver, JSON.stringify(stats), 'actions', t, 'replay chars', data.length)
  writeFileSync(gameDir('overdrive', 'replays') + '/o_replay_' + process.argv[2] + (TOUCH ? 't' : '') + '.txt', data + '\n' + liveOver)
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH|no frame/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
b = await launch(PORT + 1)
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
