"""Builds the Animoz graphics for KadoKadeo from game.swf of the Arkadeo game (Arkadeo/games/animoz/swf).

game.swf is the build of the game: it holds gfx.swf (the animals, the card, the decor) and the bumdum.swf of the effects
(gfx.Guts, gfx.BloodDrop, gfx.LightTriangle), its classes renamed (gfx_.Ball_ ...), so one SWF gives every symbol.
Animoz is drawn at 1 canvas pixel per Flash pixel (the Arkadeo game area: 600 x 460), so the textures are at 1 px per
Flash pixel (clipexport res 0.5, K = 2), from the FFDec export of the shapes at zoom 4.
  - the symbols the League shows are Clip timelines (clipexport.py) named after their class, with the frame scripts of
    their classes (all a stop()): Ball (an animal by frame, 1 to 21: its `smc` driven by the code on the labels stand,
    up, down, over, ambiant, which plays its own `smc`), Parts (the limbs of an animal: frame of the animal, its `smc`
    on the limb 1 to 4), CardAnim (the information card: its `_smc` gfx.Card holds `_ball`, a Ball, and the two text
    fields `_title` / `_txt` the code writes), Bonus, Egg, Spark, the particles, Twinkle, Arrow, Cross, BallCore, Guts,
    BloodDrop, LightTriangle;
  - the decor: gfx.Bg drawn once in a bitmap (Game.initBg: 600 x 460 opaque) and gfx.Foreground at y = 460, above the
    animals;
  - gfx.ScoreGradient: the colours of the score texts (fx.Score reads the pixel (x, 5) of the gradient drawn in a 100 x 10
    bitmap; x = 100 is outside it: getPixel gives 0, black);
  - the texts: the score (fx.Score: Rush.TField.get, the embedded font "coaster" 22), the title (Fredoka One 15) and the
    text (Fredoka One 12) of the card: white glyphs, the game tints them (textColor) and draws the glows of the fields;
    the glyphs of the texts of the catalogs (resources/lang/<fr, en, es>/games/animoz.json).
Writes <out>/src (images), <out>/pivots.json, <out>/clips.json, <out>/meta.json and <out>/title/logo.png (gfx.Typo of
gfx.swf, for the start screen: artwork.py).
usage: animoz_assets.py <out dir> <repository>
"""
import os, sys, json, shutil, math, re, glob
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
import numpy as np
from PIL import Image
import swfrender as R
import clipexport as C
import swftext
import swffont

# game.swf + FFDec exports (sh ../../tools/prepare_game.sh <WebGamesArchives>/Arkadeo/games/animoz animoz game)
W = os.path.join(os.environ.get('KKP_WORK', os.path.expanduser('~/kadokadeo-port')), 'animoz', '')
OUT = sys.argv[1]
REPO = sys.argv[2]
SRC = os.path.join(OUT, 'src')
if os.path.isdir(SRC):
    shutil.rmtree(SRC)
os.makedirs(SRC)

G = R.SWF(W + 'game.swf', W + 'shp4_game', Z=4)
Z = G.Z
# the build renamed the identifiers of the code (gfx_.Ball_ ...), the instance names the code reads too (smc_): their
# names in the sources given back
for sd in G.sprites.values():
    for fr in sd.frames:
        for k, v in fr:
            if k == 'place' and v.get('name') == 'smc_':
                v['name'] = 'smc'

# symbols (SymbolClass of game.swf)
BG, FG, CARDANIM, CARD, BALL, PARTS = 640, 246, 615, 614, 610, 227
CROSS, ARROW, BONUS, TWINKLE, BALLCORE, GRADIENT, SPARK, EGG = 290, 288, 286, 281, 279, 276, 274, 273
GRASS, FLOWER, HEART, RAINBOW = 254, 252, 250, 248
LIGHT, BLOODDROP, GUTS = 14, 12, 8
FREDOKA, COASTER = 291, 648

FONTS = swffont.read_fonts(W + 'game.swf')
ETEXTS = swftext.all_edittexts(W + 'game.swf')


