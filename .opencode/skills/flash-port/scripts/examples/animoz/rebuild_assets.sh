#!/bin/sh
# Animoz (Arkadeo): game.swf -> images + timeline tables -> Data.hx -> sprite sheet, written into this repository.
# Once: sh ../../tools/prepare_game.sh <WebGamesArchives>/Arkadeo/games/animoz animoz game
#   (FFDec: FFDEC="java -jar <ffdec.jar>"; game.swf holds gfx.swf and the effects of bumdum.swf)
# The glyphs of the card come from the catalogs resources/lang/<fr, en, es>/games/animoz.json: run it again when they change.
# The start screen is made after a build of the game: node artwork.mjs, then artwork.py (see artwork.py).
# usage: sh rebuild_assets.sh          env: KKP_WORK (default ~/kadokadeo-port)
set -e
HERE=$(cd "$(dirname "$0")" && pwd)
T="$HERE/../../tools"
REPO=$(cd "$HERE/../../../../../.." && pwd)
W="${KKP_WORK:-$HOME/kadokadeo-port}/animoz"
PY=${PYTHON:-python3}
cd "$W"
$PY "$HERE/animoz_assets.py" "$W/out" "$REPO" > assets.log 2>&1 || { tail -20 assets.log; exit 1; }
grep -E "WARN|clips [0-9]|frame scripts|area" assets.log || true
$PY "$HERE/animoz_data.py" "$W/out" "$REPO/resources/hx/games/animoz/Data.hx"
rm -rf sheet && mkdir sheet
# 2040, not 2048: a power-of-two sheet gets mipmaps that bleed into the neighbouring sprites
PACK_MAX=2040 $PY "$T/pack_multi.py" out/src sheet/animoz out/pivots.json | tail -1
D="$REPO/public/assets/img/content/animoz"
rm -rf "$D" && mkdir -p "$D"
cp sheet/animoz-*.json sheet/animoz-*.png "$D/"
cp -r out/src "$D/src"
$PY "$T/make_tps.py" "$T/tpl.tps" out/src out/pivots.json "$D/animoz.tps" animoz
