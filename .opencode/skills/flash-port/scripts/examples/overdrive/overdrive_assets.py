"""Builds the Overdrive graphics for KadoKadeo from the Arkadeo game folder (Arkadeo/games/overdrive).

Overdrive draws PNG / JPG atlases at 1 px per Flash pixel (gfx/img: the vehicles, the road decor, the borders of the
road, the textures of the ground), without smoothing; its dashboard is the vector clip gfx.Ui of gfx.swf, its texts are in
the font "_zeph" embedded in game.swf. Two families of pictures, one per scale mode:
  - "pixel" (sampled without smoothing, 1 px per Flash pixel): the frames of the 3 atlases the League can show, the ground
    textures, the light, the bitmaps of the dashboard; the filters that never change are drawn here once (the
    white outline of the bonuses, the oil puddles);
  - "smooth" (smoothed): the dashboard's gauges and needle and the texts at 2 px per Flash pixel (the game shows them at
    half size: sharp on a screen at 125 / 150 %), the blurred particles of ui.Fx (discs of smoke, shines, sparks...), drawn
    once with their filters instead of a filter pass per particle.
The dashboard comes from gfx.swf only (sprite 30): its two gauges are the pictures of the timelines _needle2 (overheat) and
_needle3 (overdrive) through the masks of the clip, frame by frame, its needle the timeline _needle.
light.png is drawn in HARDLIGHT over the game; its channels are all above 50 %: the same as a SCREEN of alpha x (2 x
colour - 1) (hard light = 1 - 2 (1 - s) (1 - d) there), a blend mode PIXI has. That picture is computed here.
Writes <out>/src (images), <out>/pivots.json, <out>/meta.json (fonts, list of the smooth pictures).
usage: overdrive_assets.py <archive folder overdrive> <work dir of prepare_game.sh> <out dir>
"""
import os, sys, json, math, shutil
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
import numpy as np
from PIL import Image
import swffont
import swfrender as R

ARCH, WORK, OUT = sys.argv[1:4]
IMG = os.path.join(ARCH, 'gfx', 'img')
SRC = os.path.join(OUT, 'src')
if os.path.isdir(SRC):
    shutil.rmtree(SRC)
os.makedirs(SRC)
pivots, meta, smooth = {}, {}, []


def write(name, im, pivot=(0, 0), soft=False):
    im.save(os.path.join(SRC, name + '.png'), optimize=True)
    pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]
    if soft:
        smooth.append(name)


def write_anim(name, imgs, pivot=(0, 0), soft=True):
    d = os.path.join(SRC, name)
    os.makedirs(d, exist_ok=True)
    for i, im in enumerate(imgs):
        im.save(os.path.join(d, '%d.png' % (i + 1)), optimize=True)
    pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]
    if soft:
        smooth.append(name)


# ---------------------------------------------------------------- the atlases
def atlas(png, js):
    frames = json.load(open(os.path.join(IMG, js)))['_frames']
    return Image.open(os.path.join(IMG, png)).convert('RGBA'), {f['_name']: f for f in frames}


SPRITES = atlas('sprites.png', 'sprites.json')
ROAD = atlas('sprites_bg.png', 'sprites_bg.json')
TRANS = atlas('transitions.png', 'sprites_transition.json')
def region(sheet, name):
    im, frames = sheet
    f = frames[name]
    return im.crop((f['_x'], f['_y'], f['_x'] + f['_width'], f['_y'] + f['_height']))


# the vehicles
def vehicle(prefix):
    names = [n for n in SPRITES[1] if n.startswith(prefix)]
    for n in names:
        write(n, region(SPRITES, n))
    return len(names)


n = 0
for name, versions in (('car', (0, 1)), ('ghost', (0,)), ('van', (0, 1, 2, 3, 4, 666)), ('pickup', (0, 1, 2, 3, 666)), ('bike', range(5)),
                       ('harley', range(5)), ('sport', (0, 1, 2, 3, 666)), ('truck', (0, 1, 2, 3, 4, 666)), ('bus', (0, 666)),
                       ('light', (0, 1, 2, 3, 666)), ('delorean', (0,)), ('limo', (0,)), ('struck', (0, 1)), ('hovercraft', (2,))):
    for v in versions:
        n += vehicle('%s%d_idle' % (name, v)) + vehicle('%s%d_side' % (name, v))
