// Iceway: the intro of the first level (it waits for a click or a key) still there after 3 s, then started by Space: the
// frame the girl can play.
// usage: node --experimental-websocket ikey.mjs      env: HPORT, PORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const b = await launch(+(process.env.PORT || 9953))
const key = async (vk, k, code) => {
  await b.send('Input.dispatchKeyEvent', { type: 'keyDown', key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk })
  await b.sleep(80)
  await b.send('Input.dispatchKeyEvent', { type: 'keyUp', key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk })
}
const st = async () => JSON.parse(await b.eval('JSON.stringify(kk.game.botState())'))
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&seed=123&h=500')
  await b.waitFor('!!(window.kk && kk.game && kk.game.botState().step === 1)', 60000)
  await b.sleep(3000)
  const before = await st()
  console.log('intro after 3 s: step', before.step, 'transition', before.transition, 'frame', before.frame)
  await key(32, ' ', 'Space')
  await b.waitFor('kk.game.botState().step === 3 && !kk.game.botState().transition', 20000)
  console.log('Space: playing at frame', (await st()).frame)
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 5).join('\n'))
  await b.close()
}