# ---------------------------------------------------------------- frame scripts of the classes (all a stop())
def symbol_classes(path):
    """SymbolClass: {class: character id}"""
    import struct, zlib
    raw = open(path, 'rb').read()
    body = zlib.decompress(raw[8:]) if raw[:3] == b'CWS' else raw[8:]
    nb = body[0] >> 3
    p = (5 + 4 * nb + 7) // 8 + 4
    out = {}
    while p < len(body):
        h = struct.unpack('<H', body[p:p + 2])[0]
        p += 2
        code, ln = h >> 6, h & 63
        if ln == 63:
            ln = struct.unpack('<I', body[p:p + 4])[0]
            p += 4
        d = body[p:p + ln]
        p += ln
        if code == 76:
            n = struct.unpack('<H', d[:2])[0]
            q = 2
            for _ in range(n):
                cid = struct.unpack('<H', d[q:q + 2])[0]
                e = d.index(b'\0', q + 2)
                out[d[q + 2:e].decode()] = cid
                q = e + 1
    return out


CLASSES = symbol_classes(W + 'game.swf')
CUSTOM = {}
for f in glob.glob(os.path.join(W, 'as_game', 'scripts', 'gfx*', '*.as')):
    src = open(f, encoding='utf-8', errors='replace').read()
    m = re.search(r'addFrameScript\(([^)]*)\)', src)
    if not m:
        continue
    cls = os.path.basename(os.path.dirname(f)) + '.' + os.path.splitext(os.path.basename(f))[0]
    sid = CLASSES[cls]
    args = [a.strip() for a in m.group(1).split(',')]
    for i in range(0, len(args), 2):
        fn = args[i + 1].split('.')[-1]
        body = re.search(r'function %s\(\)[^{]*\{([^}]*)\}' % re.escape(fn), src).group(1)
        assert body.strip() == 'stop();', (cls, fn, body)
        CUSTOM[(sid, int(args[i]) + 1)] = [['s']]
print('frame scripts', len(CUSTOM))

E = C.Exporter(G, SRC, '', CUSTOM)
E.clip_res = [0.5]
E.effects = True          # the glow of the `_ball` of the card
E.code_clips = True       # the named children the code drives are clips

# the animals of the League: frames 1 to 21 of gfx.Ball and gfx.Parts (an animal by frame, BallType + 1)
ANIMALS = list(range(1, 22))
E.frames_for = {BALL: ANIMALS, PARTS: ANIMALS}
# the limbs of gfx.Parts: its `smc` on the frames 1 to 4 (ent.Limb: i + 1, i < 4)
for k, v in [kv for fr in G.sprites[PARTS].frames for kv in fr]:
    if k == 'place' and v.get('name') == 'smc' and 'char' in v:
        E.frames_for[v['char']] = [1, 2, 3, 4]
E.code_for = {BALL: ('smc',), PARTS: ('smc',), CARDANIM: ('_smc',), CARD: ('_ball',)}

# the text fields of gfx.Card are written by the code (arkadeo.TextField attached to the clip): their placements kept for
# the game, then taken out of the timeline
FIELDS = {v['name']: v['matrix'] for k, v in G.sprites[CARD].frames[0] if k == 'place' and v.get('name') in ('_title', '_txt')}
G.sprites[CARD].frames[0] = [(k, v) for k, v in G.sprites[CARD].frames[0]
                             if not (k == 'place' and v.get('name') in ('_title', '_txt'))]

# the card darkens while it comes and goes (gfx.CardAnim, frames 6 to 17): a multiplied colour and an added one of at most
# 13 / 255, which would need a white silhouette of every picture of the animals (the `_ball` of the card is any animal):
# the multiplied colour only
for fr in G.sprites[CARDANIM].frames:
    for k, v in fr:
        if k == 'place' and v.get('cx'):
            v['cx'] = dict(v['cx'], add=[0, 0, 0, 0])

