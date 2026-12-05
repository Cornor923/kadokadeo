#!/bin/sh
# Iceway (Arkadeo): game.swf -> images + timeline tables -> Data.hx -> sprite sheet, written into this repository.
# Once: sh ../../tools/prepare_game.sh <WebGamesArchives>/Arkadeo/games/iceway iceway game
#   (swf/game.swf is the released game: the symbols of gfx.swf, the sheets of the characters, the fonts; FFDec:
#   FFDEC="java -jar <ffdec-cli.jar>")
# The start screen is made after a build of the game: node artwork.mjs, then artwork.py (see artwork.py).
# usage: sh rebuild_assets.sh <WebGamesArchives>/Arkadeo/games/iceway          env: KKP_WORK (default ~/kadokadeo-port)
set -e
if [ -z "$1" ]; then sed -n 2,7p "$0"; exit 1; fi
HERE=$(cd "$(dirname "$0")" && pwd)
T="$HERE/../../tools"
REPO=$(cd "$HERE/../../../../../.." && pwd)
W="${KKP_WORK:-$HOME/kadokadeo-port}/iceway"
ARCH=$(cd "$1" && pwd)
PY=${PYTHON:-python3}
cd "$W"
$PY "$HERE/iceway_assets.py" "$ARCH" "$W/out" > assets.log 2>&1 || { tail -20 assets.log; exit 1; }
grep -E "WARN|clips [0-9]|font |reflections" assets.log || true
$PY "$HERE/iceway_data.py" "$W/out" "$REPO/resources/hx/games/iceway/Data.hx"
rm -rf sheet && mkdir sheet
# 2040, not 2048: a power-of-two sheet gets mipmaps that bleed into the neighbouring sprites
PACK_MAX=2040 $PY "$T/pack_multi.py" out/src sheet/iceway out/pivots.json | tail -1
D="$REPO/public/assets/img/content/iceway"
rm -rf "$D" && mkdir -p "$D"
cp sheet/iceway-*.json sheet/iceway-*.png "$D/"
cp -r out/src "$D/src"
$PY "$T/make_tps.py" "$T/tpl.tps" out/src out/pivots.json "$D/iceway.tps" iceway