for v in (0, 1):
    n += vehicle('tank%dIdle' % v) + vehicle('tank%dOpen' % v)
for s in ('car0', 'tank0', 'van0', 'pickup0', 'bike0', 'harley0', 'sport0', 'truck0', 'bus0', 'light0', 'delorean0', 'limo0', 'struck0',
          'struck1', 'hovercraft0'):
    write(s + '_shadow', region(SPRITES, s + '_shadow'))
    n += 1
print('vehicles %d frames' % n)

# the decor and the objects of the road
for name in ['tire_1', 'sand_1', 'sand_2', 'sand_3', 'sand_4', 'crack_0', 'crack_1', 'crack_2', 'crack_3', 'skull', 'stone_1', 'stone_2', 'stone_3',
             'stone_4', 'stone_5', 'hole_1', 'hole_2', 'hole_3', 'middleRail_top', 'middleRail_bottom', 'middleRail_middle_0', 'middleRail_middle_1',
             'mine', 'zebra', 'zebra_top', 'zebra_bottom', 'hint', 'skullBoss', 'onde_1'] + ['bulletHole%d' % i for i in range(6)] \
        + ['bulletImpact%d' % i for i in range(6)] + ['fxBoom_%d' % i for i in range(9)] + ['fxBoomLight_%d' % i for i in range(8)]:
    write(name, region(ROAD, name))
# Fx.sandTex, gray: the same cloud in one colour (ColorTransform.color)
g = np.array(region(ROAD, 'sand_4'))
g[..., :3] = (0xA5, 0x9B, 0x83)
write('sand_4_gray', Image.fromarray(g, 'RGBA'))

# the borders of the two grounds of the League ("a", "b")
borders = [b for b in TRANS[1] if b.startswith('border') and b.split('_')[0][-1] in 'ab']
for b in borders:
    write(b, region(TRANS, b))
print('borders %d' % len(borders))

# the textures of the ground
for t in ('sand_a', 'sand_b', 'road_a', 'road_b'):
    write('tex_' + t, Image.open(os.path.join(IMG, t + '.jpg')).convert('RGBA'))


# ---------------------------------------------------------------- pictures with their filters
def layer_of(im):
    a = np.array(im).astype(np.float32) / 255
    a[..., :3] *= a[..., 3:4]
    return a


