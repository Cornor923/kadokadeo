"""Overdrive: start screen public/assets/img/gfx/artwork/overdrive.jpg (600 x 460, the game area of an Arkadeo game): a chase
drawn by the port (artwork.mjs), a little darker, under the title of the game (the bitmap of gfx.Logo in gfx.swf).
usage: artwork.py <scene png (artwork.mjs)> <work dir>/img_gfx/8.png <out jpg>
"""
import sys
from PIL import Image, ImageEnhance

scene, logo, out = sys.argv[1:4]
bg = ImageEnhance.Brightness(Image.open(scene).convert('RGB').resize((600, 460))).enhance(0.8)
lg = Image.open(logo).convert('RGBA')
lg = lg.resize((round(lg.width * 1.25), round(lg.height * 1.25)), Image.LANCZOS)
bg.paste(lg, ((600 - lg.width) // 2, 24), lg)
bg.save(out, quality=90)
print(out, bg.size)
