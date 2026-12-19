// Animoz with the real GPU (GPU=1): a bot plays until the board is full (the cards and the paths under the mouse, the moves,
// the escapes of the lines, the blood, the bursts of the animals at the end: the heaviest frames), then prints the shader
// programs compiled after the start of the game (warmShaders: none expected) and the length of the browser frames.
// usage: GPU=1 node aperf.mjs [moves]      env: EXTRA, PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const moves = +(process.argv[2] || 60)
const b = await launch(+(process.env.PORT || 9946))
const N = 8
const CELL = (id) => [140 + 40 * Math.floor(id / N) + 20, 70 + 40 * (id % N) + 20]
const mouse = (type, x, y, buttons = 0) => b.send('Input.dispatchMouseEvent', { type, x: 8 + x, y: 8 + y, button: type === 'mouseMoved' ? 'none' : 'left', buttons, clickCount: 1, pointerType: 'mouse' })
const click = async (id) => {
  const [x, y] = CELL(id)
  await mouse('mouseMoved', x, y); await b.sleep(120)
  await mouse('mousePressed', x, y, 1); await b.sleep(40); await mouse('mouseReleased', x, y); await b.sleep(120)
}
const state = () => b.eval('window.__over ? null : window.__animoz')
let rs = 7
const rnd = (n) => { rs = (rs * 1103515245 + 12345) & 0x7fffffff; return (rs >> 16) % n }
try {
  await b.goto(HOST + '/game.html?game=animoz&cls=GameAnimoz&h=500&seed=123' + (process.env.EXTRA || ''))
  await b.waitFor('!!(window.kk && kk.game && window.__animoz)', 60000)
  await b.eval(`(() => {
    const S = kk.renderer.shader
    window.__progs = []
    const gen = S.generateShader.bind(S)
    S.generateShader = function (shader) { const t = performance.now(); const r = gen(shader); __progs.push({ ms: +(performance.now() - t).toFixed(1), frame: kk.replay.getCurrentFrame(), name: shader.program.name || '' }); return r }
    window.__ft = []
    let last = performance.now()
    window.__long = []
    PIXI.Ticker.system.add(() => { const t = performance.now(); __ft.push(t - last); const a = window.__animoz; if (t - last > 34 && a) __long.push([+(t - last).toFixed(0), a.frame, a.balls, kk.game ? kk.game.ents.length : -1]); last = t })
  })()`)
  for (let m = 0; m < moves; m++) {
    let s = await state()
    while (s && !(s.buts.length > 0 && s.buts.length < N * N)) { await b.sleep(80); s = await state() }
    if (!s) break
    // the cards of two animals, then an animal that can move
    for (let i = 0; i < 2; i++) { const [x, y] = CELL(s.buts[rnd(s.buts.length)]); await mouse('mouseMoved', x, y); await b.sleep(400) }
    await click(s.buts[rnd(s.buts.length)])
    let t = await state()
    for (let i = 0; i < 40 && t && t.buts.length !== N * N; i++) { await b.sleep(50); t = await state() }
    if (!t) break
    if (!t.sel.length) { await click(t.buts[0]); continue }
    // the paths under the mouse, then the move
    for (let i = 0; i < 2; i++) { const [x, y] = CELL(t.sel[rnd(t.sel.length)]); await mouse('mouseMoved', x, y); await b.sleep(150) }
    await click(t.sel[rnd(t.sel.length)])
  }
  // the end: the animals burst one after the other
  await b.waitFor('!!window.__over', 120000).catch(() => {})
  await b.sleep(2000)
  const r = JSON.parse(await b.eval(`JSON.stringify({ progs: __progs, ft: __ft.slice(5).sort((a, c) => a - c), over: window.__over })`))
  const ft = r.ft
  const q = (p) => ft[Math.min(ft.length - 1, Math.floor(ft.length * p))].toFixed(1)
  console.log('score', r.over ? r.over.score : '-', 'frame', r.over ? r.over.frame : '-', 'shaders after start', r.progs.length, JSON.stringify(r.progs).slice(0, 400))
  console.log('frames', ft.length, 'fps', (1000 * ft.length / ft.reduce((a, c) => a + c, 0)).toFixed(1), 'median', q(0.5), 'p95', q(0.95), 'p99', q(0.99), 'max', ft[ft.length - 1].toFixed(1), 'over 34 ms', ft.filter((v) => v > 34).length)
  console.log('long frames [ms, frame, animals, entities]', (await b.eval('JSON.stringify(window.__long)')).slice(0, 600))
  console.log(b.consoleLines.filter((l) => /EXCEPTION|rror/.test(l)).slice(0, 5).join('\n'))
} finally { await b.close() }
