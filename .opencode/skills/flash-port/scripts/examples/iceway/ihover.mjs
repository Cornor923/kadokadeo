// Iceway: the path shown under the mouse (a square where the girl can stop), zoomed screenshots of the board.
// usage: node --experimental-websocket ihover.mjs      env: HPORT, KKP_WORK, PORT
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'
const b = await launch(+(process.env.PORT || 9935))
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1 })
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&seed=123&h=500')
  await b.waitFor('!!(window.kk && kk.game && kk.game.botState().step === 1)', 60000)
  await mouse('mouseMoved', 300, 300); await mouse('mousePressed', 300, 300, 1); await b.sleep(80); await mouse('mouseReleased', 300, 300)
  await b.waitFor('kk.game.botState().step === 3 && !kk.game.botState().transition', 60000)
  const s = JSON.parse(await b.eval('JSON.stringify(kk.game.botState())'))
  // the first square right of / under / left of / over the girl she can slide to
  const dir = gameDir('iceway', 'shots')
  let n = 0
  for (const [dx, dy] of [[1, 0], [0, 1], [-1, 0], [0, -1]]) {
    const cx = s.girl[0] + dx * 2, cy = s.girl[1] + dy * 2
    const x = s.ox + cx * 32 + 16, y = s.oy + cy * 32 + 16
    await mouse('mouseMoved', x - 40, y); await b.sleep(100); await mouse('mouseMoved', x, y); await b.sleep(300)
    await b.screenshot(dir + `/hover${n++}.png`, { x: 8, y: 8, width: 600, height: 500 })
  }
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 20).join('\n'))
  await b.close()
}
