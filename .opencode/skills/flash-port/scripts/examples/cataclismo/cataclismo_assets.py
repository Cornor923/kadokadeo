"""Builds the Cataclismo graphics for KadoKadeo from gfx.swf and gfx/background.jpg of the Arkadeo game
(Arkadeo/games/cataclismo).

The pieces are turned by the player at any angle: they, the centre, the serpent and the glyphs are drawn at 2 px per Flash
pixel (4 for the serpent, shown 4 times bigger at the end of a game), the lava and the lights at 1.
  - the pieces of gfx.Item (its children e0 ... e3: one per ring, frames 1-5 the colours, 6 the stone, 12 the empty cell;
    the frames 7-11 and pk0 ... pk3 are the Arkadeo prizes, not in KadoKadeo): one clip per ring, Piece0 ... Piece3,
    frames 1-5, 6 (stone), 7 (empty), the pivot at the centre of the board; `p<ring>W`: their white silhouettes
    (mt.fx.Flash), `p<ring>H`: the inner white glow of the ring under the mouse (GlowFilter(0xFFFFFF, .5, 4, 4, 10, 1,
    true) of Level.update), drawn once instead of 12 filters a frame;
  - gfx.Center: its fixed parts in one picture (`center`), `_bar` (Bar: 20 frames, 2 pictures) and the digits of `_txt`
    (`num`: TightCarve 60 centred in the field) with the red glows of their placements;
  - gfx.Lava: its body (28 copies of a square of 3 pictures: frames 1-6, 7-16, 17-22) blurred, seen through `masque` (10
    frames), in the GlowFilter(0xAA0000) of Level.new: every state drawn, cut in tiles (the equal ones once), the frame of
    the clip Lava being (frame of masque - 1) x 3 + picture of the body;
  - gfx.Serpent (its red eyes with their glow), gfx.Light, gfx.Star: timelines (clipexport.py);
  - gfx.Tip: its panel (frame 1; the second one belongs to the tutorial of the LvUP);
  - the fields of gfx.ScorePointer, gfx.Bonus (Rocks__G, embedded) and gfx.Tip (Arial Bold, a device font: the system one):
    white glyphs at 70 and 32 px, the texts composed by the game with their black outline (ui/Label.hx); "pts", the static
    text of gfx.ScorePointer, as a picture;
  - gfx.TitleLogo for the start screen.
Writes <out>/src (images), <out>/pivots.json, <out>/clips.json and <out>/meta.json.
usage: cataclismo_assets.py <out dir> <background.jpg>      env: ARIAL_BOLD (default C:/Windows/Fonts/arialbd.ttf)
"""
import os, sys, json, shutil, math, hashlib
from concurrent.futures import ThreadPoolExecutor
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', '..', 'tools'))
import numpy as np
from PIL import Image, ImageDraw, ImageFilter, ImageFont
import swfrender as R
import clipexport as C
import swftext
import swffont

# gfx.swf + FFDec exports (sh ../../tools/prepare_game.sh <WebGamesArchives>/Arkadeo/games/cataclismo cataclismo gfx)
W = os.path.join(os.environ.get('KKP_WORK', os.path.expanduser('~/kadokadeo-port')), 'cataclismo', '')
OUT, BACKGROUND = sys.argv[1], sys.argv[2]
SRC = os.path.join(OUT, 'src')
if os.path.isdir(SRC):
    shutil.rmtree(SRC)
os.makedirs(SRC)
ARIAL_BOLD = os.environ.get('ARIAL_BOLD', 'C:/Windows/Fonts/arialbd.ttf')

G = R.SWF(W + 'gfx.swf', W + 'shp4_gfx', Z=4)
G.blur_filter = G.blur_filters = True     # the body of the lava
Z = G.Z

# symbols (SymbolClass of gfx.swf)
ITEM, CENTER, BAR, LAVA, MASQUE, LAVA_BODY, SERPENT, EYE = 152, 89, 82, 33, 27, 31, 57, 50
LIGHT, ECLAT, STAR, TIP, POINTER, POINTER_PTS, BONUS, LOGO = 79, 78, 71, 46, 4, 2, 36, 91
ROCKS, TIGHT = 1, 87

FONTS = swffont.read_fonts(W + 'gfx.swf')
STEXTS = swffont.read_texts(W + 'gfx.swf')
ETEXTS = swftext.all_edittexts(W + 'gfx.swf')

