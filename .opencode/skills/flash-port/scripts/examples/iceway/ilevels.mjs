// Iceway: the levels of a replay (a run of the site: its seed and its replay data), each with what Game.testLevel says of
// it: the fewest slides to the brother and then home (null: no way), its board in text. To check a level a player found
// impossible.   usage: node --experimental-websocket ilevels.mjs <json file {seed, replay}> [speed]   env: HPORT, PORT
import { launch } from '../../harness/cdp.mjs'
import { HOST } from '../../harness/paths.mjs'
import { readFileSync } from 'node:fs'
const run = JSON.parse(readFileSync(process.argv[2], 'utf8'))
const speed = +(process.argv[3] || 4)
const b = await launch(+(process.env.PORT || 9939))
try {
  await b.goto(HOST + '/game.html?game=iceway&cls=GameIceWay&h=500&seed=' + run.seed + '&replay=' + encodeURIComponent(run.replay))
  await b.waitFor('!!(window.kk && kk.game)', 60000)
  await b.eval(`kk.setReplaySpeed(${speed})`)
  const seen = new Set()
  for (;;) {
    const s = JSON.parse(await b.eval('JSON.stringify([kk.game.testLevel(), kk.game.botState(), !!window.__over])'))
    const [lv, st, over] = s
    if (lv) {
      const key = lv.level + ':' + lv.girl + ':' + lv.boy + ':' + lv.home
      if (!seen.has(key)) {
        seen.add(key)
        console.log(`level ${lv.level} (difficulty ${lv.difficulty}, path length ${lv.length}): slides to the brother ${lv.toBoy}, then home ${lv.toHome}` +
          ` girl ${lv.girl} boy ${lv.boy} home ${lv.home} (frame ${st.frame})`)
        if (lv.toBoy === null || lv.toHome === null || process.env.BOARDS) console.log(lv.rows.join('\n'))
      }
    }
    if (over) break
    await b.sleep(150)
  }
  console.log('end', await b.eval('JSON.stringify(window.__over)'))
} finally {
  console.log(b.consoleLines.filter((l) => /EXCEPTION|CRASH|rror/.test(l)).slice(0, 5).join('\n'))
  await b.close()
}
