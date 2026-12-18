"""Iceway: start screen public/assets/img/gfx/artwork/iceway.jpg (600 x 460, the game area of an Arkadeo game): a level
drawn by the port (artwork.mjs), darkened, the title of the game (gfx.Logo of game.swf, rendered by iceway_assets.py into
<out>/title/1.png) in its middle.
usage: artwork.py <level png (artwork.mjs)> <out of iceway_assets.py>/title/1.png <out jpg>
"""
import sys
from PIL import Image, ImageEnhance

scene, logo, out = sys.argv[1:4]
bg = Image.open(scene).convert('RGB').resize((600, 460))
bg = ImageEnhance.Brightness(bg).enhance(0.6)
lg = Image.open(logo).convert('RGBA')
bg.paste(lg, ((600 - lg.width) // 2, (460 - lg.height) // 2), lg)
bg.save(out, quality=90)
print(out, bg.size)
