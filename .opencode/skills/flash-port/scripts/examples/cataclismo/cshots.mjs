// Cataclismo: pictures of the moments of a game that are compared by eye with the original, played frame by frame
// (test=cata&hold=1): a round of level 12 (4 colours, stones), a line short of the round (the tip), a ring held by a stone,
// the lines being made, the points, the lava of the last third at 4 moments, the end of the game.
// usage: node cshots.mjs <dir> [level]      env: HPORT, PORT, EXTRA (url params: '&js=<another build>')
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const dir = process.argv[2], level = +(process.argv[3] || 1)
const b = await launch(+(process.env.PORT || 9885))
const shot = async (n) => { await b.sleep(120); await b.screenshot(`${dir}/${n}.png`, { x: 8, y: 8, width: 600, height: 460 }) }
const step = (n) => b.eval(`(() => { for (let i = 0; i < ${n}; i++) kk.game.__update(1) })()`)
const input = (x, y, p, r) => b.eval(`kk.game.level.input(${x}, ${y}, ${!!p}, ${!!r})`)
const at = (r, deg) => [300 + r * Math.cos(deg * Math.PI / 180), 230 + r * Math.sin(deg * Math.PI / 180)]
try {
  await b.goto(`${HOST}/game.html?game=cataclismo&cls=GameCataclismo&h=500&seed=123&test=cata&hold=1&solved=1&level=${level}${process.env.EXTRA || ''}`)
  await b.waitFor('!!(window.kk && kk.game && kk.game.level)', 60000)
  await step(4)
  await shot('1-board')
  // the outer ring half a cell away
  await input(...at(200, 0), true, false); await step(1); await input(...at(200, 14), false, false); await step(2)
  await shot('2-drag')
  await input(...at(200, 0), false, true); await step(2)
  // the tip of a round with too few lines (as many lines asked as 12)
  await b.eval('kk.game.level.__o = kk.game.level.roundObjective, kk.game.level.roundObjective = 12')
  await input(...at(200, 0), true, false); await step(1); await input(...at(200, -30), false, true); await step(3)
  await shot('3-tip-flash')
  await step(14)
  await shot('4-tip')
  await step(60)
  await b.eval('kk.game.level.roundObjective = kk.game.level.__o')
  // the lava (roundTimer: private to the build, set for the pictures)
  for (const [n, k] of [['5-lava-10', 0.70], ['6-lava-40', 0.80], ['7-lava-70', 0.90], ['8-lava-100', 0.995]]) {
    await b.eval(`kk.game.level.roundTimer = Math.floor(kk.game.level.roundDuration * ${k})`); await step(2); await shot(n)
  }
  await b.eval(`kk.game.level.roundTimer = 100`); await step(1)
  // the round made: the lines are there already (turned back by the tip)
  await input(...at(200, 0), true, false); await step(1); await input(...at(200, 1), false, true); await step(2)
  await shot('9-lines-flash'); await step(18)
  await shot('10-serpent'); await step(9)
  await shot('11-explode'); await step(9)
  await shot('12-points'); await step(16)
  await shot('13-next'); await step(16)
  await shot('14-appear'); await step(60)
  await b.eval(`kk.game.level.roundTimer = kk.game.level.roundDuration`)
  await step(12); await shot('15-over-1'); await step(24); await shot('16-over-2'); await step(25); await shot('17-over-3')
} catch (e) { console.log('ERROR', e.message.slice(0, 300)) }
const errs = b.consoleLines.filter((l) => /EXCEPTION|CRASH/i.test(l))
if (errs.length) console.log('LOGS', errs.slice(0, 3).map((l) => l.slice(0, 400)))
await b.close()
