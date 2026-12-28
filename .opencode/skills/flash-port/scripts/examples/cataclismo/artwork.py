"""Cataclismo: start screen public/assets/img/gfx/artwork/cataclismo.jpg (600 x 460, the game area of an Arkadeo game): the
game drawn by the port (artwork.mjs), darkened, the logo of the game (gfx.TitleLogo, rendered by cataclismo_assets.py) in
its middle.
usage: artwork.py <game png (artwork.mjs)> <logo png (out/title/logo.png)> <out jpg>
"""
import sys
from PIL import Image, ImageEnhance

game, logo, out = sys.argv[1:4]
# (the last lines are under the bar of KadoKadeo)
bg = Image.open(game).convert('RGB').crop((2, 0, 598, 457)).resize((600, 460), Image.LANCZOS)
bg = ImageEnhance.Brightness(bg).enhance(0.75)
lg = Image.open(logo).convert('RGBA')
k = min(1, 390 / lg.width, 260 / lg.height)
lg = lg.resize((round(lg.width * k), round(lg.height * k)), Image.LANCZOS)
bg.paste(lg, ((600 - lg.width) // 2, (460 - lg.height) // 2), lg)
bg.save(out, quality=90)
print(out, bg.size)
