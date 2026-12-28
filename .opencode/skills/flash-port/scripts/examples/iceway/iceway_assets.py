"""Builds the Iceway graphics for KadoKadeo from the released game.swf of the Arkadeo game (Arkadeo/games/iceway/swf: the
symbols of gfx.swf, the bitmaps of the characters, the fonts).

Iceway is drawn at 1 canvas pixel per Flash pixel (the Arkadeo game area: 600 x 460 of its 600 x 480 stage) and its
pictures are pixel art (bitmaps of the SWF at whole positions): every texture is at 1 px per Flash pixel (clipexport res
0.5, K = 2) from the FFDec export of the shapes at zoom 1 composed with nearest sampling, the pixels Flash drew.
  - the symbols the League uses (gfx.*) are Clip timelines (clipexport.py) named after their class: the border of snow
    (Snow, its `sub` driven by the code), the lakes (Lake), the fences (Barrier: labels t / l / r / b, its `sub`), the
    trees and the snowman (Block), the house (Arrival), the flakes (Flocon, 4 px per Flash pixel: the particles show it
    up to 4.5 times bigger) and the dust (Eclat) of the effects, the frame
    of the timer (Timer), the reset button (gfx.Button2, a SimpleButton: its up and over pictures), the icon of the reset
    button on the intro screen (the picture of IntroScreen, its text fields are laid out by the game);
  - the speech bubble (gfx.Bubble, a vector shape the Popup stretches to 100 px wide and to the height of its text):
    drawn at the size of a text of 1 to 4 lines of the font _PixelSquare 10;
  - the square of a path (gfx.Selection: a white rounded rectangle the code draws) with the glow of the selected
    character baked (InteractiveEntity.getSelectFilters: the girl's yellow, the dog's blue), and without;
  - the characters: the PNG sheets of TilesManager (anim/girl.png, boy.png, dog.png: the GirlTilesData... bitmaps of
    game.swf) whole, the game cuts them (mt.deepnight.SpriteLib), and their reflections on the ice (Reflection: the
    picture of the frame upside down under a gradient mask, redrawn at every frame) drawn once per frame of each group;
    the reflections of the trees and of the snowman too (Skinner: Reflection of the 3 frames of Block);
  - the texts are drawn with the glyphs of the fonts embedded in game.swf (_PixelSquare 10 of the bubbles,
    _PixelSquareBold 24 of the timer, Chubby Cheeks and The Kings of the House of the intro and score screens), white
    (tinted by the game);
  - the title (gfx.Logo) for the start screen.
Writes <out>/src (images), <out>/pivots.json, <out>/clips.json and <out>/meta.json.
usage: iceway_assets.py <archive folder Arkadeo/games/iceway> <out dir>
"""
import os, sys, json, shutil, math, zlib, struct
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
import numpy as np
from PIL import Image
import swfrender as R
import clipexport as C
import swftext
import swfdump as SD
import swffont

# game.swf + FFDec exports (sh ../../tools/prepare_game.sh <archive>/Arkadeo/games/iceway iceway game)
W = os.path.join(os.environ.get('KKP_WORK', os.path.expanduser('~/kadokadeo-port')), 'iceway', '')
ARCH = sys.argv[1]
OUT = sys.argv[2]
SRC = os.path.join(OUT, 'src')
if os.path.isdir(SRC):
    shutil.rmtree(SRC)
os.makedirs(SRC)

G = R.SWF(W + 'game.swf', W + 'shp1_game', Z=1)
G.nearest = True


def symbol_classes(path):
    """AS3 SymbolClass: class name -> character id (the released names end with '_')"""
    raw = open(path, 'rb').read()
    data = raw[:8] + (zlib.decompress(raw[8:]) if raw[:3] == b'CWS' else raw[8:])
    bb = SD.Bits(data, 8); bb.rect(); bb.u16(); bb.u16()
    out = {}
    for code, body in SD.read_tags(data, bb.pos, len(data)):
        if code == 76:
            b = SD.Bits(body)
            for _ in range(b.u16()):
                t = b.u16()
                out[b.string()] = t
    return out


