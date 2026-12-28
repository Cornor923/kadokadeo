// Iceway: loads the game in the harness, clicks through the intro, shows the console errors and takes screenshots.
// usage: node --experimental-websocket i0.mjs [seconds] [extra url params]     env: HPORT, KKP_WORK, PORT (DevTools)
import { launch } from '../../harness/cdp.mjs'
import { HOST, gameDir } from '../../harness/paths.mjs'

const secs = +(process.argv[2] || 6)
const extra = process.argv[3] || ''
const b = await launch(+(process.env.PORT || 9933))
const click = async (x, y) => {
  for (const type of ['mouseMoved', 'mousePressed', 'mouseReleased']) {
    await b.send('Input.dispatchMouseEvent', { type, x: x + 8, y: y + 8, button: 'left', buttons: type === 'mousePressed' ? 1 : 0, clickCount: 1 })
    await new Promise((r) => setTimeout(r, 80))
  }
}
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&seed=123&h=500' + extra)
  await b.waitFor('!!(window.kk && kk.game && kk.game.frameCount > 0)', 60000)
  const dir = gameDir('iceway', 'shots')
  await new Promise((r) => setTimeout(r, 1500))
  await b.screenshot(dir + '/i0-intro.png', { x: 8, y: 8, width: 600, height: 500 })
  await click(300, 300)
  for (let i = 0; i < 3; i++) {
    await new Promise((r) => setTimeout(r, secs * 1000 / 3))
    await b.screenshot(dir + `/i0-${i}.png`, { x: 8, y: 8, width: 600, height: 500 })
  }
  console.log(await b.eval('JSON.stringify(kk.game.debugState())'))
  console.log(await b.eval('JSON.stringify(kk.game.botState())'))
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 20).join('\n'))
  await b.close()
}
