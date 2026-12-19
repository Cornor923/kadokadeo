// Battle Sheep: a bot plays a game with real mouse events (or a finger: TOUCH=1), then its replay is played on a desktop
// browser and the end states compared. It sends its animals with a click on one of its enclosures then a click on the
// target, or presses on its enclosure and releases on the target (a drag, the gesture of a finger); it takes the neutral
// enclosures it can, attacks the enemy, reinforces its own; it also clicks the field (the selection is dropped), clicks
// its selected enclosure again (dropped too), presses on an enclosure and releases out of the game, and moves over the
// enclosures (the frames of the selection, the descriptions of the buildings). After MAXT actions it sends everything
// to the enemy until it has nothing left (the game is lost).
// usage: node b3.mjs <rng seed> [replay speed] [shots dir]     env: EXTRA (url params, e.g. '&test=bs&bld=4&lvl=3'),
//   TOUCH=1 (touch screen), PORT, HPORT, MAXT (actions before the bot gives up)
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
import { writeFileSync } from 'node:fs'
let rs = +(process.argv[2] || 1)
const speed = +(process.argv[3] || 8)
const shots = process.argv[4]
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
const URL0 = HOST + '/game.html?game=battlesheep&cls=GameBattleSheep&h=500&seed=123' + (process.env.EXTRA || '')
const PORT = +(process.env.PORT || 9874)
const MAXT = +(process.env.MAXT || 60)
const TOUCH = process.env.TOUCH === '1'
// the owners (Game.Race): 0 None, 1 Auk (the computer), 2 Sheep (the player)
const NONE = 0, AUK = 1, SHEEP = 2

