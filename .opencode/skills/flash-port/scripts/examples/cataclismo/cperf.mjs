// Cataclismo with the real GPU (GPU=1), without the limit of the screen: the time of a step of the game and of its picture
// (update + render + the end of the work of the GPU, waited by reading one pixel), at the moments of a game, and the
// shader programs compiled after the start of the game (warmShaders: none expected).
// usage: GPU=1 node cperf.mjs [steps per moment]      env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const N = +(process.argv[2] || 60)
const b = await launch(+(process.env.PORT || 9890))
const at = (r, deg) => [300 + r * Math.cos(deg * Math.PI / 180), 230 + r * Math.sin(deg * Math.PI / 180)]
try {
  await b.goto(`${HOST}/game.html?game=cataclismo&cls=GameCataclismo&h=500&seed=123&test=cata&hold=1&solved=1&level=20`)
  await b.waitFor('!!(window.kk && kk.game && kk.game.level)', 60000)
  await b.eval(`(() => {
    const S = kk.renderer.shader, gen = S.generateShader.bind(S)
    window.__progs = 0
    S.generateShader = (s) => { __progs++; return gen(s) }
    const gl = kk.renderer.gl, px = new Uint8Array(4)
    window.__run = (n, turn) => {
      const l = kk.game.level, t = [], u = []
      for (let i = 0; i < n; i++) {
        const t0 = performance.now()
        if (turn) l.input(300 + 200 * Math.cos(i / 9), 230 + 200 * Math.sin(i / 9), i === 0, i === n - 1)
        kk.game.__update(1)
        const t1 = performance.now()
        kk.render()
        gl.readPixels(0, 0, 1, 1, gl.RGBA, gl.UNSIGNED_BYTE, px)
        t.push(performance.now() - t0); u.push(t1 - t0)
      }
      const q = (v, k) => v.slice().sort((a, b) => a - b)[Math.min(v.length - 1, Math.floor(v.length * k))].toFixed(2)
      return 'median ' + q(t, 0.5) + ' ms, 95 % ' + q(t, 0.95) + ' ms, longest ' + q(t, 1) + ' ms (code ' + q(u, 0.5) + ' ms)'
    }
  })()`)
  const run = async (name, n, turn) => console.log(name.padEnd(22), await b.eval(`__run(${n}, ${!!turn})`))
  await run('(first pictures)', 20)
  await run('board', N)
  await b.eval('kk.game.level.roundTimer = Math.floor(kk.game.level.roundDuration * 0.7)')
  await run('a ring turned, lava', N, true)
  // the round made: the rings as they were drawn (solved=1: the outer one a cell away)
  await b.eval(`(() => { const l = kk.game.level; l.roundTimer = 10; for (let k = 0; k < 12 && l.checkLines().length < l.roundObjective; k++) { l.input(${at(200, 0)}, true, false); l.input(${at(200, 30)}, false, true) } })()`)
  await run('lines, points, board', 90)
  await b.eval('kk.game.level.roundTimer = kk.game.level.roundDuration')
  await run('end of the game', 60)
  console.log('shader programs compiled during the game:', await b.eval('__progs'), '| renderer', await b.eval(`(() => { const gl = kk.renderer.gl, e = gl.getExtension('WEBGL_debug_renderer_info'); return e ? gl.getParameter(e.UNMASKED_RENDERER_WEBGL) : '?' })()`))
} catch (e) { console.log('ERROR', e.message.slice(0, 400)) }
await b.close()