E = C.Exporter(G, SRC, '', {(ECLAT, 50): [['s']]})     # eclat_17: stop() on its last frame
meta = {}


def write_images(name, imgs, pivot=(0, 0)):
    d = os.path.join(SRC, name)
    os.makedirs(d, exist_ok=True)
    for i, im in enumerate(imgs):
        im.save(os.path.join(d, '%d.png' % (i + 1)), optimize=True)
    E.pivots[name] = [round(pivot[0], 6), round(pivot[1], 6)]
    E.area[name] = sum(im.width * im.height for im in imgs)


def cmds_of(sid, frame=1, ctrl=None, M=R.IDENT, hide=()):
    ct = {sid: frame, '__noactions__': True}
    if ctrl:
        ct.update(ctrl)
    out = []
    R.Renderer(G, 1).collect(R.Instance(G, sid, ctrl=ct), M, R.NOCX, set(hide), out)
    return out


def layer_at(cmds, x0, y0, w, h):
    """premultiplied picture at zoom Z of the w x h world units from (x0, y0)"""
    canvas = np.zeros((int(round(h * Z)), int(round(w * Z)), 4), dtype=np.float32)
    R.Renderer(G, 1).draw(cmds, canvas, (x0, y0))
    return canvas


def picture(canvas, res):
    """the picture at `res` px per world unit of a premultiplied layer at zoom Z"""
    im = Image.fromarray(np.clip(canvas * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa')
    return im.resize((im.width * res // Z, im.height * res // Z), Image.BOX).convert('RGBA')


def solid(lay):
    """a layer without the thin see-through lines between two fills that touch each other (FFDec draws every fill with its
    own smooth edges, the Flash player none between them): what is not at the edge of the shape is opaque"""
    a = lay[..., 3]
    im = Image.fromarray(np.where(a < 0.4, 255, 0).astype(np.uint8), 'L')
    ImageDraw.floodfill(im, (0, 0), 128)
    edge = np.asarray(Image.fromarray(np.where(np.asarray(im) == 128, 255, 0).astype(np.uint8), 'L').filter(
        ImageFilter.MaxFilter(7))) > 0
    k = np.where(~edge & (a >= 0.4), 1 / np.maximum(a, 0.4), 1)
    return lay * k[..., None]


def box_of(cmd_lists, pad=2):
    bs = [R.Renderer(G, 1).bounds(c) for c in cmd_lists]
    x0 = math.floor(min(b[0] for b in bs)) - pad
    y0 = math.floor(min(b[1] for b in bs)) - pad
    x1 = math.ceil(max(b[2] for b in bs)) + pad
    y1 = math.ceil(max(b[3] for b in bs)) + pad
    return x0, y0, x1 - x0, y1 - y0


def white(im):
    w = Image.new('RGBA', im.size, (255, 255, 255, 0))
    w.putalpha(im.getchannel('A'))
    return w


def placed(sid, name):
    return [v for k, v in G.sprites[sid].frames[0] if k == 'place' and v.get('name') == name][0]


def matrix_of(v):
    return dict(R.IDENT, **v['matrix'])


# ---------------------------------------------------------------- the pieces
RES = 2
GLOW_IN = dict(blur=4.0, strength=10.0, alpha=0.5)
for ring in range(4):
    v = placed(ITEM, 'e%d' % ring)
    frames = [cmds_of(v['char'], f, M=matrix_of(v)) for f in (1, 2, 3, 4, 5, 6, 12)]
    x0, y0, w, h = box_of(frames)
    imgs, whites, glows = [], [], []
    for cm in frames:
        lay = solid(layer_at(cm, x0, y0, w, h))
        im = picture(lay, RES)
        imgs.append(im)
        whites.append(white(im))
        # the inner glow: the outside of the piece blurred, over the piece only
        a = lay[..., 3]
        g = np.clip((1 - R.box_blur(a, GLOW_IN['blur'] * Z, GLOW_IN['blur'] * Z, 1)) * GLOW_IN['strength'], 0, 1)
        g = g * GLOW_IN['alpha'] * a
        glows.append(picture(np.stack([g] * 4, axis=-1), RES))
    pivot = (-x0 / w, -y0 / h)
    write_images('p%d' % ring, imgs, pivot)
    write_images('p%dW' % ring, whites, pivot)
    write_images('p%dH' % ring, glows, pivot)
    E.clips['Piece%d' % ring] = dict(n=7, r=RES / 2, layers=[dict(k=0, a='p%d' % ring, t=[1, 2, 3, 4, 5, 6, 7])], still=1)

# ---------------------------------------------------------------- the centre
cm = cmds_of(CENTER, 1, hide=('_bar', '_txt'))
x0, y0, w, h = box_of([cm])
write_images('center', [picture(solid(layer_at(cm, x0, y0, w, h)), RES)], (-x0 / w, -y0 / h))


def with_filters(lay, v):
    for f in v.get('filters') or []:
        lay = R.apply_filter(lay, f, Z)
    return lay


bar = placed(CENTER, '_bar')
frames = [cmds_of(BAR, f, M=matrix_of(bar)) for f in (1, 10)]
x0, y0, w, h = box_of(frames, 12)
write_images('bar', [picture(with_filters(layer_at(c, x0, y0, w, h), bar), RES) for c in frames], (-x0 / w, -y0 / h))
E.clips['Bar'] = dict(n=20, r=RES / 2, layers=[dict(k=0, a='bar', t=[1] * 9 + [2] * 11)])


def glyph_layer(font, items, size, rgb, x0, y0, w, h):
    """premultiplied picture at zoom Z of glyphs [(index, pen x, baseline y)]"""
    canvas = Image.new('RGBA', (int(w * Z), int(h * Z)), rgb + (0,))
    for gi, px, py in items:
        im, ox, oy = swffont.render_glyph_index(font, gi, size * Z, rgb + (255,))
        canvas.alpha_composite(im, (int(round((px - x0) * Z - ox)), int(round((py - y0) * Z - oy))))
    a = np.asarray(canvas).astype(np.float32) / 255
    return np.concatenate([a[..., :3] * a[..., 3:4], a[..., 3:4]], axis=-1)


txt = placed(CENTER, '_txt')
fld = ETEXTS[txt['char']]
f = FONTS[TIGHT]
k = fld['height'] / float(f['em'])
bx0, bx1, by0, _ = fld['bounds']
nums = []
x0, y0, w, h = -40, -50, 80, 90
for c in '0123456789':
    gi = f['codes'].index(ord(c))
    pen = txt['matrix']['tx'] + (bx0 + bx1) / 2 - f['advances'][gi] * k / 2
    base = txt['matrix']['ty'] + by0 + 2 + f['ascent'] * k
    lay = glyph_layer(f, [(gi, pen, base)], fld['height'], (255, 0, 0), x0, y0, w, h)
    nums.append(picture(with_filters(lay, txt), RES))
write_images('num', nums, (-x0 / w, -y0 / h))

# ---------------------------------------------------------------- the lava, in tiles
TW, TH, LW, LH = 100, 80, 600, 480
GLOW_LAVA = dict(type='glow', color=(0xAA, 0, 0, 255), blurX=6.0, blurY=6.0, strength=2.0, passes=1, inner=False)
tiles, index, grid = [], {}, {}
# the body and the masks drawn once each: the lava is the body where the mask covers it
blurred = [v for k_, v in G.sprites[LAVA].frames[0] if k_ == 'place' and v.get('filters')][0]
bodies = [R.apply_filter(layer_at(cmds_of(blurred['char'], 1, {LAVA_BODY: bf}), 0, 0, LW, LH), blurred['filters'][0],
                         Z, blur=True) for bf in (1, 7, 17)]
masks = {}


def lava_state(mask, p):
    lay = R.apply_filter(bodies[p] * mask[..., None], GLOW_LAVA, Z)
    return picture(lay, 1)


for m in range(10):
    al = layer_at(cmds_of(MASQUE, m + 1), 0, 0, LW, LH)[..., 3]
    key = hashlib.sha1(al.tobytes()).hexdigest()
    if key not in masks:
        with ThreadPoolExecutor(3) as pool:
            masks[key] = list(pool.map(lambda p: lava_state(al, p), range(3))) if al.any() else [None] * 3
    for p, im in enumerate(masks[key]):
        for ty in range(LH // TH):
            for tx in range(LW // TW):
                col = grid.setdefault((tx, ty), [0] * 30)
                t = im.crop((tx * TW, ty * TH, (tx + 1) * TW, (ty + 1) * TH)) if im is not None else None
                if t is None or t.getchannel('A').getextrema()[1] == 0:
                    continue
                key2 = hashlib.sha1(t.tobytes()).hexdigest()
                if key2 not in index:
                    tiles.append(t)
                    index[key2] = len(tiles)
                col[m * 3 + p] = index[key2]
write_images('lava', tiles)
E.clips['Lava'] = dict(n=30, r=0.5, still=1, layers=[
    dict(k=0, a='lava', t=col, m0=[tx * TW, ty * TH, 1, 1, 0]) for (tx, ty), col in sorted(grid.items()) if any(col)])
print('lava: %d tiles, %d layers' % (len(tiles), len(E.clips['Lava']['layers'])))

# ---------------------------------------------------------------- the serpent: its eyes (sprite 50, 6 frames, a red glow on
# their placements) drawn with their glow, like shapes
for k_, v in [x for fr in G.sprites[SERPENT].frames for x in fr]:
    if k_ == 'place' and v.get('char') == EYE and v.get('filters'):
        glow = [dict(v['filters'][0], blurX=10.0 / v['matrix']['a'], blurY=10.0 / v['matrix']['a'])]
        break
eyes = []
frames = [cmds_of(EYE, i + 1) for i in range(6)]
x0, y0, w, h = box_of(frames, 8)
for c in frames:
    eyes.append(layer_at(c, x0, y0, w, h))
ids = []
for i, lay in enumerate(eyes):
    lay = R.apply_filter(lay, glow[0], Z)
    im = Image.fromarray(np.clip(lay * 255 + 0.5, 0, 255).astype(np.uint8), 'RGBa').convert('RGBA')
    cid = 9000 + i
    G.shapes[cid] = [x0, x0 + w, y0, y0 + h]
    G._shape_cache[cid] = im
    ids.append(cid)
for i, fr in enumerate(G.sprites[EYE].frames):
    G.sprites[EYE].frames[i] = ([('place', dict(depth=1, move=False, char=ids[0], matrix=dict(R.IDENT)))] if i == 0 else
                                [('place', dict(depth=1, move=True, char=ids[i]))])
for fr in G.sprites[SERPENT].frames:
    for k_, v in fr:
        if k_ == 'place' and v.get('char') == EYE:
            v.pop('filters', None)

meta['clipNames'] = {
    'Serpent': E.export(SERPENT, 'Serpent', res=2.0, strategy='cut'),
    'Light': E.export(LIGHT, 'Light', res=0.5),
    'Star': E.export(STAR, 'Star', res=1.0, strategy='flat'),
}
print('clips', len(E.clips), 'warnings', E.warnings)

# ---------------------------------------------------------------- the decor, the panel of the tip, "pts"
# background.jpg is 600 x 459: its edges repeated 3 px around it (the game area is 460 px high, and the board shakes)
bgim = np.asarray(Image.open(BACKGROUND).convert('RGB'))
bgim = Image.fromarray(np.pad(bgim, ((3, 3), (3, 3), (0, 0)), mode='edge')).convert('RGBA')
write_images('bg', [bgim], (3 / bgim.width, 3 / bgim.height))
cm = cmds_of(TIP, 1, hide=('_txt',))
x0, y0, w, h = box_of([cm])
write_images('tip', [picture(layer_at(cm, x0, y0, w, h), RES)], (-x0 / w, -y0 / h))

v = [v for k_, v in G.sprites[POINTER].frames[0] if v['char'] == POINTER_PTS][0]
rec = STEXTS[POINTER_PTS]['records'][0]
x, items = v['matrix']['tx'] + rec['x'], []
for gi, adv in rec['glyphs']:
    items.append((gi, x, v['matrix']['ty'] + rec['y']))
    x += adv
x0, y0, w, h = -4, -26, 60, 36
lay = glyph_layer(FONTS[ROCKS], items, rec['height'], tuple(rec['color'][:3]), x0, y0, w, h)
write_images('pts', [picture(with_filters(lay, v), RES)], (-x0 / w, -y0 / h))

# ---------------------------------------------------------------- glyphs of the texts composed by the game
FONTDEFS = {}


def write_font(name, anim, size, chars, glyphs, advs, ascent, descent, leading, pen):
    """glyphs: pictures of one size, the pen (x, baseline) at `pen`"""
    write_images(anim, glyphs, (pen[0] / glyphs[0].width, pen[1] / glyphs[0].height))
    FONTDEFS[name] = dict(a=anim, size=size, chars=chars, adv=[round(a, 4) for a in advs], ascent=round(ascent, 4),
                          descent=round(descent, 4), leading=leading)


f = FONTS[ROCKS]
SIZE = 70.0
k = SIZE / f['em']
chars = ''.join(chr(c) for c in f['codes'] if 32 <= c < 127)
gl = []
for c in chars:
    im, ox, oy = swffont.render_glyph_index(f, f['codes'].index(ord(c)), SIZE * Z, (255, 255, 255, 255))
    gl.append((im, ox / Z, oy / Z))
PX = math.ceil(max(ox for _, ox, _ in gl)) + 1
PY = math.ceil(max(oy for _, _, oy in gl)) + 1
gw = math.ceil(max(im.width / Z - ox for im, ox, _ in gl)) + PX + 1
gh = math.ceil(max(im.height / Z - oy for im, _, oy in gl)) + PY + 1
imgs = []
for im, ox, oy in gl:
    big = Image.new('RGBA', (gw * Z, gh * Z), (255, 255, 255, 0))
    big.alpha_composite(im, (int(round((PX - ox) * Z)), int(round((PY - oy) * Z))))
    imgs.append(white(big.resize((gw, gh), Image.BOX)))
write_font('rocks', 'fRocks', SIZE, chars, imgs, [f['advances'][f['codes'].index(ord(c))] * k for c in chars],
           f['ascent'] * k, f['descent'] * k, 0, (PX, PY))

# Arial Bold 16 (shown at 2 px per Flash pixel), the letters of the western European languages
ASIZE = 32
chars = ''.join(chr(c) for c in list(range(32, 127)) + list(range(0xA1, 0x100)) if c != 0xAD) + '\u0152\u0153\u2019\u2026'
pil = ImageFont.truetype(ARIAL_BOLD, ASIZE * 8)
asc, desc = pil.getmetrics()[0] / 8, pil.getmetrics()[1] / 8
gw = int(math.ceil(max(pil.getlength(c) for c in chars) / 8)) + 6
gh = int(math.ceil(asc + desc)) + 4
imgs = []
for c in chars:
    big = Image.new('L', (gw * 8, gh * 8), 0)
    ImageDraw.Draw(big).text((3 * 8, (2 + asc) * 8), c, font=pil, fill=255, anchor='ls')
    im = Image.new('RGBA', (gw, gh), (255, 255, 255, 0))
    im.putalpha(big.resize((gw, gh), Image.BOX))
    imgs.append(im)
write_font('arial', 'fArial', ASIZE, chars, imgs, [pil.getlength(c) / 8 for c in chars], asc, desc,
           ETEXTS[placed(TIP, '_txt')['char']]['leading'] * 2, (3, 2 + asc))
meta['fonts'] = FONTDEFS


# ---------------------------------------------------------------- where the texts go: x of the edge (or the middle) of the text,
# y of the top of its first line, in the symbol
def field(sid, name):
    v = placed(sid, name)
    t = ETEXTS[v['char']]
    x0, x1, y0, _ = t['bounds']
    tx, ty = v['matrix']['tx'], v['matrix']['ty']
    x = {'left': tx + x0 + 2, 'right': tx + x1 - 2, 'center': tx + (x0 + x1) / 2}[t['align']]
    return dict(x=round(x, 3), y=round(ty + y0 + 2, 3), w=round(x1 - x0 - 4, 3), size=t['height'], color=int(t['color'][1:], 16))


meta['fields'] = {'POINTER': field(POINTER, '_txt'), 'BONUS1': field(BONUS, '_txt1'), 'BONUS2': field(BONUS, '_txt2'),
                  'TIP': field(TIP, '_txt')}

# ---------------------------------------------------------------- the logo (start screen)
cm = cmds_of(LOGO, 1)
x0, y0, w, h = box_of([cm])
os.makedirs(os.path.join(OUT, 'title'), exist_ok=True)
picture(layer_at(cm, x0, y0, w, h), 2).save(os.path.join(OUT, 'title', 'logo.png'))

json.dump(E.clips, open(os.path.join(OUT, 'clips.json'), 'w'), separators=(',', ':'))
json.dump(E.pivots, open(os.path.join(OUT, 'pivots.json'), 'w'), indent=0)
json.dump(meta, open(os.path.join(OUT, 'meta.json'), 'w'), indent=1)
print('anims %d, area %.2f Mpx' % (len(E.area), sum(E.area.values()) / 1e6))
for k_, v in sorted(E.area.items(), key=lambda x: -x[1])[:24]:
    print('  %-24s %8d px' % (k_, v))
