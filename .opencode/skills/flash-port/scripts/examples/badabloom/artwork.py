"""Bad a Bloom: start screen public/assets/img/gfx/artwork/badabloom.jpg (600 x 460, the game area of an Arkadeo game): a
board drawn by the port (artwork.mjs), darkened, the title of the game (logo.swf of the Arkadeo game) in its middle.
  the title: <game>/logo.swf (Arkadeo/games/badabloom/assets) and its shapes exported by FFDec at zoom 4:
    java -jar <ffdec.jar> -format shape:png -zoom 4 -export shape shp4_logo logo.swf     in $KKP_WORK/badabloom
usage: artwork.py <board png (artwork.mjs)> <out jpg>        env: KKP_WORK
"""
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
from PIL import Image, ImageEnhance
import swfrender as R

W = os.path.join(os.environ.get('KKP_WORK', os.path.expanduser('~/kadokadeo-port')), 'badabloom', '')
scene, out = sys.argv[1:3]
bg = Image.open(scene).convert('RGB').resize((600, 460))
bg = ImageEnhance.Brightness(bg).enhance(0.6)
G = R.SWF(W + 'logo.swf', W + 'shp4_logo', Z=4)
G.overlay = True
# (the sprite 23: the whole logo)
lg = R.Renderer(G, 1).render_frames([R.Instance(G, 23, ctrl={23: 1, '__noactions__': True})])[0][0]
bg.paste(lg, ((600 - lg.width) // 2, (460 - lg.height) // 2), lg)
bg.save(out, quality=90)
print(out, bg.size, lg.size)
