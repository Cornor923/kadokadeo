// Iceway: how long the generator takes to find a level of each difficulty (Game.testGenerate: attempts until a path long
// enough), for a board size, and whether each level found can be done (the fewest slides to the brother then home, with the
// moves of the game).   usage: node --experimental-websocket igen.mjs <w> <h> [seeds] [max tries]
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
const [w, h] = [+(process.argv[2] || 10), +(process.argv[3] || 10)]
const seeds = +(process.argv[4] || 5), maxTries = +(process.argv[5] || 300)
const b = await launch(+(process.env.PORT || 9938))
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&seed=123&h=500')
  await b.waitFor('!!(window.kk && kk.game && kk.game.botState().step === 1)', 60000)
  await b.eval('kk.ff.onTick = () => {}')
  for (const level of [5, 10, 15, 20, 25, 30, 35]) {
    const rows = []
    for (let s = 1; s <= seeds; s++) rows.push(JSON.parse(await b.eval(`JSON.stringify(kk.game.testGenerate(${w}, ${h}, ${s * 7919}, [${level}], ${maxTries})[0])`)))
    const ok = rows.filter((r) => r.length >= 0)
    const bad = ok.filter((r) => !r.solvable)
    const sl = ok.filter((r) => r.solvable).map((r) => r.slides)
    console.log(`${w}x${h} level ${level}: found ${ok.length}/${seeds}, impossible ${bad.length}, fewest slides ${Math.min(...sl)}-${Math.max(...sl)}, ` +
      `tries max ${Math.max(...rows.map((r) => r.tries))}, ms max ${Math.max(...rows.map((r) => r.ms))}, worst attempt ${Math.max(...rows.map((r) => r.worstMs))} ms`)
  }
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 5).join('\n'))
  await b.close()
}
