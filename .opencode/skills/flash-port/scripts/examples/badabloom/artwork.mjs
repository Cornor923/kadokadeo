// Bad a Bloom: picture of a board drawn by the port, its first root grown and the second on its way, for the start screen
// composed by artwork.py.   usage: node --experimental-websocket artwork.mjs <out png>      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const out = process.argv[2]
const b = await launch(+(process.env.PORT || 9957))
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' && !buttons ? 'none' : 'left', buttons, clickCount: 1 })
// (the first board of the seed 123)
const ROOTS = [
  [[4, 1], [3, 1], [3, 0], [1, 0], [1, 2], [5, 2], [5, 3], [2, 3], [2, 4], [4, 4], [4, 5], [5, 5], [5, 6]],
  [[3, 5], [1, 5], [1, 6], [4, 6], [4, 3], [6, 3], [6, 5]],
]
try {
  await b.goto(HOST + '/game.html?game=badabloom&cls=GameBadaBloom&seed=123&h=500')
  await b.waitFor('!!(window.kk && kk.game && kk.game.botState().state === "PLAY")', 60000)
  const s = JSON.parse(await b.eval('JSON.stringify(kk.game.botState())'))
  const xy = ([x, y]) => [s.ox + (x + 0.5) * s.tile, s.oy + (y + 0.5) * s.tile]
  for (const [i, r] of ROOTS.entries()) {
    await mouse('mouseMoved', ...xy(r[0]))
    await mouse('mousePressed', ...xy(r[0]), 1)
    await b.sleep(120)
    // (the last one stays in the hand of the player, one square before its tree)
    for (const p of i ? r.slice(1, -1) : r.slice(1)) { await mouse('mouseMoved', ...xy(p), 1); await b.sleep(120) }
    if (!i) await mouse('mouseReleased', ...xy(r[r.length - 1]))
    await b.sleep(i ? 60 : 900)
  }
  // the clock, the points of the board (and the FPS of the debug build) do not belong to the start screen
  await b.eval('kk.ff.onTick = () => {}; kk.game.view.depthManager.getPlan(7).set_visible(false); ' +
    'if (kk.fpsText) kk.fpsText.visible = false; kk.game.update(0); kk.render()')
  await b.screenshot(out, { x: 8, y: 8, width: 600, height: 460 })
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 5).join('\n'))
  await b.close()
}
