"""Builds the BadaBloom graphics for KadoKadeo from gfx.swf of the Arkadeo game (Arkadeo/games/badabloom/assets).

BadaBloom is drawn at 1 canvas pixel per Flash pixel (the Arkadeo game area: 600 x 460), so the textures are at 1 px per
Flash pixel, from the FFDec export of the shapes at zoom 4.
  - the board: the squares are 57, 50, 44, 40 or 36 px wide (a grid of 7 to 11 squares). Like in the original (bitmaps
    flattened at the size of the grid) the grass, the cliffs, the trees, the roots, the clock of the time bonus and the
    light of a square are drawn once per size, at whole pixels of their square (pivot = top left of the square), with the
    colour matrices, the overlay layers and the shadows of the symbols;
  - clips (clipexport.py, 1 px per Flash pixel): the two flowers of Flower, their `particles` (turned at random by the
    game), Particleleaf, OptiPow, TileHighlight;
  - gfx.Background on the 600 x 480 stage, gfx.Clouds, gfx.Chrono, gfx.Firefly: one picture each;
  - gfx.Render, laid over the whole stage in the blend mode OVERLAY (applied by the game: arkadeo.OverlayFilter);
  - gfx.Rays: its four strips with their blur, and their place / alpha on its 70 frames (added to the game);
  - the points of the squares, the points of the crossings and the glyphs of the texts: Cooper Std Black, embedded in gfx.swf;
  - the glow of the clock (GradientGlowFilter 60 x 60, quality 3): one picture per strength, red then white for the alarm of
    the last 15 s, white for the time bonus.
Writes <out>/src (images), <out>/pivots.json, <out>/clips.json and <out>/meta.json.
usage: badabloom_assets.py <out dir>
"""
import os, sys, json, shutil, math
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
import numpy as np
from PIL import Image
import swfrender as R
import clipexport as C
import swffont

# gfx.swf + FFDec exports (see rebuild_assets.sh)
W = os.path.join(os.environ.get('KKP_WORK', os.path.expanduser('~/kadokadeo-port')), 'badabloom', '')
OUT = sys.argv[1]
SRC = os.path.join(OUT, 'src')
if os.path.isdir(SRC):
    shutil.rmtree(SRC)
os.makedirs(SRC)

G = R.SWF(W + 'gfx.swf', W + 'shp4_gfx', Z=4)
G.flash_replace = True
G.overlay = True        # the overlay layers of the symbols (over what the symbol draws under them)
G.mask_shape_only = True   # the masks of the roots, filled at 42 %: Flash only keeps their shape
G.blur_filter = True    # the blurred copies of the trees, of gfx.Clouds

# symbols (SymbolClass of gfx.swf)
TREES, ROOTS, CLIFFS, RENDER, LIGHT, LEAF, FIREFLY, BONUS, POW, RAYS, CHRONO, CLOUDS, BACKGROUND, GRASS, FLOWER = \
    61, 79, 106, 109, 125, 129, 131, 173, 212, 230, 237, 242, 248, 253, 282
POP_ROSE, POP_ROSEDOREE, POLLEN = 278, 281, 267
COOPER = 1
# GFX_TILE_SIZE of the original, and TILE_SIZE for a grid of 7, 8, 9, 10 and 11 squares
UNIT = 50.0
SIZES = [57, 50, 44, 40, 36]
AREA_W, AREA_H, STAGE_H = 600, 460, 480

# frame scripts of the AS3 classes (decompiled gfx.* / gfx_fla.*: addFrameScript)
CUSTOM = {
    (POP_ROSE, 35): [['s']], (POP_ROSEDOREE, 35): [['s']],
    (LIGHT, 26): [['s']],
}
E = C.Exporter(G, SRC, '', CUSTOM)
E.clip_res = [0.5]
E.code_for = {POP_ROSE: ('particles',), POP_ROSEDOREE: ('particles',)}
meta = {}


