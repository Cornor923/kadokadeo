// Battle Sheep with the real GPU (GPU=1): the replay of a bot game (b3.mjs) played at normal speed (the swarms, the
// fights, the effects of the buildings, the victories and the slides between the levels); prints the shader programs
// compiled after the start of the game (warmShaders: none expected) and the browser frames per second, each second from
// 25 % of the replay to its end, and the frames over 50 ms (with the frame of the game). Measure without vsync (a copy of cdp.mjs started with --disable-gpu-vsync
// --disable-frame-rate-limit: CDP=<its path>), a capped 60 frames/s hides the cost of a frame.
// DPR=1.5 CSSW=696: a page at 150 % showing the canvas 696 px wide like the site.
// usage: GPU=1 node --experimental-websocket bperf.mjs <replay file> [extra url params of its game]
//        env: PORT, HPORT, DPR, CSSW, CDP
import { readFileSync } from 'node:fs'
const { launch } = await import(process.env.CDP || '../../harness/cdp.mjs')
const { HOST } = await import('../../harness/paths.mjs')
const [data] = readFileSync(process.argv[2], 'utf8').split('\n')
const URL0 = HOST + '/game.html?game=battlesheep&cls=GameBattleSheep&h=500&seed=123' + (process.argv[3] || '')
const b = await launch(+(process.env.PORT || 9691))
if (process.env.DPR)
  await b.send('Emulation.setDeviceMetricsOverride', { width: 900, height: 800, deviceScaleFactor: +process.env.DPR, mobile: false })
if (process.env.CSSW)
  await b.send('Page.addScriptToEvaluateOnNewDocument', { source: `document.addEventListener('DOMContentLoaded', () => {
    const s = document.createElement('style'); s.textContent = 'canvas { width: ${+process.env.CSSW}px !important; height: ${+process.env.CSSW * 5 / 6}px !important }'
    document.head.appendChild(s) })` })
try {
  await b.goto(URL0 + '&replay=' + encodeURIComponent(data))
  await b.waitFor('!!(window.kk && kk.game && window.__battlesheep)', 60000)
  await b.eval(`(() => {
    const S = kk.renderer.shader
    window.__progs = []
    const gen = S.generateShader.bind(S)
    S.generateShader = function (shader) { const r = gen(shader); __progs.push(kk.replay.getCurrentFrame()); return r }
  })()`)
  const len = await b.eval('kk.getReplayLength()')
  await b.waitFor(`kk.replay.getCurrentFrame() >= ${Math.round(len * 0.25)}`, 600000)
  await b.eval(`(() => { window.__n = 0; window.__secs = []; window.__long = []; let t0 = performance.now(), last = t0
    PIXI.Ticker.system.add(() => {
      __n++; const t = performance.now()
      if (t - last > 50) { const g = window.__battlesheep; __long.push([+(t - last).toFixed(0), g && g.frame, g && g.step, g && g.level, g && g.fx]) }
      last = t
      if (t - t0 >= 1000) { __secs.push(__n * 1000 / (t - t0)); __n = 0; t0 = t } }) })()`)
  await b.waitFor('!!window.__over || !kk.replay.isPlayingReplay()', 900000)
  const r = JSON.parse(await b.eval('JSON.stringify({ secs: __secs, progs: __progs, res: kk.renderer.resolution, w: kk.renderer.view.width, long: __long })'))
  const s = r.secs.slice(1).sort((a, c) => a - c)
  const q = (p) => s[Math.min(s.length - 1, Math.floor(s.length * p))].toFixed(0)
  console.log('resolution', r.res, 'canvas', r.w, 'shaders after start', r.progs.length, 'seconds', s.length,
    'frames/s median', q(0.5), 'p5', q(0.05), 'min', s[0].toFixed(0))
  console.log('frames over 50 ms [ms, frame, step, level, effects]', JSON.stringify(r.long).slice(0, 600))
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH/.test(l)).slice(0, 3).join('\n'))
} finally { await b.close() }