let b = await launch(PORT)
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1, pointerType: 'mouse' })
const touch = (type, pts) => b.send('Input.dispatchTouchEvent', { type, touchPoints: pts })
let mx = 300, my = 230
const moveTo = async (x, y) => {
  if (TOUCH) { mx = x; my = y; return }
  const n = 2 + rnd(3)
  for (let i = 1; i <= n; i++) { await mouse('mouseMoved', mx + (x - mx) * i / n, my + (y - my) * i / n); await b.sleep(10 + rnd(30)) }
  mx = x; my = y
}
// press at (x, y), release at (x2, y2), moving there in between (a finger: no hover, the press is the first position)
const press = async (x, y, x2, y2, hold) => {
  if (TOUCH) {
    await touch('touchStart', [{ x: 8 + x, y: 8 + y, id: 1, radiusX: 4, radiusY: 4, force: 1 }])
    if (x2 !== x || y2 !== y) {
      await b.sleep(hold / 3)
      await touch('touchMove', [{ x: 8 + (x + x2) / 2, y: 8 + (y + y2) / 2, id: 1, radiusX: 4, radiusY: 4, force: 1 }])
      await b.sleep(hold / 3)
      await touch('touchMove', [{ x: 8 + x2, y: 8 + y2, id: 1, radiusX: 4, radiusY: 4, force: 1 }])
    }
    await b.sleep(hold / 3)
    await touch('touchEnd', [])
  } else {
    await moveTo(x, y)
    await mouse('mousePressed', x, y, 1)
    await b.sleep(hold / 2)
    if (x2 !== x || y2 !== y) {
      const n = 3 + rnd(4)
      for (let i = 1; i <= n; i++) { await mouse('mouseMoved', x + (x2 - x) * i / n, y + (y2 - y) * i / n, 1); await b.sleep(15 + rnd(25)) }
      mx = x2; my = y2
    }
    await b.sleep(hold / 2)
    await mouse('mouseReleased', x2, y2)
  }
}
// a point of the click box of an enclosure (the field, its fence)
const at = (s) => [s[4] + rnd(17) - 8, s[5] + rnd(25) - 12]
const click = async (s) => { const [x, y] = at(s); await press(x, y, x, y, 40 + rnd(90)); await b.sleep(40 + rnd(80)) }
const state = () => b.eval('window.__over ? null : window.__battlesheep')
const stats = { sent: 0, drag: 0, field: 0, again: 0, dragOut: 0, hover: 0, levels: 0, maxLevel: 0, giveUp: 0 }
let data, liveOver, t = 0
try {
  if (TOUCH) await b.send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 })
  await b.goto(URL0)
  await b.waitFor('!!(window.kk && kk.game && window.__battlesheep)', 60000)
  let snap = 0, lastLevel = 0
  for (;;) {
    const s = await state()
    if (!s) break
    if (s.level !== lastLevel) { stats.levels++; lastLevel = s.level; stats.maxLevel = Math.max(stats.maxLevel, s.level) }
    if (s.step !== 'Play' || s.spots.length === 0) { await b.sleep(80); continue }
    const mine = s.spots.filter((p) => p[1] === SHEEP)
    const enemy = s.spots.filter((p) => p[1] === AUK)
    const neutral = s.spots.filter((p) => p[1] === NONE)
    if (!mine.length) { await b.sleep(100); continue }
    t++
    if (shots && snap < 60 && t % 3 === 0) await b.screenshot(shots + '/b' + String(snap++).padStart(2, '0') + '.png', { x: 8, y: 8, width: 600, height: 500 })
    const giveUp = t > MAXT
    const from = mine.slice().sort((p, q) => q[2] - p[2])[giveUp ? 0 : rnd(Math.min(2, mine.length))]
    const send = Math.floor(from[2] / 2)
    // the target: a neutral enclosure it can take, an enemy one, one of its own
    let to = null
    if (giveUp) {
      to = enemy.length ? enemy[rnd(enemy.length)] : null
      stats.giveUp++
    } else {
      const r = rnd(10)
      const weak = neutral.filter((p) => p[2] < send).sort((p, q) => p[2] - q[2])
      if (r < 5 && weak.length) to = weak[rnd(Math.min(3, weak.length))]
      else if (r < 8 && enemy.length) to = enemy[rnd(enemy.length)]
      else if (mine.length > 1) to = mine.filter((p) => p !== from)[rnd(mine.length - 1)]
      else if (neutral.length) to = neutral[rnd(neutral.length)]
    }
    const r = rnd(16)
    if (!giveUp && r === 0) {
      // the field: the selection is dropped
      await click(from)
      await press(20 + rnd(560), 60 + rnd(380), 20 + rnd(560), 60 + rnd(380), 40 + rnd(60))
      stats.field++
      continue
    }
    if (!giveUp && r === 1) {
      // the enclosure selected clicked again: dropped
      await click(from); await click(from)
      stats.again++
      continue
    }
    if (!giveUp && r === 2 && !TOUCH) {
      // a press on its enclosure released out of the game: selected, nothing sent
      const [x, y] = at(from)
      await press(x, y, 615 + rnd(40), 20 + rnd(400), 80 + rnd(120))
      await click(from)
      stats.dragOut++
      continue
    }
    if (!giveUp && r === 3 && !TOUCH) {
      // over the enclosures (the descriptions of the buildings)
      for (let i = 0; i < 3; i++) { const p = s.spots[rnd(s.spots.length)]; await moveTo(...at(p)); await b.sleep(150 + rnd(250)) }
      stats.hover++
      continue
    }
    if (!to) { await b.sleep(150); continue }
    if (TOUCH || rnd(3) === 0) {
      const [x, y] = at(from), [x2, y2] = at(to)
      await press(x, y, x2, y2, 150 + rnd(200))
      stats.drag++
    } else {
      await click(from)
      if (rnd(3) === 0) await moveTo(...at(s.spots[rnd(s.spots.length)]))
      await click(to)
    }
    stats.sent++
    await b.sleep(giveUp ? 200 : 300 + rnd(900))
  }
  await b.waitFor('!!(window.__logs.find(l => l.includes("Replay data:")))', 60000)
  liveOver = await b.eval('JSON.stringify(window.__over)')
  data = (await b.eval(`window.__logs.find(l => l.includes("Replay data:"))`)).split('Replay data: ')[1].trim()
  console.log('live', liveOver.slice(0, 160), JSON.stringify(stats), 'actions', t, 'replay chars', data.length)
  writeFileSync(gameDir('battlesheep', 'replays') + '/b_replay_' + process.argv[2] + (TOUCH ? '_touch' : '') + '.txt', data + '\n' + liveOver)
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
b = await launch(PORT + 50)
try {
  await b.goto(URL0 + '&replay=' + encodeURIComponent(data))
  await b.waitFor('!!(window.kk && kk.game && window.__battlesheep)', 60000)
  await b.eval(`kk.setReplaySpeed(${speed})`)
  await b.waitFor('!!window.__over', 1800000)
  const rep = await b.eval('JSON.stringify(window.__over)')
  console.log('replay', rep === liveOver ? 'MATCH' : 'MISMATCH ' + rep.slice(0, 300))
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
