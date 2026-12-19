// Animoz: picture of the game drawn by the port at the start of a game (the board, its first animals, the queue), for the
// start screen composed by artwork.py.
// usage: node artwork.mjs <out png>      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const out = process.argv[2]
const b = await launch(+(process.env.PORT || 9944))
try {
  await b.goto(HOST + '/game.html?game=animoz&cls=GameAnimoz&seed=123&h=500')
  // (the first turn: the animals of the queue have come in, the card has gone)
  await b.waitFor('!!(window.kk && kk.game && window.__animoz && window.__animoz.buts.length > 0)', 60000)
  await b.sleep(1500)
  // (the FPS of the debug build does not belong to the start screen)
  await b.eval('kk.ff.onTick = () => {}; if (kk.fpsText) kk.fpsText.visible = false; kk.render()')
  await b.screenshot(out, { x: 8, y: 8, width: 600, height: 460 })
} finally {
  await b.close()
}
