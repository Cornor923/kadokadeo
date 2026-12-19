"""Battle Sheep (Arkadeo): the pictures of the released game.swf and gfx.swf, for the sprite sheets of the game.

- sheet 0 (pixel art, drawn without smoothing by the game): the three bitmaps game.swf embeds (@:bitmap of Game.hx:
  GfxTiles = tiles.png, the SpriteLib sheet cut by Game.initTiles; GfxBg = bg.jpg, the sky; GfxFg = plateau.png, the
  field) and the band of gfx.Tooltip (its shape is the bitmap fill of a JPEG of gfx.swf, 640 x 53 at (0, 0));
- sheet 1 (smoothed): the glyphs of the fonts gfx.swf embeds, white (tinted by arkadeo.TextField):
  * pop: Arial Bold of gfx.Pop1..4 (13 px in the SWF), drawn at 16 px with a thin black outline like the HTML5 port of
    the game (readability of the numbers over the field, the choice of the user), at 2 px per pixel (the counters of the
    league are shown 1.6 times bigger: the game draws them at half their size);
  * vic: Arista 2.0 50 px (gfx.Victoire), bonus: Arista 2.0 25 px (gfx.VictoireBonus), tip: Arial 11 px (gfx.Tooltip);
- gfx.Logo (for the start screen): out/title/logo.png.
usage: battlesheep_assets.py <out dir>      env: KKP_WORK (default ~/kadokadeo-port): $KKP_WORK/battlesheep/{game,gfx}.swf
and the FFDec exports of gfx.swf (sh ../../tools/prepare_game.sh <Arkadeo/games/battleSheep> battlesheep gfx)
"""
import os, sys, json, shutil, math, struct, zlib, io
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
import numpy as np
from PIL import Image, ImageChops, ImageFilter
import swfrender as R
import swftext
import swffont

W = os.path.join(os.environ.get('KKP_WORK', os.path.expanduser('~/kadokadeo-port')), 'battlesheep', '')
OUT = sys.argv[1]
SRC0 = os.path.join(OUT, 'src')
SRC1 = os.path.join(OUT, 'src1')
for d in (SRC0, SRC1):
    if os.path.isdir(d):
        shutil.rmtree(d)
    os.makedirs(d)

pivots0, pivots1 = {}, {}
meta = {}


def swf_tags(path):
    raw = open(path, 'rb').read()
    body = zlib.decompress(raw[8:]) if raw[:3] == b'CWS' else raw[8:]
    nbits = body[0] >> 3
    off = (5 + 4 * nbits + 7) // 8 + 4
    while off < len(body):
        h = struct.unpack_from('<H', body, off)[0]
        off += 2
        code, ln = h >> 6, h & 63
        if ln == 63:
            ln = struct.unpack_from('<I', body, off)[0]
            off += 4
        yield code, body[off:off + ln]
        off += ln


def symbols(path):
    out = {}
    for code, data in swf_tags(path):
        if code == 76:
            n = struct.unpack_from('<H', data, 0)[0]
            p = 2
            for _ in range(n):
                cid = struct.unpack_from('<H', data, p)[0]
                e = data.index(b'\0', p + 2)
                out[data[p + 2:e].decode()] = cid
                p = e + 1
    return out


def bitmap(path, cid):
    """DefineBitsJPEG2 (a JPEG, or the PNG @:bitmap embedded as it is)"""
    for code, data in swf_tags(path):
        if code == 21 and struct.unpack_from('<H', data, 0)[0] == cid:
            b = data[2:]
            if b[:4] == b'\xff\xd9\xff\xd8':
                b = b[4:]
            return Image.open(io.BytesIO(b)).convert('RGBA')
    raise SystemExit('no bitmap %d in %s' % (cid, path))


