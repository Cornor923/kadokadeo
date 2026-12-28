#!/bin/sh
# Overdrive (Arkadeo): the atlases of the original game folder, the dashboard of gfx.swf and the font of game.swf -> Art.hx +
# sprite sheets, written into this repository: overdrive-N (pixel art, sampled without smoothing) and overdrives-N (the
# dashboard's gauges, the texts, the particles: smoothed), listed together in overdrive-0.json. Needs FFDec (prepare_game.sh),
# Pillow and numpy. The start screen is made after a build of the game: node artwork.mjs, then artwork.py (see artwork.py).
# usage: FFDEC=... sh rebuild_assets.sh <archive folder overdrive>          env: KKP_WORK (default ~/kadokadeo-port)
set -e
if [ -z "$1" ]; then sed -n 2,7p "$0"; exit 1; fi
HERE=$(cd "$(dirname "$0")" && pwd)
T="$HERE/../../tools"
REPO=$(cd "$HERE/../../../../../.." && pwd)
W="${KKP_WORK:-$HOME/kadokadeo-port}/overdrive"
ARCH=$(cd "$1" && pwd)
PY=${PYTHON:-python3}
mkdir -p "$W" && cd "$W"
[ -d shp4_gfx ] || sh "$T/prepare_game.sh" "$ARCH" overdrive gfx game
$PY "$HERE/overdrive_assets.py" "$ARCH" . out > assets.log 2>&1 || { tail -20 assets.log; exit 1; }
grep -E "frames|borders|font" assets.log || true
$PY "$HERE/overdrive_data.py" out "$REPO/resources/hx/games/overdrive/Art.hx"
rm -rf split && mkdir -p split/pixel split/smooth
$PY - <<'PY'
import json, os, shutil
smooth = json.load(open('out/meta.json'))['smooth']
for n in os.listdir('out/src'):
    dst = os.path.join('split', 'smooth' if n.replace('.png', '') in smooth else 'pixel', n)
    (shutil.copytree if os.path.isdir(os.path.join('out/src', n)) else shutil.copy)(os.path.join('out/src', n), dst)
PY
rm -rf sheet && mkdir sheet
# 2040, not 2048: a power-of-two sheet gets mipmaps that bleed into the neighbouring sprites
PACK_MAX=2040 $PY "$T/pack_multi.py" split/pixel sheet/overdrive out/pivots.json | tail -1
PACK_MAX=2040 $PY "$T/pack_multi.py" split/smooth sheet/overdrives out/pivots.json | tail -1
$PY - <<'PY'
import json, glob, os
extra = sorted(os.path.basename(p) for p in glob.glob('sheet/overdrives-*.json'))
j = json.load(open('sheet/overdrive-0.json'))
rel = j['meta'].get('related_multi_packs', [])
j['meta']['related_multi_packs'] = rel + extra
open('sheet/overdrive-0.json', 'w', newline='\n').write(json.dumps(j, separators=(',', ':')) + '\n')
PY
D="$REPO/public/assets/img/content/overdrive"
rm -rf "$D" && mkdir -p "$D"
cp sheet/overdrive*-*.json sheet/overdrive*-*.png "$D/"
cp -r out/src "$D/src"
$PY "$T/make_tps.py" "$T/tpl.tps" split/pixel out/pivots.json "$D/overdrive.tps" overdrive
$PY "$T/make_tps.py" "$T/tpl.tps" split/smooth out/pivots.json "$D/overdrives.tps" overdrives