def buttons(path):
    """DefineButton2: id -> [(states, character, matrix)] (states: 1 up, 2 over, 4 down, 8 hit)"""
    raw = open(path, 'rb').read()
    data = raw[:8] + (zlib.decompress(raw[8:]) if raw[:3] == b'CWS' else raw[8:])
    bb = SD.Bits(data, 8); bb.rect(); bb.u16(); bb.u16()
    out = {}
    for code, body in SD.read_tags(data, bb.pos, len(data)):
        if code != 34:
            continue
        bid = struct.unpack_from('<H', body, 0)[0]
        b = SD.Bits(body, 2)
        b.u8(); b.u16()
        recs = []
        while True:
            b.align()
            f = b.u8()
            if f == 0:
                break
            cid, depth, m = b.u16(), b.u16(), b.matrix()
            b.align()
            b.cxform(True)
            assert not (f & 0x30), 'filters / blend in a button record'
            recs.append((f & 15, cid, m))
        out[bid] = recs
    return out


SYM = symbol_classes(W + 'game.swf')


def sid(cls):
    return SYM['gfx_.%s_' % cls]


# (no frame script in the gfx.* classes: every clip loops, the code stops them)
E = C.Exporter(G, SRC, '', {})
E.fixed_res = 0.5
E.code_clips = True
meta = {}


def write_images(name, imgs, pivot=(0, 0)):
    d = os.path.join(SRC, name)
    os.makedirs(d, exist_ok=True)
    for i, im in enumerate(imgs):
        im.save(os.path.join(d, '%d.png' % (i + 1)), optimize=True)
    E.pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]
    E.area[name] = sum(im.width * im.height for im in imgs)


def collect(inst, M=R.IDENT, cx=R.NOCX):
    out = []
    R.Renderer(G, 1).collect(inst, M, cx, set(), out)
    return out


def draw_at(cmds, x0, y0, w, h):
    """the commands drawn on a w x h canvas whose top left corner is (x0, y0) in Flash pixels (1 px per Flash pixel)"""
    canvas = np.zeros((h, w, 4), dtype=np.float32)
    R.Renderer(G, 1).draw(cmds, canvas, (x0, y0))
    return canvas


