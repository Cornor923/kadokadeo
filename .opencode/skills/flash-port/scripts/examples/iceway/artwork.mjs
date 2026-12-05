// Iceway: picture of a level drawn by the port (the girl, her brother, the house), for the start screen composed by
// artwork.py.   usage: node --experimental-websocket artwork.mjs <out png>      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const out = process.argv[2]
const b = await launch(+(process.env.PORT || 9937))
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1 })
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&seed=123&h=500')
  await b.waitFor('!!(window.kk && kk.game && kk.game.botState().step === 1)', 60000)
  // (the intro waits for a click)
  await mouse('mouseMoved', 300, 300); await mouse('mousePressed', 300, 300, 1); await b.sleep(80); await mouse('mouseReleased', 300, 300)
  await mouse('mouseMoved', 590, 10)
  await b.waitFor('kk.game.botState().step === 3 && !kk.game.botState().transition', 60000)
  // the bubbles, the reset button and the timer (and the FPS of the debug build) do not belong to the start screen
  await b.eval('kk.ff.onTick = () => {}; const g = kk.game; g.get_container ? 0 : 0; g.button.set_visible(false); g.mcTimer.set_visible(false); ' +
    'kk.game.dm.getPlan(5).set_visible(false); if (kk.fpsText) kk.fpsText.visible = false; g.update(0); kk.render()')
  await b.screenshot(out, { x: 8, y: 8, width: 600, height: 460 })
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 5).join('\n'))
  await b.close()
}
