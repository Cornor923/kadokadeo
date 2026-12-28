// Overdrive: picture of a chase drawn by the port (the car between bikes, trucks and a helicopter), for the start screen
// composed by artwork.py.   usage: node artwork.mjs <out png>      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const out = process.argv[2]
const put = 'shooter:0:120,OTruck:-190:60:666,OSportCar:190:290:0,OHarley:120:90:1,OHarley:180:40:3,OSons:-110:60:1,OSons:-60:-10:2,OBus:240:-120:0,OTrio:-60:190:1'
const b = await launch(+(process.env.PORT || 9934))
try {
  await b.goto(HOST + '/game.html?game=overdrive&cls=GameOverdrive&seed=123&h=500&test=od&land=a&empty=1&inv=1&hold=26&put=' + put)
  await b.waitFor('!!(window.kk && kk.game && kk.game.level)', 60000)
  await b.send('Input.dispatchKeyEvent', { type: 'keyDown', windowsVirtualKeyCode: 38, nativeVirtualKeyCode: 38, key: 'ArrowUp', code: 'ArrowUp' })
  await b.sleep(420)
  await b.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 38, nativeVirtualKeyCode: 38, key: 'ArrowUp', code: 'ArrowUp' })
  await b.waitFor('kk.game.frameCount >= 26', 60000)
  await b.sleep(300)
  // the dashboard (and the FPS of the debug build) do not belong to the start screen
  await b.eval('kk.ff.onTick = () => {}; kk.game.level.dashboard.set_visible(false); if (kk.fpsText) kk.fpsText.visible = false; kk.render()')
  await b.screenshot(out, { x: 8, y: 8, width: 600, height: 458 })
} finally {
  await b.close()
}