def image_of(layer, k=1):
    im = Image.fromarray(np.clip(layer * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa')
    if k != 1:
        im = im.resize((im.width // k, im.height // k), Image.BOX)
    return im.convert('RGBA')


def padded(im, p):
    o = Image.new('RGBA', (im.width + 2 * p, im.height + 2 * p), (0, 0, 0, 0))
    o.paste(im, (p, p))
    return o


def rgba(c, a=1.0):
    return ((c >> 16) & 255, (c >> 8) & 255, c & 255, int(round(a * 255)))


def glow(c, a, bx, by, s=2.0, **k):
    return dict(type='glow', color=rgba(c, a), blurX=bx, blurY=by, strength=s, passes=1, **k)


# Bonus: the picture at (8, 8) of a 48 x 48 bitmap, GlowFilter(0xFFFFFF, 1, 4, 4, 6)
for name in ('bonus_repair', 'bonus_od'):
    im = Image.new('RGBA', (48, 48), (0, 0, 0, 0))
    im.paste(region(ROAD, name), (8, 8))
    write(name, image_of(R.apply_filter(layer_of(im), glow(0xFFFFFF, 1, 4, 4, 6), 1)))
# Oil: Color.getColorizeMatrixFilter(0x1c0d22, 1, 0), an outer glow and an inner shadow (6 px of margin for the glow)
r, gg, b = 0x1C / 255, 0x0D / 255, 0x22 / 255
matrix = [r, r, r, 0, 0, gg, gg, gg, 0, 0, b, b, b, 0, 0, 0, 0, 0, 1, 0]
for i in range(3):
    im = padded(region(ROAD, 'oil_%d' % i), 6)
    la = R.apply_filter(layer_of(im), dict(type='colormatrix', matrix=matrix), 1)
    la = R.apply_filter(la, glow(0x2A2136, 0.7, 8, 8, 1), 1)
    la = R.apply_filter(la, dict(type='dropshadow', color=rgba(0x2A2136, 0.7), blurX=0, blurY=0, strength=1, passes=1, distance=1,
                                 angle=-math.pi / 2, inner=True), 1, inner=True)
    write('oil_%d' % i, image_of(la), (6 / im.width, 6 / im.height))

# light.png in HARDLIGHT -> the picture to draw in SCREEN (the same in every column: 8 px wide, stretched by the game)
li = np.array(Image.open(os.path.join(IMG, 'light.png')).convert('RGBA')).astype(np.float64) / 255
assert li[..., :3][li[..., 3] > 0].min() >= 0.5
sc = np.clip(li[..., 3:4] * (2 * li[..., :3] - 1), 0, 1).mean(axis=1, keepdims=True).repeat(8, axis=1)
write('light', Image.fromarray(np.round(np.dstack([sc * 255, np.full(sc.shape[:2], 255.0)])).astype(np.uint8), 'RGBA'))
meta['lightHeight'] = sc.shape[0]

# Level: the red border of the overheat: a rectangle of 100 x 77 with GlowFilter(0xFF0000, 1, 100/6, 100/6, 1, 1, inner,
# knockout), shown x6: only the inner glow is left
bw, bh = math.ceil(600 / 6), math.ceil(460 / 6)
al = 1 - R.box_blur(np.ones((bh, bw)), 100 / 6, 100 / 6, 1)
bl = np.zeros((bh, bw, 4), np.uint8)
bl[..., 0] = 255
bl[..., 3] = np.round(np.clip(al, 0, 1) * 255)
write('overheat', Image.fromarray(bl, 'RGBA'))

# ---------------------------------------------------------------- the particles of ui.Fx (drawn at 4 px per Flash pixel, reduced)
Q = 4


def canvas(w, h):
    return np.zeros((int(h * Q), int(w * Q), 4), np.float32), np.mgrid[0:int(h * Q), 0:int(w * Q)]


def blur(la, bx, by):
    return R.apply_filter(la, dict(type='blur', blurX=bx, blurY=by, passes=1), Q, blur=True)


def solid(la, mask, c, a):
    la[mask] = np.array([(c >> 16 & 255) / 255 * a, (c >> 8 & 255) / 255 * a, (c & 255) / 255 * a, a], np.float32)
    return la


# discs with BlurFilter(4, 4): white, of radius 3, 3.5 ... 15, tinted by the game
discs = []
S = 40
for i in range(25):
    rad = 3 + i * 0.5
    la, (yy, xx) = canvas(S, S)
    d = np.hypot((xx + 0.5) / Q - S / 2, (yy + 0.5) / Q - S / 2)
    discs.append(image_of(blur(solid(la, d <= rad, 0xFFFFFF, 1), 4, 4), Q))
write_anim('disc', discs, (0.5, 0.5))
meta['discs'] = [3, 0.5]

# ghostEyes: a box of 3 x 2 (Particle.drawBox: from (-1, -1)), 0xFF0000 at 0.8, BlurFilter(4, 4)
la, (yy, xx) = canvas(12, 12)
x, y = xx / Q - 6, yy / Q - 6
write('eye', image_of(blur(solid(la, (x >= -1) & (x < 2) & (y >= -1) & (y < 1), 0xFF0000, 0.8), 4, 4), Q), (0.5, 0.5), True)

# shine: a triangle of 20 x h, BlurFilter(2 to 10, 2 to 10): 12 pictures of h = 50, stretched to the height drawn
shines = []
for bx in (3, 5, 7, 9):
    for by in (3, 6, 9):
        la, (yy, xx) = canvas(32, 64)
        x, y = (xx + 0.5) / Q - 16, (yy + 0.5) / Q - 57
        shines.append(image_of(blur(solid(la, (y <= 0) & (y >= -50) & (np.abs(x) <= 10 * (1 + y / 50)), 0xFFFFFF, 1), bx, by), Q))
write_anim('shine', shines, (0.5, 57 / 64))
meta['shineHeight'] = 50

# grind: a box of 1 x 40 (30 to 50) at 0.7 at most, GlowFilter(0xFFCC00, 0.9, 1, 10, 4)
la, (yy, xx) = canvas(8, 56)
x, y = xx / Q - 4, yy / Q - 28
write('spark', image_of(R.apply_filter(solid(la, (x >= 0) & (x < 1) & (y >= -20) & (y < 20), 0xFFFFFF, 0.7), glow(0xFFCC00, 0.9, 1, 10, 4), Q), Q),
      (0.5, 0.5), True)
meta['spark'] = [40, 0.7]

# bulletTrail: a bar of 2 px, GlowFilter(0xFFCC00, 0.5, 10, 2), in 3 pictures: its left end, 1 px of its middle, its right end
la, (yy, xx) = canvas(64, 8)
x, y = xx / Q, yy / Q
bar = image_of(R.apply_filter(solid(la, (x >= 8) & (x < 56) & (y >= 3) & (y < 5), 0xFFFFFF, 1), glow(0xFFCC00, 0.5, 10, 2), Q), Q)
write_anim('trail', [bar.crop((0, 0, 20, 8)), bar.crop((30, 0, 34, 8)).resize((20, 8), Image.BOX), bar.crop((44, 0, 64, 8))], (0, 3 / 8))
meta['trailEnd'] = [8, 12]

# emitDark: a disc of radius 2, 0x00E4FF, GlowFilter(0x8080FF, 1, 6, 6)
la, (yy, xx) = canvas(16, 16)
d = np.hypot((xx + 0.5) / Q - 8, (yy + 0.5) / Q - 8)
write('dark', image_of(R.apply_filter(solid(la, d <= 2, 0x00E4FF, 1), glow(0x8080FF, 1, 6, 6), Q), Q), (0.5, 0.5), True)

# speedLines: a bar of 2 x 460 in a bitmap of 10 x 476, BlurFilter(4, 8) (its alpha set by the game)
la, (yy, xx) = canvas(10, 476)
x, y = xx / Q, yy / Q
write('speed', image_of(blur(solid(la, (x >= 4) & (x < 6) & (y >= 8) & (y < 468), 0xFFFFFF, 1), 4, 8), Q), (0, 0), True)

# ---------------------------------------------------------------- the dashboard: gfx.Ui (sprite 30 of gfx.swf)
G = R.SWF(os.path.join(WORK, 'gfx.swf'), os.path.join(WORK, 'shp4_gfx'), Z=4)
G.flash_replace = True
UI = 30
K = 2       # pixels per Flash pixel of the gauges and the needle


def ui_layer(name, scale):
    """the 100 frames of the clip `name` of the dashboard alone, through its mask"""
    others = {'_needle', '_needle2', '_needle3', '_bgTemp', 13, 15, 26} - {name}
    lists = []
    for f in range(1, 101):
        inst = R.Instance(G, UI, ctrl={name: f})
        for e in inst.display.values():
            e['filters'] = []       # (the black glow of the needle: nothing in "add")
        lists.append(inst)
    imgs, reg = R.Renderer(G, scale).render_frames(lists, hide=others)
    return imgs, (reg[0] / imgs[0].width, reg[1] / imgs[0].height)


for name, out in (('_needle2', 'hudOverheat'), ('_needle3', 'hudOverdrive'), ('_needle', 'hudNeedle')):
    imgs, pv = ui_layer(name, K)
    write_anim(out, imgs, pv)
    print('%s %d frames of %dx%d' % (out, len(imgs), imgs[0].width, imgs[0].height))
meta['hudScale'] = K

# the pictures behind the gauges (the two halves of the dashboard, the black shape _bgTemp) and the dial over them: the
# bitmaps of the SWF at their place, what is under the game area (y > 2) left out
X0, Y0, X1, Y1 = 0, -86, 330, 3
place = {e[1]['depth']: e[1] for e in G.sprites[UI].frames[0]}
wing = Image.open(os.path.join(WORK, 'img_gfx', '11.png')).convert('RGBA')
dial = Image.open(os.path.join(WORK, 'img_gfx', '24.png')).convert('RGBA')
back = Image.new('RGBA', (X1 - X0, Y1 - Y0), (0, 0, 0, 0))


def paste(dst, im, x, y):
    o = Image.new('RGBA', dst.size, (0, 0, 0, 0))
    o.paste(im, (int(round(x)) - X0, int(round(y)) - Y0))
    dst.alpha_composite(o)


paste(back, wing, place[1]['matrix']['tx'], place[1]['matrix']['ty'])
paste(back, wing.transpose(Image.FLIP_LEFT_RIGHT), place[3]['matrix']['tx'] - wing.width, place[3]['matrix']['ty'])
imgs, reg = R.Renderer(G, 1).render_frames([R.Instance(G, UI)], hide={'_needle', '_needle2', '_needle3', 13, 26})
# (its edge is a hair under the top of the window of the dial: whole pixels, no light line between them)
black = np.array(imgs[0])
black[..., 3] = np.where(black[..., 3] >= 100, 255, 0)
paste(back, Image.fromarray(black, 'RGBA'), -reg[0], -reg[1])
write('hudBack', back, ((0 - X0) / back.width, (0 - Y0) / back.height))
front = Image.new('RGBA', (180, Y1 - Y0), (0, 0, 0, 0))
paste(front, dial, place[15]['matrix']['tx'], place[15]['matrix']['ty'])
write('hudDial', front, ((0 - X0) / front.width, (0 - Y0) / front.height))

# ---------------------------------------------------------------- the texts: "_zeph" at 2 px per Flash pixel (shown at half size)
FONT = next(f for f in swffont.read_fonts(os.path.join(WORK, 'game.swf')).values() if f['name'] == '_zeph')
# (size: the texts Fx.text writes in it) the multipliers, the points, the bonus, the countdown, the overdrive
NEED = {23: 'x0.5', 28: 'x1', 33: 'x1.5', 38: 'x2', 36: '+0123456789', 42: '+0123456789', 48: 'OVERDRIVE READY+0123456789', 60: '0123456789% OVERDRIVE',
        80: '0123', 120: 'OVERDRIVE', 130: 'MAXIMUM'}
meta['fonts'] = {}
area = 0
for size, text in NEED.items():
    px = size * K
    chars = sorted(set(text))
    rend = [swffont.render_glyph(FONT, c, px) for c in chars]
    left = max(ox for _, ox, _ in rend) + 1
    top = max(oy for _, _, oy in rend) + 1
    w = left + max(im.width - ox for im, ox, _ in rend) + 1
    h = top + max(im.height - oy for im, _, oy in rend) + 1
    imgs = []
    for im, ox, oy in rend:
        c = Image.new('RGBA', (w, h), (255, 255, 255, 0))
        c.alpha_composite(im, (left - ox, top - oy))
        imgs.append(c)
        area += im.width * im.height
    name = 'zeph%d' % size
    write_anim(name, imgs, (left / w, top / h))
    k = px / FONT['em']
    meta['fonts'][name] = dict(a=name, size=px, chars=''.join(chars), adv=[round(FONT['advances'][swffont.glyph_index(FONT, c)] * k, 4) for c in chars],
                               ascent=round(FONT['ascent'] * k, 4), descent=round(FONT['descent'] * k, 4), leading=round(FONT['leading'] * k, 4))
print('font _zeph: %d sizes, %d px' % (len(NEED), area))

meta['smooth'] = sorted(smooth)
json.dump(pivots, open(os.path.join(OUT, 'pivots.json'), 'w'), indent=0)
json.dump(meta, open(os.path.join(OUT, 'meta.json'), 'w'), indent=1)
