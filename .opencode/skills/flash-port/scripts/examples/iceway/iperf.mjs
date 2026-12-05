// Iceway with the real GPU (GPU=1): the girl slides (random arrows) through several levels, the screens between them clicked
// through (the score, the circle that shows the level, the generation behind the screen); prints the shader programs
// compiled after the start of the game (warmShaders: none expected), the length of the browser frames and the longest ones
// with the frame and the step of the game. Measure without vsync (a copy of cdp.mjs started with --disable-gpu-vsync
// --disable-frame-rate-limit: CDP=<its path>), a capped 60 frames/s hides the cost of a frame.
// DPR=1.5 CSSW=696: a page at 150 % showing the canvas 696 px wide like the site.
// usage: GPU=1 node --experimental-websocket iperf.mjs [seconds]      env: EXTRA, PORT, HPORT, DPR, CSSW, CDP
const { launch } = await import(process.env.CDP || '../../harness/cdp.mjs')
const { HOST } = await import('../../harness/paths.mjs')
const secs = +(process.argv[2] || 60)
const b = await launch(+(process.env.PORT || 9691))
if (process.env.DPR)
  await b.send('Emulation.setDeviceMetricsOverride', { width: 900, height: 800, deviceScaleFactor: +process.env.DPR, mobile: false })
if (process.env.CSSW)
  await b.send('Page.addScriptToEvaluateOnNewDocument', { source: `document.addEventListener('DOMContentLoaded', () => {
    const s = document.createElement('style'); s.textContent = 'canvas { width: ${+process.env.CSSW}px !important; height: ${+process.env.CSSW * 5 / 6}px !important }'
    document.head.appendChild(s) })` })
const KEYS = [[37, 'ArrowLeft'], [38, 'ArrowUp'], [39, 'ArrowRight'], [40, 'ArrowDown']]
const key = async ([code, k], hold) => {
  await b.send('Input.dispatchKeyEvent', { type: 'keyDown', windowsVirtualKeyCode: code, nativeVirtualKeyCode: code, key: k, code: k })
  await b.sleep(hold)
  await b.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: code, nativeVirtualKeyCode: code, key: k, code: k })
}
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1 })
const click = async (x, y) => { await mouse('mouseMoved', x, y); await mouse('mousePressed', x, y, 1); await b.sleep(80); await mouse('mouseReleased', x, y) }
let rs = 7
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&h=500&seed=123' + (process.env.EXTRA || ''))
  await b.waitFor('!!(window.kk && kk.game && kk.game.frameCount > 0)', 60000)
  await b.eval(`(() => {
    const S = kk.renderer.shader
    window.__progs = []
    const gen = S.generateShader.bind(S)
    S.generateShader = function (shader) { const t = performance.now(); const r = gen(shader); __progs.push({ ms: +(performance.now() - t).toFixed(1), frame: kk.game.frameCount }); return r }
    window.__ft = []
    window.__long = []
    let last = performance.now()
    PIXI.Ticker.system.add(() => { const t = performance.now(); __ft.push(t - last); if (t - last > 34) __long.push([+(t - last).toFixed(0), kk.game.frameCount, kk.game.botState().step]); last = t })
  })()`)
  const t0 = Date.now()
  while (Date.now() - t0 < secs * 1000) {
    if (await b.eval('!!window.__over')) break
    const s = JSON.parse(await b.eval('JSON.stringify(kk.game.botState())'))
    if (s.transition || s.step !== 3) { if (rnd(3) === 0) await click(300, 300); await b.sleep(150); continue }
    if (!s.moving) await key(KEYS[rnd(4)], 60)
    await b.sleep(100)
  }
  const r = JSON.parse(await b.eval(`JSON.stringify({ progs: __progs, n: __ft.length, long: __long.slice(0, 40),
    st: kk.game.debugState(), med: (() => { const a = __ft.slice(30).sort((x, y) => x - y); return a.length ? [a[a.length >> 1], a[Math.floor(a.length * 0.95)], a[Math.floor(a.length * 0.99)], a[a.length - 1]].map((v) => +v.toFixed(1)) : [] })() })`))
  console.log('shaders after the start', r.progs.length, JSON.stringify(r.progs))
  console.log('browser frames', r.n, 'median / p95 / p99 / max ms', JSON.stringify(r.med))
  console.log('frames > 34 ms', r.long.length, JSON.stringify(r.long))
  console.log('state', JSON.stringify(r.st))
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