def write(src, pivots, name, imgs, pivot=(0, 0)):
    d = os.path.join(src, name)
    os.makedirs(d, exist_ok=True)
    for i, im in enumerate(imgs):
        im.save(os.path.join(d, '%d.png' % (i + 1)), optimize=True)
    pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]


# ---------------------------------------------------------------- sheet 0: the bitmaps of game.swf, the band of the tip
gsym = symbols(W + 'game.swf')
for name, cls in (('tiles', 'GfxTiles_'), ('bg', 'GfxBg_'), ('plateau', 'GfxFg_')):
    im = bitmap(W + 'game.swf', gsym[cls])
    write(SRC0, pivots0, name, [im])
    print(name, cls, gsym[cls], im.size)

# gfx.Tooltip: shape 31 (a bitmap fill of the JPEG 30, 640 x 53 at (0, 0)) under its field _text
tip = bitmap(W + 'gfx.swf', 30)
write(SRC0, pivots0, 'tooltip', [tip])

# ---------------------------------------------------------------- sheet 1: the glyphs of the embedded fonts
FONTS = swffont.read_fonts(W + 'gfx.swf')
ETEXTS = swftext.all_edittexts(W + 'gfx.swf')
ARIAL_BOLD, ARIAL, ARISTA = 6, 32, 1
ASCII = ''.join(chr(c) for c in range(32, 127))
LATIN = ''.join(chr(c) for c in range(0xA0, 0x100))
G_PAD = 2


def outline(im, px):
    """the glyph (white) over a black copy of it grown by px pixels (PIXI's stroke of the HTML5 port)"""
    a = im.split()[3]
    grown = a.filter(ImageFilter.MaxFilter(2 * px + 1))
    out = Image.new('RGBA', im.size, (0, 0, 0, 0))
    out.putalpha(grown)
    out.alpha_composite(im)
    return out


def font_glyphs(name, fid, size, chars, z=1, stroke=0):
    """the glyphs of font fid at `size` px, z pixels per pixel, white: images of one size, the pen origin at the pivot;
    the FontDef of arkadeo.TextField (advances / metrics at z times the size)"""
    f = FONTS[fid]
    k = size / f['em']
    chars = ''.join(c for c in chars if ord(c) in f['codes'])
    glyphs = []
    for c in chars:
        gi = f['codes'].index(ord(c))
        im, ox, oy = swffont.render_glyph_index(f, gi, size * z)
        pad = G_PAD + stroke
        c_ = Image.new('RGBA', (im.width + 2 * pad, im.height + 2 * pad), (255, 255, 255, 0))
        c_.alpha_composite(im, (pad, pad))
        if stroke:
            c_ = outline(c_, stroke)
        glyphs.append((c_, ox + pad, oy + pad))
    px = max(g[1] for g in glyphs)
    py = max(g[2] for g in glyphs)
    gw = max(g[0].width - g[1] for g in glyphs) + px
    gh = max(g[0].height - g[2] for g in glyphs) + py
    imgs = []
    for im, ox, oy in glyphs:
        c_ = Image.new('RGBA', (gw, gh), (255, 255, 255, 0))
        c_.alpha_composite(im, (px - ox, py - oy))
        imgs.append(c_)
    write(SRC1, pivots1, 'f_' + name, imgs, (px / gw, py / gh))
    return dict(a='f_' + name, size=size * z, chars=chars,
                adv=[round(f['advances'][f['codes'].index(ord(c))] * k * z, 4) for c in chars],
                ascent=round(f['ascent'] * k * z, 4), descent=round(f['descent'] * k * z, 4), leading=0)


POP_SIZE = 16
POP_Z = 2
fonts = {
    'pop': font_glyphs('pop', ARIAL_BOLD, POP_SIZE, '0123456789/+-', POP_Z, stroke=POP_Z),
    'vic': font_glyphs('vic', ARISTA, 50, ASCII + LATIN),
    'bonus': font_glyphs('bonus', ARISTA, 25, ASCII + LATIN),
    'tip': font_glyphs('tip', ARIAL, 11, ASCII + LATIN),
}
for k_, t in (('vic', 4), ('bonus', 2), ('tip', 33)):
    fonts[k_]['leading'] = ETEXTS[t]['leading']