meta = {}
names = {}
for sid, n, fr in ((BALL, 'Ball', ANIMALS), (PARTS, 'Parts', ANIMALS), (CARDANIM, 'CardAnim', None),
                   (BONUS, 'Bonus', None), (EGG, 'Egg', None), (SPARK, 'Spark', None), (GRASS, 'GrassParticle', None),
                   (FLOWER, 'FlowerParticle', None), (HEART, 'HeartParticle', None), (RAINBOW, 'RainbowParticle', None),
                   (TWINKLE, 'Twinkle', None), (ARROW, 'Arrow', None), (CROSS, 'Cross', None), (BALLCORE, 'BallCore', None),
                   (GUTS, 'Guts', None), (BLOODDROP, 'BloodDrop', None), (LIGHT, 'LightTriangle', None)):
    names[n] = E.export(sid, n, frames=fr, res=0.5)
meta['clipNames'] = names
print('clips', len(E.clips), 'warnings', E.warnings)


def write_images(name, imgs, pivot=(0, 0)):
    d = os.path.join(SRC, name)
    os.makedirs(d, exist_ok=True)
    for i, im in enumerate(imgs):
        im.save(os.path.join(d, '%d.png' % (i + 1)), optimize=True)
    E.pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]
    E.area[name] = sum(im.width * im.height for im in imgs)


def cmds_of(sid, frame=1, M=R.IDENT):
    out = []
    R.Renderer(G, 1).collect(R.Instance(G, sid, ctrl={sid: frame, '__noactions__': True}), M, R.NOCX, set(), out)
    return out


