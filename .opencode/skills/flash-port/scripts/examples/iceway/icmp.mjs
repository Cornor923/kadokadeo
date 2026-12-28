// Iceway: screenshots of the original (its SWF in Ruffle) and of the Arkadeo HTML5 port of the player, served by the
// Twinoid site of the player (TWINOID, default http://localhost:3101: /games/iceway/play, /new-iceway), to compare with
// the port: the intro, then the first level after a click, then a few seconds later.
// usage: node --experimental-websocket icmp.mjs [out dir]     env: TWINOID, PORT (DevTools), GPU=1 (Ruffle needs WebGL)
import { launch } from '../../harness/cdp.mjs'
import { gameDir } from '../../harness/paths.mjs'
const T = process.env.TWINOID || 'http://localhost:3101'
const out = process.argv[2] || gameDir('iceway', 'cmp')
const b = await launch(+(process.env.PORT || 9936))
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x, y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1 })
const click = async (x, y) => { await mouse('mouseMoved', x, y); await mouse('mousePressed', x, y, 1); await b.sleep(90); await mouse('mouseReleased', x, y) }
const rectOf = async (sel) => JSON.parse(await b.eval(`JSON.stringify((() => { const r = document.querySelector(${JSON.stringify(sel)}).getBoundingClientRect(); return { x: r.x, y: r.y, w: r.width, h: r.height } })())`))
try {
  for (const [name, url, start, area] of [
    ['orig', T + '/games/iceway/play', '#play-btn', 'ruffle-player, ruffle-embed, #player, embed, object'],
    ['html5', T + '/new-iceway', '.iw-play button', '#iw-canvas'],
  ]) {
    await b.goto(url)
    await b.sleep(4000)
    try { await b.eval(`document.querySelector(${JSON.stringify(start)}).click()`) } catch (e) { console.log(name, 'start', e.message) }
    await b.sleep(3000)
    const r = await rectOf(area)
    console.log(name, JSON.stringify(r))
    const clip = { x: r.x, y: r.y, width: Math.min(r.w, 600), height: Math.min(r.h, 480) }
    await b.screenshot(out + `/${name}-intro.png`, clip)
    await click(r.x + 300, r.y + 300)
    await b.sleep(4500)
    await b.screenshot(out + `/${name}-level.png`, clip)
    await b.sleep(4000)
    await b.screenshot(out + `/${name}-level2.png`, clip)
  }
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 10).join('\n').slice(0, 1500))
  await b.close()
}
