// Bad a Bloom: the generator alone (Game.testGenerate), many boards of each size of the League: the boards made with fewer
// trees than asked (their pairs too hard to place), the time of the slowest one (it is made in one frame of the game).
// usage: node --experimental-websocket bgen.mjs [boards per size]       env: PORT, HPORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const count = +(process.argv[2] || 500)
const b = await launch(+(process.env.PORT || 9958))
try {
  await b.goto(HOST + '/game.html?game=badabloom&cls=GameBadaBloom&seed=123&h=500')
  await b.waitFor('!!(window.kk && kk.game && kk.game.botState().state === "PLAY")', 60000)
  await b.eval('kk.ff.onTick = () => {}')
  // (by small lots: one call of the browser is short)
  const all = new Map()
  for (let done = 0; done < count; done += 25)
    for (const r of JSON.parse(await b.eval(`JSON.stringify(kk.game.testGenerate(25, ${done}))`))) {
      const o = all.get(r.level) || { fewer: 0, worstMs: 0 }
      o.fewer += r.fewer; o.worstMs = Math.max(o.worstMs, r.worstMs); all.set(r.level, o)
    }
  for (const [level, o] of all) console.log(`board ${level}: fewer trees ${o.fewer}/${count}, slowest ${o.worstMs} ms`)
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 5).join('\n'))
  await b.close()
}