def write_images(name, imgs, pivot=(0, 0)):
    d = os.path.join(SRC, name)
    os.makedirs(d, exist_ok=True)
    for i, im in enumerate(imgs):
        im.save(os.path.join(d, '%d.png' % (i + 1)), optimize=True)
    E.pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]
    E.area[name] = sum(im.width * im.height for im in imgs)


def cmds_of(sid, frame=1, M=R.IDENT, cx=R.NOCX):
    out = []
    R.Renderer(G, 1).collect(R.Instance(G, sid, ctrl={sid: frame, '__noactions__': True}), M, cx, set(), out)
    return out


def draw_at(cmds, x0, y0, w, h):
    """picture of w x h pixels whose pixel (0, 0) is the world point (x0, y0), at 1 px per world unit"""
    Z = G.Z
    canvas = np.zeros((h * Z, w * Z, 4), dtype=np.float32)
    R.Renderer(G, 1).draw(cmds, canvas, (x0, y0))
    im = Image.fromarray(np.clip(canvas * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa')
    return im.resize((w, h), Image.LANCZOS).convert('RGBA')


def bounds(cmds):
    return R.Renderer(G, 1).bounds(cmds)


def shape_bounds(cmds):
    """Flash's getBounds: the shapes only (the filters are not counted)"""
    def strip(cs):
        return [(c[0], strip(c[1]), []) + tuple(c[3:]) if c[0] == 'layer' else c for c in cs]
    return bounds(strip(cmds))


def scaled(k, tx=0.0, ty=0.0, ky=None):
    return dict(a=k, b=0.0, c=0.0, d=k if ky is None else ky, tx=tx, ty=ty)


def write_common(name, lists):
    """the pictures of several command lists on one canvas of whole pixels, the pivot at the point (0, 0)"""
    bs = [bounds(c) for c in lists]
    x0 = math.floor(min(b[0] for b in bs)) - 1
    y0 = math.floor(min(b[1] for b in bs)) - 1
    x1 = math.ceil(max(b[2] for b in bs)) + 1
    y1 = math.ceil(max(b[3] for b in bs)) + 1
    w, h = x1 - x0, y1 - y0
    write_images(name, [draw_at(c, x0, y0, w, h) for c in lists], (-x0 / w, -y0 / h))


# ---------------------------------------------------------------- the board, one picture per size of the squares
# Roots2: its labels, in the order of View.ROOTS (the frame 1 is empty)
LABELS = ['b', 'l', 't', 'r', 'bt', 'lr', 'br', 'bl', 'lt', 'rt', 'blrt', 'blr', 'blt', 'lrt', 'brt']
frame_of = G.sprites[ROOTS].labels
assert sorted(frame_of) == sorted(LABELS), frame_of
for s in SIZES:
    k = s / UNIT
    write_common('grass%d' % s, [cmds_of(GRASS, 1, scaled(k))])
    write_common('cliff%d' % s, [cmds_of(CLIFFS, f, scaled(k)) for f in range(1, 6)])
    write_common('root%d' % s, [cmds_of(ROOTS, frame_of[l], scaled(k)) for l in LABELS])
    # View.drawTrigger: in the middle of the square, 10 px lower; View.drawBonus: in its middle
    write_common('tree%d' % s, [cmds_of(TREES, f, scaled(k, s / 2.0, s / 2.0 + 10)) for f in (1, 2, 3)])
    write_common('clock%d' % s, [cmds_of(BONUS, 1, scaled(k, s / 2.0, s / 2.0))])
# (Lib.flatten: the place of their bitmaps is the top left of their bounds, the order of DepthManager.ysort)
meta['treeTop'] = [round(shape_bounds(cmds_of(TREES, f))[1], 3) for f in (1, 2, 3)]
meta['clockTop'] = round(shape_bounds(cmds_of(BONUS))[1], 3)

# ---------------------------------------------------------------- clips
# (gfx.Flower is only the choice between its two flowers, both at (0, 0.65): the game puts the one it wants)
meta['flower'] = [G.sprites[FLOWER].frames[0][i][1]['matrix']['ty'] for i in range(len(G.sprites[FLOWER].frames[0]))
                  if G.sprites[FLOWER].frames[0][i][0] == 'place'][0]
meta['clipNames'] = {
    'Rose': E.export(POP_ROSE, 'Rose', res=0.5),
    'RoseDoree': E.export(POP_ROSEDOREE, 'RoseDoree', res=0.5),
    'Leaf': E.export(LEAF, 'Leaf', res=0.5),
    'Pow': E.export(POW, 'Pow', res=0.5),
}
# `particles` of the flowers, turned at random by their first frame: a clip of its own (a turn made by the code stays, the
# timeline of a clip places its layers again at each frame), its place and its last frame in the two flowers
E.clips['Pollen'] = E.clips[E.export(POLLEN, 'Pollen', res=0.5)]
meta['clipNames']['Pollen'] = 'Pollen'
meta['pollen'] = []
for n in ('Rose', 'RoseDoree'):
    ls = E.clips[n]['layers']
    i = [L.get('nm') for L in ls].index('particles')
    assert i == len(ls) - 1, ls    # (over the petals)
    L = ls.pop(i)
    meta['pollen'].append(L['m0'][:2] + [max(j for j, v in enumerate(L['p']) if v) + 1])
# TileHighlight: its light (a plain square), its alphas by frame; the game adds it to the board
write_images('light', [draw_at(cmds_of(124), 0, 0, 50, 50)])
alphas = []
for f in G.sprites[LIGHT].frames:
    for k, v in f:
        if k == 'place' and v.get('cx'):
            alphas.append(round(v['cx']['mult'][3], 4))
            break
    else:
        alphas.append(alphas[-1])
E.clips['Light'] = dict(n=len(alphas), r=0.5, layers=[dict(k=1, a='light', t=[1] * len(alphas), m0=[0, 0, 1, 1, 0], al=alphas)],
                        acts={str(len(alphas)): [['s']]})
meta['clipNames']['Light'] = 'Light'
print('clips', len(E.clips), 'warnings', E.warnings)

# ---------------------------------------------------------------- the decor
# BackgroundView: gfx.Background stretched to 600 x 480 (its size: its shapes), shown 600 x 460
b = shape_bounds(cmds_of(BACKGROUND))
kx, ky = AREA_W / (b[2] - b[0]), STAGE_H / (b[3] - b[1])
write_images('background', [draw_at(cmds_of(BACKGROUND, 1, scaled(kx, ky=ky)), 0, 0, AREA_W, AREA_H).convert('RGB').convert('RGBA')])
# gfx.Clouds, flattened (Lib.flatten: its pixel (0, 0) = the top left of its bounds, at its place)
b = shape_bounds(cmds_of(CLOUDS))
meta['cloud'] = [round(b[0], 3), round(b[1], 3), round(b[2] - b[0], 3)]
write_common('cloud', [cmds_of(CLOUDS, 1, dict(R.IDENT, tx=-b[0], ty=-b[1]))])
write_common('firefly', [cmds_of(FIREFLY)])
# gfx.Chrono, flattened: put at (407, 370) of the view by the top left of its bounds
cm = cmds_of(CHRONO)
b = shape_bounds(cm)
meta['chrono'] = [round(b[2] - b[0], 3), round(b[3] - b[1], 3)]
M = dict(R.IDENT, tx=-b[0], ty=-b[1])
write_common('chrono', [cmds_of(CHRONO, 1, M)])

# TopView: gfx.Render and gfx.Rays stretched to the stage by their size (the frame 1 of the rays, without their filters)
b = shape_bounds(cmds_of(RENDER))
write_images('render', [draw_at(cmds_of(RENDER, 1, scaled(AREA_W / (b[2] - b[0]), ky=STAGE_H / (b[3] - b[1]))), 0, 0, AREA_W, AREA_H)])
b = shape_bounds(cmds_of(RAYS))
sx, sy = AREA_W / (b[2] - b[0]), STAGE_H / (b[3] - b[1])
layers = {}
rays = []
for f in G.sprites[RAYS].frames:
    for k, v in f:
        assert k in ('place', 'remove', 'label'), k
        if k == 'place':
            L = layers.setdefault(v['depth'], {})
            for key in ('char', 'matrix', 'cx', 'filters'):
                if v.get(key) is not None:
                    L[key] = v[key]
    rays.append({d: dict(L) for d, L in layers.items()})
ray_layers = []
for i, d in enumerate(sorted(layers)):
    L = rays[0][d]
    m = L['matrix']
    # the strip in its own space, blurred as its filter (in stage pixels) once turned and stretched
    lx = math.hypot(m['a'] * sx, m['b'] * sy)
    ly = math.hypot(m['c'] * sx, m['d'] * sy)
    f0 = L['filters'][0]
    assert f0['type'] == 'blur', f0
    cm = cmds_of(L['char'])
    sb = shape_bounds(cm)
    padx, pady = math.ceil(f0['blurX'] / lx * 1.5) + 2, math.ceil(f0['blurY'] / ly * 1.5) + 2
    x0, y0 = math.floor(sb[0]) - padx, math.floor(sb[1]) - pady
    w, h = math.ceil(sb[2]) + padx - x0, math.ceil(sb[3]) + pady - y0
    a = np.asarray(draw_at(cm, x0, y0, w, h).convert('RGBa')).astype(np.float32)
    # (boxes of a fractional width: blurred on a picture 4 times bigger)
    big = np.repeat(np.repeat(a, 4, axis=0), 4, axis=1)
    big = np.stack([R.box_blur(big[..., c], f0['blurX'] / lx * 4, f0['blurY'] / ly * 4, f0.get('passes', 1)) for c in range(4)], axis=-1)
    small = big.reshape(h, 4, w, 4, 4).mean(axis=(1, 3))
    im = Image.fromarray(np.clip(small + 0.5, 0, 255).astype(np.uint8), 'RGBa').convert('RGBA')
    write_images('ray%d' % (i + 1), [im], (-x0 / w, -y0 / h))
    rows, al = [], []
    for fr in rays:
        q, mm = fr[d], fr[d]['matrix']
        assert q['cx']['mult'][:3] == [1.0, 1.0, 1.0] and not any(q['cx']['add']), q['cx']
        rows.append(C.decompose(mm['a'] * sx, mm['b'] * sy, mm['c'] * sx, mm['d'] * sy, mm['tx'] * sx, mm['ty'] * sy))
        al.append(round(q['cx']['mult'][3], 3))
    ray_layers.append(dict(k=1, a='ray%d' % (i + 1), t=[1] * len(rays), al=al, **(
        dict(m0=rows[0]) if all(r == rows[0] for r in rows) else dict(m=rows))))
E.clips['Rays'] = dict(n=len(rays), r=0.5, layers=ray_layers)
meta['clipNames']['Rays'] = 'Rays'

# ---------------------------------------------------------------- the texts: Cooper Std Black
FONT = swffont.read_fonts(W + 'gfx.swf')[COOPER]


def text_mask(txt, size):
    """(alpha picture, left, baseline) of a line of text, and its width"""
    kf = size / float(FONT['em'])
    parts = []
    x = 0.0
    for ch in txt:
        gi = swffont.glyph_index(FONT, ch)
        im, ox, oy = swffont.render_glyph_index(FONT, gi, size)
        parts.append((im.split()[3], x - ox, -oy))
        x += round(FONT['advances'][gi] * kf * 20) / 20
    x0 = int(math.floor(min(p[1] for p in parts)))
    y0 = int(min(p[2] for p in parts))
    w = int(math.ceil(max(p[1] + p[0].width for p in parts))) - x0 + 1
    h = int(max(p[2] + p[0].height for p in parts)) - y0
    a = Image.new('L', (w, h), 0)
    for im, px, py in parts:
        layer = Image.new('L', (w, h), 0)
        layer.paste(im, (int(round(px)) - x0, int(py) - y0))
        a = Image.fromarray(np.maximum(np.asarray(a), np.asarray(layer)))
    return a, x0, y0, x


def text_picture(txt, size, color, shadow=None, glow=None, pad=8):
    """a line of text, the pivot at the top middle of its field in the original, with a shadow (dy, color, alpha) or a glow
    (color, blur, strength)"""
    a, x0, y0, tw = text_mask(txt, size)
    kf = size / float(FONT['em'])
    asc = FONT['ascent'] * kf
    w, h = a.width + 2 * pad, a.height + 2 * pad
    al = np.zeros((h, w), dtype=np.float32)
    al[pad:pad + a.height, pad:pad + a.width] = np.asarray(a) / 255.0
    out = np.zeros((h, w, 4), dtype=np.float32)

    def under(col, alpha):
        for c in range(3):
            out[..., c] += alpha * (col >> (16 - 8 * c) & 255) / 255.0 * (1 - out[..., 3])
        out[..., 3] += alpha * (1 - out[..., 3])
    under(color, al)
    if shadow:
        dy, col, sa = shadow
        under(col, np.roll(al, dy, axis=0) * sa)
    if glow:
        col, blur, strength = glow
        under(col, np.clip(R.box_blur(al, blur, blur, 1) * strength, 0, 1))
    im = Image.fromarray(np.clip(out * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa').convert('RGBA')
    # the top middle of its autoSize field in the picture: the line is 2 px lower (the gutter of Flash)
    px = pad - x0 + tw / 2.0
    py = pad - y0 - asc - 2
    return im, px, py


def write_texts(name, texts):
    """pictures of different sizes on one canvas, the same pivot, at whole pixels"""
    l = max(math.ceil(px) for _, px, _ in texts)
    t = max(0, max(math.ceil(py) for _, _, py in texts))
    r = max(math.ceil(im.width - px) for im, px, _ in texts) + 1
    d = max(math.ceil(im.height - py) for im, _, py in texts) + 1
    imgs = []
    for im, px, py in texts:
        c = Image.new('RGBA', (l + r, t + d), (0, 0, 0, 0))
        c.alpha_composite(im, (int(l - round(px)), int(t - round(py))))
        imgs.append(c)
    write_images(name, imgs, (l / (l + r), t / (t + d)))


# ScoreField, the points of a square, 100 to 1000 (alpha 0.8 in the game). Not crossed yet: light and at least 12 px high
# (the choice of the HTML5 port of the player who asked for this one; the original: 0x1A2942, 9 to 14 px, in the blend mode
# OVERLAY), on a dark shadow. Crossed: 14 px, 0xFFFFCC, the shadow of the original
LOCKED_SIZE, UNLOCKED_SIZE = 12, 14
values = [100 * i for i in range(1, 11)]
write_texts('points', [text_picture(str(v), min(max(5 + v // 100, LOCKED_SIZE), UNLOCKED_SIZE), 0xF2E9B8, shadow=(1, 0x0E3A14, 0.75)) for v in values])
write_texts('pointsOn', [text_picture(str(v), UNLOCKED_SIZE, 0xFFFFCC, shadow=(1, 0xEEC061, 1.0)) for v in values])
# View.onCross: 32 px, white, GlowFilter(0xFFFFFF) (6 x 6, strength 2)
write_texts('cross', [text_picture(str(v), 32, 0xFFFFFF, glow=(0xFFFFFF, 6, 2.0)) for v in (1000, 5000)])


def glyph_anim(name, chars, size):
    rend = [swffont.render_glyph(FONT, c, size) for c in chars]
    left = max(ox for _, ox, _ in rend)
    top = max(oy for _, _, oy in rend)
    right = max(im.width - ox for im, ox, _ in rend)
    bottom = max(im.height - oy for im, _, oy in rend)
    w, h = left + right, top + bottom
    imgs = []
    for im, ox, oy in rend:
        c = Image.new('RGBA', (w, h), (255, 255, 255, 0))
        c.alpha_composite(im, (left - ox, top - oy))
        imgs.append(c)
    write_images(name, imgs, (left / w, top / h))
    kf = size / float(FONT['em'])
    return dict(a=name, size=size, chars=chars, adv=[round(FONT['advances'][swffont.glyph_index(FONT, c)] * kf * 20) / 20 for c in chars],
                ascent=round(FONT['ascent'] * kf, 4), descent=round(FONT['descent'] * kf, 4), leading=0)


# the clock (20 px), the points of the board being played (its word 14 px, its number 20 px)
LETTERS = ' ' + ''.join(chr(c) for c in list(range(65, 91)) + list(range(97, 123))) + ''.join(
    c for c in 'àâäçéèêëîïôöùûüÀÂÇÉÈÊÎÔÛñáíóúÑÁÍÓÚß' if ord(c) in FONT['codes'])
meta['fonts'] = {'cooper20': glyph_anim('fCooper20', '0123456789:', 20), 'cooper14': glyph_anim('fCooper14', LETTERS, 14)}

# the GradientGlowFilter of the clock (blur 60 x 60, quality 3, outer): colours c, c, white, alphas 0, 0.5, 1 at the ratios
# 0, 128, 255 of the blurred alpha of the text x the strength; at half size (nothing in it is smaller than 60 px)
a, x0, y0, tw = text_mask('00:15', 20)
PAD = 92
al = np.zeros((a.height + 2 * PAD, a.width + 2 * PAD), dtype=np.float32)
al[PAD:PAD + a.height, PAD:PAD + a.width] = np.asarray(a) / 255.0
blurred = R.box_blur(al, 60, 60, 3)
print('alarm: blurred alpha %.3f' % blurred.max())


def halo(color, strength):
    v = np.clip(blurred * strength, 0, 1) * 255.0
    t = np.clip(v / 128.0, 0, 1)
    u = np.clip((v - 128.0) / 127.0, 0, 1)
    alpha = 0.5 * t + 0.5 * u
    rgb = [(color >> s & 255) * (1 - u) + 255 * u for s in (16, 8, 0)]
    im = np.stack(rgb + [alpha * 255], axis=-1)
    im[..., :3] *= alpha[..., None]
    im = Image.fromarray(np.clip(im + 0.5, 0, 255).astype(np.uint8), 'RGBa')
    return im.resize((im.width // 2, im.height // 2), Image.BOX).convert('RGBA')


pv = ((PAD - x0 + tw / 2.0) / al.shape[1], (PAD + a.height / 2.0) / al.shape[0])
# the alarm: strength 10 at each new second, - 0.5 per frame; the bonus: strength 2 to 20
write_images('alarm', [halo(0xFF0000, 10 - 0.5 * i) for i in range(20)], pv)
write_images('halo', [halo(0xFFFFFF, 2.0 * (i + 1)) for i in range(10)], pv)

json.dump(E.clips, open(os.path.join(OUT, 'clips.json'), 'w'), separators=(',', ':'))
json.dump(E.pivots, open(os.path.join(OUT, 'pivots.json'), 'w'), indent=0)
json.dump(meta, open(os.path.join(OUT, 'meta.json'), 'w'), indent=1)
for n, a in sorted(E.area.items(), key=lambda t: -t[1])[:14]:
    print('%8d px  %s' % (a, n))
print('total %d px, %d animations' % (sum(E.area.values()), len(E.area)))
