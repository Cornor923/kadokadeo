#!/bin/sh
# BadaBloom (Arkadeo): gfx.swf -> images + timeline tables -> Data.hx -> sprite sheet, written into this repository.
# Once: sh ../../tools/prepare_game.sh <WebGamesArchives>/Arkadeo/games/badabloom badabloom gfx
#   (FFDec: FFDEC="java -jar <ffdec.jar>"; gfx.swf is in its folder `assets`: copy it to <game>/swf first)
# The start screen is made after a build of the game: node artwork.mjs, then artwork.py (see artwork.py).
# usage: sh rebuild_assets.sh          env: KKP_WORK (default ~/kadokadeo-port), PYTHON (default python3)
set -e
HERE=$(cd "$(dirname "$0")" && pwd)
T="$HERE/../../tools"
REPO=$(cd "$HERE/../../../../../.." && pwd)
W="${KKP_WORK:-$HOME/kadokadeo-port}/badabloom"
PY=${PYTHON:-python3}
cd "$W"
$PY "$HERE/badabloom_assets.py" "$W/out" > assets.log 2>&1 || { tail -20 assets.log; exit 1; }
grep -E "WARN|clips [0-9]|alarm" assets.log || true
$PY "$HERE/badabloom_data.py" "$W/out" "$REPO/resources/hx/games/badabloom/Data.hx"
rm -rf sheet && mkdir sheet
# 2040, not 2048: a power-of-two sheet gets mipmaps that bleed into the neighbouring sprites
PACK_MAX=2040 $PY "$T/pack_multi.py" out/src sheet/badabloom out/pivots.json | tail -1
D="$REPO/public/assets/img/content/badabloom"
rm -rf "$D" && mkdir -p "$D"
cp sheet/badabloom-*.json sheet/badabloom-*.png "$D/"
cp -r out/src "$D/src"
$PY "$T/make_tps.py" "$T/tpl.tps" out/src out/pivots.json "$D/badabloom.tps" badabloom
