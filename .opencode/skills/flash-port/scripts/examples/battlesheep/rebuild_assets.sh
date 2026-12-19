#!/bin/sh
# Battle Sheep (Arkadeo): game.swf + gfx.swf -> pictures and glyphs -> Data.hx -> two sprite sheets, written into this
# repository: battlesheep-0 (the pixel art, drawn without smoothing by the game) and battlesheep-1 (the glyphs of the
# fonts, smoothed), each listing the other (meta.related_multi_packs: KadoKadeo loads battlesheep-0.json, PIXI the other).
# Once: sh ../../tools/prepare_game.sh <WebGamesArchives>/Arkadeo/games/battleSheep battlesheep game gfx
#   (FFDec: FFDEC="java -jar <ffdec.jar>")
# The start screen is made after a build of the game: node artwork.mjs, then artwork.py (see artwork.py).
# usage: sh rebuild_assets.sh          env: KKP_WORK (default ~/kadokadeo-port)
set -e
HERE=$(cd "$(dirname "$0")" && pwd)
T="$HERE/../../tools"
REPO=$(cd "$HERE/../../../../../.." && pwd)
W="${KKP_WORK:-$HOME/kadokadeo-port}/battlesheep"
PY=${PYTHON:-python3}
cd "$W"
$PY "$HERE/battlesheep_assets.py" "$W/out" > assets.log 2>&1 || { tail -20 assets.log; exit 1; }
$PY "$HERE/battlesheep_data.py" "$W/out" "$REPO/resources/hx/games/battlesheep/Data.hx"
rm -rf sheet sheet1 && mkdir sheet sheet1
# 2040, not 2048: a power-of-two sheet gets mipmaps that bleed into the neighbouring sprites
PACK_MAX=2040 $PY "$T/pack_multi.py" out/src sheet/battlesheep out/pivots.json | tail -1
PACK_MAX=2040 $PY "$T/pack_multi.py" out/src1 sheet1/fonts out/pivots1.json | tail -1
# one sheet each (the pixel art, the glyphs): battlesheep-0 and battlesheep-1, related to each other
$PY - sheet sheet1 <<'EOF'
import json, os, shutil, sys
a, b = sys.argv[1], sys.argv[2]
assert sorted(os.listdir(a)) == ['battlesheep-0.json', 'battlesheep-0.png'], os.listdir(a)
assert sorted(os.listdir(b)) == ['fonts-0.json', 'fonts-0.png'], os.listdir(b)
shutil.move(os.path.join(b, 'fonts-0.png'), os.path.join(a, 'battlesheep-1.png'))
for src, dst, img, other in ((os.path.join(a, 'battlesheep-0.json'), os.path.join(a, 'battlesheep-0.json'),
                              'battlesheep-0.png', 'battlesheep-1.json'),
                             (os.path.join(b, 'fonts-0.json'), os.path.join(a, 'battlesheep-1.json'),
                              'battlesheep-1.png', 'battlesheep-0.json')):
    s = open(src, encoding='utf-8').read()
    s = s.replace('"image": "fonts-0.png",', '"image": "%s",' % img)
    assert '"image": "%s",' % img in s and 'related_multi_packs' not in s
    s = s.replace('\t"scale": "1"\n', '\t"scale": "1",\n\t"related_multi_packs": ["%s"]\n' % other)
    assert 'related_multi_packs' in s
    open(dst, 'w', encoding='utf-8', newline='\n').write(s)
EOF
D="$REPO/public/assets/img/content/battlesheep"
rm -rf "$D" && mkdir -p "$D"
cp sheet/battlesheep-*.json sheet/battlesheep-*.png "$D/"
cp -r out/src "$D/src"
cp -r out/src1 "$D/src1"
$PY "$T/make_tps.py" "$T/tpl.tps" out/src out/pivots.json "$D/battlesheep.tps" battlesheep
$PY "$T/make_tps.py" "$T/tpl.tps" out/src1 out/pivots1.json "$D/battlesheep-1.tps" battlesheep-1