def draw_at(cmds, x0, y0, w, h, opaque=False):
    """picture of w x h pixels whose pixel (0, 0) is the world point (x0, y0), at 1 px per world unit"""
    rd = R.Renderer(G, 1)
    canvas = np.zeros((h * Z, w * Z, 4), dtype=np.float32)
    if opaque:
        canvas[..., 3] = 1.0
    rd.draw(cmds, canvas, (x0, y0))
    im = Image.fromarray(np.clip(canvas * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa')
    return im.resize((w, h), Image.LANCZOS).convert('RGBA')


# ---------------------------------------------------------------- decor
# Game.initBg: gfx.Bg drawn in a 600 x 460 opaque bitmap (black under it), gfx.Foreground at (0, 460) above the animals
write_images('bg', [draw_at(cmds_of(BG), 0, 0, 600, 460, opaque=True)], (0, 0))
write_images('fg', [draw_at(cmds_of(FG, M=dict(R.IDENT, ty=460.0)), 0, 0, 600, 460)], (0, 0))

# ---------------------------------------------------------------- the colours of the score texts
# fx.Score: gfx.ScoreGradient drawn in a 100 x 10 bitmap (opaque, red under it), getPixel(x, 5), x in 0 ... 100
grad = np.zeros((10 * Z, 100 * Z, 4), dtype=np.float32)
grad[..., 0] = 1.0
grad[..., 3] = 1.0
R.Renderer(G, 1).draw(cmds_of(GRADIENT), grad, (0, 0))
gim = Image.fromarray(np.clip(grad * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBA').resize((100, 10), Image.BOX)
meta['scoreColors'] = [((r << 16) | (g << 8) | b) for r, g, b, _ in (gim.getpixel((x, 5)) for x in range(100))] + [0]

# ---------------------------------------------------------------- texts
CATALOGS = {l: json.load(open(os.path.join(REPO, 'resources', 'lang', l, 'games', 'animoz.json'), encoding='utf-8'))
            for l in ('fr', 'en', 'es')}


def chars_of(suffix):
    s = set(' ')
    for cat in CATALOGS.values():
        for k, v in cat.items():
            if k.endswith(suffix):
                s |= set(v)
    return ''.join(sorted(s))


def font_glyphs(font, size, chars, name, pad=2):
    """white glyphs of `font` at `size` px, the pen on the baseline at the pivot; their FontDef (arkadeo.TextField)"""
    k = size / float(font['em'])
    parts = []
    for c in chars:
        if ord(c) not in font['codes']:
            raise SystemExit('%s: no glyph %r in %s' % (name, c, font['name']))
        im, ox, oy = swffont.render_glyph_index(font, font['codes'].index(ord(c)), size * Z, (255, 255, 255, 255))
        parts.append((im, ox, oy))
    PX = max(ox for _, ox, _ in parts) + pad * Z
    PY = max(oy for _, _, oy in parts) + pad * Z
    gw = int(math.ceil((PX + max(im.width - ox for im, ox, _ in parts) + pad * Z) / Z))
    gh = int(math.ceil((PY + max(im.height - oy for im, _, oy in parts) + pad * Z) / Z))
    imgs = []
    for im, ox, oy in parts:
        big = Image.new('RGBA', (gw * Z, gh * Z), (255, 255, 255, 0))
        big.alpha_composite(im, (int(PX - ox), int(PY - oy)))
        imgs.append(big.resize((gw, gh), Image.LANCZOS))
    write_images(name, imgs, (PX / Z / gw, PY / Z / gh))
    return dict(a=name, size=size, chars=chars, adv=[round(font['advances'][font['codes'].index(ord(c))] * k, 4) for c in chars],
                ascent=round(font['ascent'] * k, 4), descent=round(font['descent'] * k, 4), leading=0)


FRED = FONTS[FREDOKA]
fonts = {}
# fx.Score: Rush.TField.get(color, 22, "coaster"), the digits of the score
fonts['score'] = font_glyphs(FONTS[COASTER], 22.0, '0123456789', 'fScore')
# gfx.Card: _title (Fredoka One 15, centred) and _txt (Fredoka One 12, left, wordWrap), leading 2
fonts['title'] = font_glyphs(FRED, 15.0, chars_of('_NAME'), 'fTitle')
fonts['txt'] = font_glyphs(FRED, 12.0, chars_of('_DESC'), 'fTxt')
card = {}
for nm, cid, key in (('_title', 611, 'title'), ('_txt', 612, 'txt')):
    t = ETEXTS[cid]
    fonts[key]['leading'] = t.get('leading', 0)
    m = FIELDS[nm]
    assert (m['a'], m['b'], m['c'], m['d']) == (1.0, 0.0, 0.0, 1.0), m
    card[key] = dict(x=m['tx'], y=m['ty'], bounds=t['bounds'], color=int(t['color'][1:], 16), align=t.get('align'))
meta['card'] = card
meta['fonts'] = fonts

# ---------------------------------------------------------------- the logo (gfx.Typo of gfx.swf, for the start screen)
# (the League does not show it: game.swf has not kept it, gfx.swf has, with the FFDec export of its shapes)
G2 = R.SWF(W + 'gfx.swf', W + 'shp4_gfx', Z=4)
TYPO = 229
cm = []
R.Renderer(G2, 1).collect(R.Instance(G2, TYPO, ctrl={TYPO: 1, '__noactions__': True}), R.IDENT, R.NOCX, set(), cm)
x0, y0, x1, y1 = R.Renderer(G2, 1).bounds(cm)
lx, ly = int(math.floor(x0)) - 1, int(math.floor(y0)) - 1
lw, lh = int(math.ceil(x1 - x0)) + 3, int(math.ceil(y1 - y0)) + 3
canvas = np.zeros((lh * G2.Z, lw * G2.Z, 4), dtype=np.float32)
R.Renderer(G2, 1).draw(cm, canvas, (lx, ly))
os.makedirs(os.path.join(OUT, 'title'), exist_ok=True)
Image.fromarray(np.clip(canvas * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa').resize((lw, lh), Image.LANCZOS).convert(
    'RGBA').save(os.path.join(OUT, 'title', 'logo.png'))

json.dump(E.clips, open(os.path.join(OUT, 'clips.json'), 'w'), separators=(',', ':'))
json.dump(E.pivots, open(os.path.join(OUT, 'pivots.json'), 'w'), indent=0)
json.dump(meta, open(os.path.join(OUT, 'meta.json'), 'w'), indent=1)
tot = sum(E.area.values())
print('anims %d, area %.2f Mpx' % (len(E.area), tot / 1e6))
for k_, v in sorted(E.area.items(), key=lambda x: -x[1])[:20]:
    print('  %-24s %8d px' % (k_, v))