def to_image(canvas):
    return Image.fromarray(np.clip(canvas * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa').convert('RGBA')


def frame_cmds(sid_, f, M=R.IDENT):
    return collect(R.Instance(G, sid_, ctrl={sid_: f, '__noactions__': True}), M)


# ---------------------------------------------------------------- clips
CLIPS = [
    # (class, children driven by the code)
    ('Snow', ('sub_',)), ('Lake', ()), ('Barrier', ('sub_',)), ('Block', ()), ('Arrival', ()),
    ('Eclat', ()), ('Timer', ()), ('IntroScreen', ()),
]
for cls, code in CLIPS:
    E.export(sid(cls), cls, code=code, res=0.5)
# the flake of the snow, a vector shape the particles show up to 4.5 times bigger (Fx.makeSnowParticle: 3 x depth / 100):
# 4 px per Flash pixel from the FFDec export at zoom 4
G4 = R.SWF(W + 'game.swf', W + 'shp4_game', Z=4)
E4 = C.Exporter(G4, SRC, '', {})
E4.fixed_res = 2.0
E4.export(sid('Flocon'), 'Flocon', res=2.0)
for k in ('clips', 'pivots', 'area'):
    getattr(E, k).update(getattr(E4, k))
print('clips', len(E.clips), 'warnings', E.warnings + E4.warnings)

# gfx.Button2 (SimpleButton): the picture of its up state, and of its over / down state
BTN = buttons(W + 'game.swf')[sid('Button2')]
states = []
for mask in (1, 2):
    cm = []
    for st, cid, m in BTN:
        if st & mask:
            M = dict(a=m['a'], b=m['b'], c=m['c'], d=m['d'], tx=m['tx'], ty=m['ty'])
            if cid in G.sprites:
                cm += collect(R.Instance(G, cid), M)
            else:
                cm.append(('shape', cid, M, R.NOCX))
    states.append(cm)
imgs, reg = E.render(states, 1.0, margin=0)
E.write_anim('Button2', imgs, reg)
hit = [(cid, m) for st, cid, m in BTN if st & 8][0]
hb = G.shapes[hit[0]]
meta['button2'] = dict(w=round(imgs[0].width, 3), h=round(imgs[0].height, 3), hit=[hb[0], hb[2], hb[1] - hb[0], hb[3] - hb[2]])
print('button2', meta['button2'])

# ---------------------------------------------------------------- gfx.Bubble, stretched by gfx.Popup.resize
# _bubble.width = 100, _bubble.height = _text.height + 20 (_text.height = _text.textHeight: n lines of _PixelSquare 10)
BUBBLE = sid('Bubble')
bx0, bx1, by0, by1 = G.shapes[[v for k, v in G.sprites[BUBBLE].frames[0] if k == 'place'][0]['char']]
FONTS = swffont.read_fonts(W + 'game.swf')
BY_NAME = {f['name']: f for f in FONTS.values()}
ps = BY_NAME['_PixelSquare']
LINE = (ps['ascent'] + ps['descent']) * 10.0 / ps['em']
bubbles = []
sx = 100.0 / (bx1 - bx0)
for n in range(1, 5):
    th = n * LINE
    sy = (th + 20) / (by1 - by0)
    bubbles.append(frame_cmds(BUBBLE, 1, dict(a=sx, b=0, c=0, d=sy, tx=0, ty=0)))
imgs, reg = E.render(bubbles, 1.0, margin=1)
E.write_anim('Bubble', imgs, reg)
meta['bubble'] = dict(x0=bx0, x1=bx1, y0=by0, y1=by1, line=round(LINE, 6))

# ---------------------------------------------------------------- gfx.Selection.draw (+ the filters of the selected character)
# lineStyle(2, 0xFFFFFF, 1.); drawRoundRect(3, 3, 26, 26, 10): the rectangle drawn 8 times finer, reduced
SS = 8
TS = 32
PAD = 8


def round_rect_stroke():
    n = (TS + 2 * PAD) * SS
    yy, xx = np.mgrid[0:n, 0:n]
    px = (xx + 0.5) / SS - PAD
    py = (yy + 0.5) / SS - PAD

    def inside(x0, y0, x1, y1, r):
        cx = np.clip(px, x0 + r, x1 - r)
        cy = np.clip(py, y0 + r, y1 - r)
        return ((px - cx) ** 2 + (py - cy) ** 2 <= r * r) & (px >= x0) & (px <= x1) & (py >= y0) & (py <= y1)
    # the rectangle (3, 3) - (29, 29), corners of radius 5 (ellipse 10), the line 2 px wide centred on it
    outer = inside(2, 2, 30, 30, 6)
    inner = inside(4, 4, 28, 28, 4)
    m = (outer & ~inner).astype(np.float32)
    m = m.reshape(TS + 2 * PAD, SS, TS + 2 * PAD, SS).mean(axis=(1, 3))
    return np.stack([m, m, m, m], axis=-1).astype(np.float32)


sel = round_rect_stroke()


def glow(color, alpha, bx, by, strength, quality=1):
    return dict(type='glow', color=((color >> 16) & 255, (color >> 8) & 255, color & 255, int(round(alpha * 255))),
                blurX=bx, blurY=by, strength=strength, inner=False, knockout=False, passes=quality)


GIRL_GLOW = glow(0xF7BC0A, 0.5, 8, 8, 4)
DOG_GLOW = glow(0x44B9EB, 0.5, 8, 8, 4)
write_images('Selection', [to_image(sel), to_image(R.apply_filter(sel.copy(), GIRL_GLOW, 1)),
                           to_image(R.apply_filter(sel.copy(), DOG_GLOW, 1))], (PAD / (TS + 2.0 * PAD),) * 2)

# ---------------------------------------------------------------- the characters (TilesManager) and their reflections
GRAD_RATIO = 150 / 255.0


def gradient(h, alpha):
    """the gradient mask of Reflection: alpha at the top, 0 from gradientRatio 150 (of 255) of its height down"""
    j = (np.arange(h) + 0.5) / h
    return (alpha * np.clip(1 - j / GRAD_RATIO, 0, 1)).astype(np.float32)


def reflection(snap, alpha):
    """the BitmapData of the snapshot upside down (scaleY = -1) under the gradient mask (alpha -> 0 at 150 / 255)"""
    a = np.array(snap.convert('RGBA')).astype(np.float32)
    a = a[::-1]
    a[..., 3] *= gradient(a.shape[0], alpha)[:, None]
    return Image.fromarray(np.clip(a + 0.5, 0, 255).astype(np.uint8), 'RGBA')


# TilesManager: unit 50 x 50, default centre, the groups (sliceUnit) of each sheet
SHEETS = {
    'girl': ((0.32, 0.80), [('down', 0, 0, 7), ('left', 0, 1, 7), ('up', 0, 2, 7), ('win', 0, 3, 1), ('oups', 0, 4, 8)]),
    'dog': ((0.43, 0.75), [('down', 0, 1, 5), ('up', 0, 2, 5), ('left', 0, 0, 5), ('fall_left', 0, 3, 3), ('fall_down', 0, 4, 3),
                           ('fall_up', 0, 5, 3)]),
    'boy': ((0.45, 0.85), [('cry', 0, 0, 8), ('down', 0, 1, 7), ('left', 0, 3, 7), ('up', 0, 2, 7)]),
}
U = 50
HIT = Lib_TILE_MID = 16
meta['reflect'] = {}
for name, ((cx, cy), groups) in SHEETS.items():
    sheet = Image.open(os.path.join(ARCH, 'gfx', 'anim', name + '.png')).convert('RGBA')
    write_images(name, [sheet])
    # the bounds of the DSprite (its frame drawn at (Std.int(-cx * 50), Std.int(-cy * 50)) and the hit area of Entity, a
    # 32 x 32 square around the registration point): the size of the snapshot of Reflection
    rx, ry = int(-cx * U), int(-cy * U)
    x0, y0 = min(rx, -HIT), min(ry, -HIT)
    x1, y1 = max(rx + U, HIT), max(ry + U, HIT)
    w, h = int(0.5 + x1 - x0), int(0.5 + y1 - y0)
    refl = {}
    for g, ux, uy, n in groups:
        imgs = []
        for i in range(n):
            fr = sheet.crop(((ux + i) * U, uy * U, (ux + i + 1) * U, (uy + 1) * U))
            snap = Image.new('RGBA', (w, h), (0, 0, 0, 0))
            snap.alpha_composite(fr, (rx - x0, ry - y0))
            imgs.append(reflection(snap, 0.35))
        write_images('r_%s_%s' % (name, g), imgs)
        refl[g] = n
    meta['reflect'][name] = dict(x=x0, y=y0, w=w, h=h, groups=refl)
    print('reflections %-5s bounds (%d, %d) %d x %d' % (name, x0, y0, w, h))

# Skinner: the reflections of the 3 frames of gfx.Block (Reflection(mc, 0.25, 150, 0, offset))
BLOCK = sid('Block')
blocks = []
for f in range(1, G.sprites[BLOCK].nframes + 1):
    cm = frame_cmds(BLOCK, f)
    b = R.Renderer(G, 1).bounds(cm)
    bx, by = b[0], b[1]
    w, h = int(0.5 + b[2] - b[0]), int(0.5 + b[3] - b[1])
    snap = to_image(draw_at(cm, bx, by, w, h))
    write_images('r_block_%d' % f, [reflection(snap, 0.25)])
    blocks.append(dict(x=bx, y=by, w=w, h=h))
meta['reflect']['block'] = blocks
print('block reflections', blocks)

# ---------------------------------------------------------------- fonts: the glyphs of the embedded fonts, white (the game
# tints them), one picture per character on one canvas (the pen position on the baseline at the pivot)


def glyph_anim(name, font, size, leading):
    chars = [c for c in font['codes'] if 32 <= c < 0x10000]
    rend = [swffont.render_glyph_index(font, font['codes'].index(c), size) for c in chars]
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
    em = float(font['em'])
    k = size / em
    # (the line: ascent + descent of the font + the leading of the TextFormat of the field; the advances in twips, like the
    # Flash player lays the glyphs out: "Allons chercher" of a bubble, 1820 twips, fits its 91 px)
    return dict(a=name, size=size, chars=''.join(chr(c) for c in chars),
                adv=[round(font['advances'][font['codes'].index(c)] * k * 20) / 20 for c in chars],
                ascent=round(font['ascent'] * k, 4), descent=round(font['descent'] * k, 4), leading=leading)


# gfx.Popup: TextFormat("_PixelSquare", 10, 0); gfx.Timer: TextFormat("_PixelSquareBold", 24, 0x2C898B); the fields of
# IntroScreen / ScoreScreen (their DefineEditText: Chubby Cheeks 49 / 33, The Kings of the House 18 / 26, leading 2)
meta['fonts'] = {
    'pixel10': glyph_anim('fPixel10', BY_NAME['_PixelSquare'], 10, 0),
    'pixelBold24': glyph_anim('fPixelBold24', BY_NAME['_PixelSquareBold'], 24, 0),
}
def filter_args(f):
    """the filters of a placement (PlaceObject3) as the arguments of the filters of arkadeo: [0, color, alpha, blurX, blurY,
    strength, quality, inner] a glow, [1, distance, angle (degrees), color, alpha, blurX, blurY, strength, quality, inner] a
    drop shadow"""
    r, g, b, a = f['color']
    col = (r << 16) | (g << 8) | b
    if f['type'] == 'glow':
        return [0, col, round(a / 255.0, 4), f['blurX'], f['blurY'], round(f['strength'], 6), f['passes'], 1 if f['inner'] else 0]
    assert f['type'] == 'dropshadow', f
    return [1, f['distance'], round(math.degrees(f['angle']), 4), col, round(a / 255.0, 4), f['blurX'], f['blurY'], round(f['strength'], 6),
            f['passes'], 1 if f['inner'] else 0]


TEXTS = swftext.all_edittexts(W + 'game.swf')
fields = {}
for cls in ('IntroScreen', 'ScoreScreen'):
    for k, v in G.sprites[sid(cls)].frames[0]:
        if k != 'place' or v.get('char') not in TEXTS:
            continue
        t = TEXTS[v['char']]
        fname = {'Chubby Cheeks': 'chubby', 'The Kings of the House': 'kings'}[t['fontInfo']['name']]
        key = '%s%d' % (fname, int(t['height']))
        if key not in meta['fonts']:
            meta['fonts'][key] = glyph_anim('f_' + key, BY_NAME[t['fontInfo']['name']], t['height'], t['leading'])
        m = v['matrix']
        fields.setdefault(cls, {})[v['name'].rstrip('_')] = dict(
            font=key, x=round(m['tx'], 3), y=round(m['ty'], 3), sx=round(m['a'], 5), sy=round(m['d'], 5),
            w=round(t['bounds'][1] - t['bounds'][0], 3), h=round(t['bounds'][3] - t['bounds'][2], 3),
            bx=t['bounds'][0], by=t['bounds'][2], color=int(t['color'][1:], 16), align=t['align'], depth=v['depth'],
            filters=[filter_args(f) for f in (v.get('filters') or [])])
meta['fields'] = fields
for k_, v in meta['fonts'].items():
    print('font %-12s %3d glyphs, ascent %.2f descent %.2f leading %.2f' % (k_, len(v['chars']), v['ascent'], v['descent'], v['leading']))

# ---------------------------------------------------------------- the title (gfx.Logo, for the start screen)
LOGO = sid('Logo')
imgs, reg = E.render([frame_cmds(LOGO, 1)], 1.0, margin=1)
os.makedirs(os.path.join(OUT, 'title'), exist_ok=True)
imgs[0].save(os.path.join(OUT, 'title', '1.png'))

json.dump(E.clips, open(os.path.join(OUT, 'clips.json'), 'w'), separators=(',', ':'))
json.dump(E.pivots, open(os.path.join(OUT, 'pivots.json'), 'w'), indent=0)
json.dump(meta, open(os.path.join(OUT, 'meta.json'), 'w'), indent=1)
tot = sum(E.area.values())
print('anims %d, area %.2f Mpx' % (len(E.area), tot / 1e6))
for k_, v in sorted(E.area.items(), key=lambda x: -x[1])[:20]:
    print('  %-24s %8d px' % (k_, v))
