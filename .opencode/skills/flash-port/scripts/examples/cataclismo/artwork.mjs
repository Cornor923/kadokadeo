// Cataclismo: picture of the game drawn by the port during a round (the board of a round with 3 colours, the lava around
// it), for the start screen composed by artwork.py.
// usage: node artwork.mjs <out png>      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const out = process.argv[2]
const b = await launch(+(process.env.PORT || 9563))
try {
  await b.goto(HOST + '/game.html?game=cataclismo&cls=GameCataclismo&seed=123&h=500&test=cata&hold=1&level=13')
  await b.waitFor('!!(window.kk && kk.game && kk.game.level)', 60000)
  // (the end of the round: all the lava)
  await b.eval('(() => { const l = kk.game.level; kk.game.__update(1); l.roundTimer = Math.floor(l.roundDuration * 0.99); for (let i = 0; i < 3; i++) kk.game.__update(1) })()')
  await b.sleep(300)
  // (the FPS of the debug build does not belong to the start screen)
  await b.eval('kk.ff.onTick = () => {}; if (kk.fpsText) kk.fpsText.visible = false; kk.render()')
  await b.screenshot(out, { x: 8, y: 8, width: 600, height: 460 })
} finally {
  await b.close()
}
