// Bad a Bloom with the real GPU (GPU=1): a game of the bot (its replay, written by b3.mjs) played again at its speed; prints
// the shader programs compiled after the start of the game (warmShaders: none expected), the length of the browser frames
// and the longest ones with the frame of the game. Measure without vsync (a copy of cdp.mjs started with
// --disable-gpu-vsync --disable-frame-rate-limit: CDP=<its path>), a capped 60 frames/s hides the cost of a frame.
// DPR=1.5 CSSW=696: a page at 150 % showing the canvas 696 px wide like the site.
// usage: GPU=1 node --experimental-websocket bperf.mjs <replay file> [seconds]      env: EXTRA, PORT, HPORT, DPR, CSSW, CDP
import { readFileSync } from 'node:fs'
const { launch } = await import(process.env.CDP || '../../harness/cdp.mjs')
const { HOST } = await import('../../harness/paths.mjs')
const data = readFileSync(process.argv[2], 'utf8').split('\n')[0].trim()
const secs = +(process.argv[3] || 40)
const b = await launch(+(process.env.PORT || 9959))
if (process.env.DPR)
  await b.send('Emulation.setDeviceMetricsOverride', { width: 900, height: 800, deviceScaleFactor: +process.env.DPR, mobile: false })
if (process.env.CSSW)
  await b.send('Page.addScriptToEvaluateOnNewDocument', { source: `document.addEventListener('DOMContentLoaded', () => {
    const s = document.createElement('style'); s.textContent = 'canvas { width: ${+process.env.CSSW}px !important; height: ${+process.env.CSSW * 5 / 6}px !important }'
    document.head.appendChild(s) })` })
try {
  await b.goto(HOST + '/game.html?game=badabloom&cls=GameBadaBloom&h=500&seed=123' + (process.env.EXTRA || '') + '&replay=' + encodeURIComponent(data))
  await b.waitFor('!!(window.kk && kk.game && kk.game.frameCount > 0)', 60000)
  await b.eval(`(() => {
    const S = kk.renderer.shader
    window.__progs = []
    const gen = S.generateShader.bind(S)
    S.generateShader = function (shader) { const t = performance.now(); const r = gen(shader); __progs.push({ ms: +(performance.now() - t).toFixed(1), frame: kk.game.frameCount }); return r }
    window.__ft = []
    window.__long = []
    let last = performance.now()
    PIXI.Ticker.system.add(() => { const t = performance.now(); __ft.push(t - last); if (t - last > 34 && kk.game) __long.push([+(t - last).toFixed(0), kk.game.frameCount]); last = t })
  })()`)
  const t0 = Date.now()
  while (Date.now() - t0 < secs * 1000 && !(await b.eval('!!window.__over'))) await b.sleep(250)
  const r = JSON.parse(await b.eval(`JSON.stringify({ progs: __progs, n: __ft.length, long: __long.slice(0, 40),
    st: kk.game ? kk.game.frameCount : null, med: (() => { const a = __ft.slice(30).sort((x, y) => x - y); return a.length ? [a[a.length >> 1], a[Math.floor(a.length * 0.95)], a[Math.floor(a.length * 0.99)], a[a.length - 1]].map((v) => +v.toFixed(1)) : [] })() })`))
  console.log('shaders after the start', r.progs.length, JSON.stringify(r.progs))
  console.log('browser frames', r.n, 'median / p95 / p99 / max ms', JSON.stringify(r.med))
  console.log('frames > 34 ms', r.long.length, JSON.stringify(r.long))
  console.log('state', JSON.stringify(r.st))
} finally {
  const errs = b.consoleLines.filter(l => /EXCEPTION|rror|CRASH/i.test(l)); if (errs.length) console.log(errs.slice(0, 3).join('\n').slice(0, 2000))
  await b.close()
}