meta['fonts'] = fonts


# the fields of the symbols of gfx.swf: the box of _text in its clip (the translation of its place + the bounds of the
# DefineEditText), its colour, size and alignment
def place_of(sid):
    """the translation of the field _text in the sprite sid (swfdump of gfx.swf)"""
    lines = open(W + 'dump_gfx.txt', encoding='utf-8').read().splitlines()
    i = lines.index(next(l for l in lines if l.startswith('SPRITE %d ' % sid))) + 1
    while not lines[i].startswith('SPRITE '):
        if 'name=_text' in lines[i]:
            pl = lines[i]
            return float(pl.split('tx=')[1].split()[0]), float(pl.split('ty=')[1].split()[0])
        i += 1
    raise SystemExit('no field _text in sprite %d' % sid)


fields = {}
for name, sid, tid in (('pop1', 52, 51), ('pop2', 50, 49), ('pop3', 48, 47), ('pop4', 8, 7), ('victoire', 5, 4),
                       ('victoireBonus', 3, 2), ('tooltip', 34, 33)):
    t = ETEXTS[tid]
    tx, ty = place_of(sid)
    b = t['bounds']
    fields[name] = dict(x=round(tx + b[0], 4), y=round(ty + b[2], 4), w=round(b[1] - b[0], 4), h=round(b[3] - b[2], 4),
                        color=int(t['color'][1:], 16), size=t['height'], align=t.get('align', 'left'))
    print(name, fields[name])
meta['fields'] = fields

# the counters drawn at 16 px instead of 13: the centre of their digits kept where the SWF draws it (Flash: first
# baseline at 2 + ascent in the box, the digits Arial Bold, cap height 0.716 em)
f = FONTS[ARIAL_BOLD]
CAP = 0.716
p = fields['pop2']
cy13 = p['y'] + 2 + f['ascent'] / f['em'] * 13 - CAP * 13 / 2
meta['pop'] = dict(cx=round(p['x'] + p['w'] / 2, 4), base=round(cy13 + CAP * POP_SIZE / 2, 4), z=POP_Z)
print('pop centre x %.2f, baseline at 16 px %.2f' % (meta['pop']['cx'], meta['pop']['base']))

# ---------------------------------------------------------------- gfx.Logo (start screen)
G = R.SWF(W + 'gfx.swf', W + 'shp4_gfx', Z=4)
cm = []
R.Renderer(G, 1).collect(R.Instance(G, 29, ctrl={29: 1, '__noactions__': True}), R.IDENT, R.NOCX, set(), cm)
x0, y0, x1, y1 = R.Renderer(G, 1).bounds(cm)
x0, y0 = int(math.floor(x0)) - 1, int(math.floor(y0)) - 1
w, h = int(math.ceil(x1 - x0)) + 3, int(math.ceil(y1 - y0)) + 3
canvas = np.zeros((h * G.Z, w * G.Z, 4), dtype=np.float32)
R.Renderer(G, 1).draw(cm, canvas, (x0, y0))
logo = Image.fromarray(np.clip(canvas * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa').resize((w, h), Image.LANCZOS)
os.makedirs(os.path.join(OUT, 'title'), exist_ok=True)
logo.convert('RGBA').save(os.path.join(OUT, 'title', 'logo.png'))
meta['logo'] = [x0, y0]
print('logo', (x0, y0, w, h))

json.dump(pivots0, open(os.path.join(OUT, 'pivots.json'), 'w'), indent=0)
json.dump(pivots1, open(os.path.join(OUT, 'pivots1.json'), 'w'), indent=0)
json.dump(meta, open(os.path.join(OUT, 'meta.json'), 'w'), indent=1)
