"""궤도 네트워크 앱 다섯 개의 정물 사진: python tiles.py name=note|draft|archive|radio|block"""
from kit import *
N = ARG['name']; random.seed(7); R = random.uniform
def table(name, scale=.4, **k): plane('t', 30, 30, scan(name, scale, **k))
def window(power=520, color=(1, .9, .76)):   # 왼쪽 창에서 낮게 드는 빛 + 약한 되비침
    area((-5.5, 2.6, 3.6), (0, 0, .2), (1.6, 2.6), power, color, shape=1); area((5, -3, 4), (0, 0, 0), 3, 60, (.8, .9, 1))
def sheet(w, h, loc, turn, m, curl=.0, seed=0):   # 끝이 살짝 들린 종이 한 장
    o = plane('p', w, h, m, (0, 0, 0), cuts=40); P = np.array([v.co[:] for v in o.data.vertices])
    for p in P: u, v = p[0] / w + .5, p[1] / h + .5; p[2] = curl * max(0, u + v * .7 - 1.05) ** 2 + .006 * noise.noise(Vector((u * 2, v * 2, seed)))
    o.data.vertices.foreach_set('co', P.astype(np.float32).ravel()); o.data.update(); o.data.polygons.foreach_set('use_smooth', [True] * len(o.data.polygons)); o.location = loc; o.rotation_euler[2] = turn; return o
def fit(o):   # 사진 한 장이 면 전체에 한 번만 차도록 좌표를 맞춘다
    P = [o.data.vertices[l.vertex_index].co for l in o.data.loops]; x = [p.x for p in P]; y = [p.y for p in P]; W, H = max(x) - min(x), max(y) - min(y)
    for l, p in zip((o.data.uv_layers.active or o.data.uv_layers.new()).data, P): l.uv = ((p.x - min(x)) / W, (p.y - min(y)) / H)
def rod(name, r, L, m, loc, turn, seg=48, tip=None):
    o = lathe(name, [(0, 0), (r, 0), (r, L), (0, L)] if not tip else [(0, 0), (tip * .12, .02), (r, .34), (r, L), (0, L)], m, seg); o.rotation_euler = (math.pi / 2, 0, turn); o.location = loc; return o
s = setup(1600, 1000, 110, 'photo_studio_loft_hall' if N == 'radio' else 'white_home_studio', .22, 1.1, bounces=8)
paper = mat('paper', (.86, .83, .76), .85, Sheen_Weight=.1); bump(paper, .12, 90, 4, .003)
if N == 'note':   # 겹겹이 쌓은 색지
    table('oak_veneer_01', .35, value=.62, coord='UV'); window()
    C = [(.86, .83, .76), (.80, .42, .20), (.86, .83, .76), (.10, .23, .22), (.86, .66, .26), (.86, .83, .76), (.62, .16, .10)]
    for i in range(34):
        m = mat('c', C[i % 7] if i > 20 else tuple(x * R(.93, 1.04) for x in C[0]), .86); bump(m, .15, 90, 4, .003); sheet(2.5, 3.3, (R(-.05, .05) + (i > 26) * (i - 26) * .085, R(-.04, .04) - (i > 26) * (i - 26) * .05, .012 + i * .0135), .32 + R(-.02, .02) - (i > 26) * (i - 26) * .055, m, .26 if i == 33 else .03, i)
    brass = mat('brass', (.75, .52, .24), .24, 1); rod('pen', .062, 1.9, mat('pen', (.015, .016, .02), .2, Coat_Weight=1), (-1.62, -.75, .062), -.35); rod('ring', .066, .12, brass, (-1.41, -.19, .062), -.35)
    camera((.5, -5.2, 4.5), (.1, .0, .25), 52, 5, (.2, -.6, .5))
if N == 'draft':   # 제도지와 연필
    table('dark_wood', .3, value=.5); window(560)
    line = mat('line', (.06, .10, .22), .8); sheet(5, 3.4, (.1, .1, .01), .12, paper, .02, 3)
    L = bpy.data.objects.new('g', None); bpy.context.collection.objects.link(L); L.location = (.1, .1, .024); L.rotation_euler[2] = .12
    def stroke(x, y, w, h, a=0): o = box('l', (w, h, .0012), (x, y, 0), line); o.rotation_euler[2] = a; o.parent = L
    for x, y, w, h in ((-.6, .3, 2.2, 1.5), (-.6, .3, 2.05, 1.35), (1.2, .55, .9, 1.0), (1.2, -.45, .9, .6)):
        for q in (-1, 1): stroke(x, y + q * h / 2, w, .009); stroke(x + q * w / 2, y, .009, h)
    stroke(-.6, .3, 2.45, .006, math.atan2(1.35, 2.05)); stroke(-.6, .3, 2.45, .006, -math.atan2(1.35, 2.05))
    for i in range(7): stroke(-.9 + R(-.03, .03), -.75 - i * .09, 1.3 - .5 * (i % 3 == 2), .005)
    wood = mat('w', (.62, .40, .20), .6); lac = mat('lac', (.62, .10, .04), .28, Coat_Weight=1); p = rod('pencil', .055, 2.1, lac, (1.0, -.55, .085), -2.3, 6, .055); c = rod('tip', .0555, .34, wood, (1.0, -.55, .085), -2.3, 48, .055)
    st = mat('st', (.72, .72, .73), .3, 1, Anisotropic=.6); bump(st, .04, 200, 2, .002); r = box('ruler', (3.6, .34, .02), (-.5, -1.35, .03), st, .006); r.rotation_euler[2] = .05
    for i in range(70): o = box('k', (.005, .13 if i % 5 == 0 else .07, .001), (-1.75 + i * .05, .1 - (0 if i % 5 == 0 else -.03), .0106), line); o.parent = r
    camera((.7, -4.6, 3.9), (.15, -.1, 0), 50, 4.5, (.5, -.6, .05))
if N == 'archive':   # 라이트 박스 위의 슬라이드 필름
    table('concrete_floor_02', .3, value=.35); glow = mat('glow', (1, .96, .9), .5, Emission_Color=(1, .95, .87, 1), Emission_Strength=1.6); box('lb', (6.4, 4.4, .3), (0, .2, .1), mat('rim', (.02, .02, .022), .4), .05); box('gl', (6.0, 4.0, .02), (0, .2, .255), glow, .01)
    import glob
    pics = [p for p in sorted(glob.glob(f'{A}/*/diff.jpg')) if any(k in p for k in ('coast_sand', 'aerial_grass', 'white_sandstone', 'dark_wood', 'grass_path', 'slate', 'brushed'))]; mine = [p for q in ('valley/000', 'coast/000', 'coast2/000', 'house/030', 'house/078', 'house/108', 'letter/109', 'cup-latte/020', 'soda-pome/000', 'soda-lime/000', 'ribbon/030') if os.path.exists(p := f'{HERE}/out/{q}.png')]; pics = mine if len(mine) > 7 else pics; card = mat('card', (.82, .80, .75), .8); bump(card, .1, 70, 3, .003); k = 0
    for j in range(3):
        for i in range(5):
            g = bpy.data.objects.new('g', None); bpy.context.collection.objects.link(g); g.location = (-2.3 + i * 1.15 + R(-.05, .05), -1.05 + j * 1.22 + R(-.05, .05), .29); g.rotation_euler = (0, 0, R(-.09, .09)); W = .5; I = .33; H = .23
            for a, b, c, d in ((-(W + I) / 2, 0, W - I, 1.0), ((W + I) / 2, 0, W - I, 1.0), (0, (W + H) / 2, I * 2, W - H), (0, -(W + H) / 2, I * 2, W - H)): o = box('m', (c, d, .035), (a, b, 0), card, .004); o.parent = g
            m = mat('film', (.5, .5, .5), .12); t = node(m, 'TexImage'); t.image = bpy.data.images.load(pics[k % len(pics)], check_existing=True); hs = node(m, 'HueSaturation'); hs.inputs['Hue'].default_value = .5; hs.inputs['Saturation'].default_value = 1.1 if mine else 1.7; hs.inputs['Value'].default_value = 1.1; link(m, t.outputs[0], hs.inputs['Color']); link(m, hs.outputs[0], bsdf(m).inputs['Emission Color']); bsdf(m).inputs['Emission Strength'].default_value = .9; f = plane('f', .66, .46, m, (0, 0, .004)); fit(f); f.parent = g; k += 1
    glass = mat('gl', (1, 1, 1), 0, 0, Transmission_Weight=1, IOR=1.5); blk = mat('blk', (.012, .012, .014), .3, Coat_Weight=1); lathe('loupe', [(.44, 0), (.5, 0), (.5, .62), (.62, .7), (.62, 1.0), (.5, 1.04), (.46, 1.0), (.46, .1), (.44, 0)], blk).location = (1.25, -.35, .31); lathe('len', [(0, .82), (.3, .8), (.455, .72), (.455, .7), (.3, .62), (0, .6)], glass).location = (1.25, -.35, .31)
    area((-5, 3, 4), (0, 0, 0), 2, 110, (.85, .92, 1)); camera((.9, -5.2, 4.6), (.25, 0, .2), 54, 4.5, (.9, -.5, .4))
if N == 'radio':   # 돌아가는 음반과 바늘
    table('dark_wood', .3, value=.4); window(620, (1, .84, .66))
    box('deck', (6.6, 5.2, .5), (.5, .2, .25), scan('oak_veneer_01', .5, box=True, coord='Object', value=.55), .06, 5); alu = mat('alu', (.7, .7, .7), .25, 1); lathe('plat', [(0, .5), (2.24, .5), (2.28, .54), (2.28, .66), (2.24, .7), (0, .7)], alu, 256)
    pts = [(0, .705), (.72, .705)]; r = .76; vin = mat('vin', (.006, .006, .007), .22, Specular_IOR_Level=.7, Coat_Weight=.4)
    while r < 2.1: pts += [(r, .722), (r + .0045, .717)]; r += .009 if int(r * 10) % 5 else .0095
    lathe('rec', pts + [(2.12, .724), (2.15, .715), (2.15, .7), (0, .7)], vin, 360); lab = mat('lab', (.70, .19, .07), .7); bump(lab, .1, 80, 3, .002); lathe('lab', [(0, .7255), (.7, .7255), (.72, .715)], lab, 128); lathe('r2', [(.52, .7262), (.54, .7262)], mat('cream', (.88, .8, .64), .7), 128); lathe('pin', [(0, .95), (.03, .94), (.045, .9), (.045, .7)], alu, 48)
    lathe('base', [(0, .5), (.42, .5), (.42, .6), (.36, .66), (.36, .86), (.2, .9), (.2, 1.12), (0, 1.14)], alu, 96).location = (3.0, 1.75, 0)
    P = [Vector(p) for p in spline([(3.0, 1.75, 1.05), (3.0, .9, 1.04), (2.85, .0, 1.0), (2.3, -.72, .93), (1.68, -1.02, .86)], 16)]; V = []; F = []
    for i, p in enumerate(P):
        d = (P[min(i + 1, len(P) - 1)] - P[max(i - 1, 0)]).normalized(); u = d.cross(Vector((0, 0, 1))).normalized(); q = u.cross(d)
        for a in range(20): V.append(p + (u * math.cos(a * math.pi / 10) + q * math.sin(a * math.pi / 10)) * .038)
    F = [(i * 20 + a, i * 20 + (a + 1) % 20, (i + 1) * 20 + (a + 1) % 20, (i + 1) * 20 + a) for i in range(len(P) - 1) for a in range(20)]; mesh('arm', V, F, alu); h = box('head', (.42, .2, .09), (1.55, -1.07, .83), mat('hd', (.012, .012, .014), .3, Coat_Weight=1), .02); h.rotation_euler[2] = .35; box('car', (.2, .13, .09), (1.5, -1.09, .765), mat('cr', (.6, .1, .05), .35), .01).rotation_euler[2] = .35
    camera((1.9, -5.0, 2.7), (.75, -.15, .6), 50, 3.2, (1.5, -1.0, .75))
if N == 'block':   # 빛 받는 석고 블록과 놋쇠 공
    sweep(m=mat('bg', (.36, .27, .20), .9)); window(700, (1, .87, .7)); pl = scan('white_plaster_02', .5, box=True, coord='Object', value=1.15, sat=.5); st = scan('brushed_concrete', .5, box=True, coord='Object', value=.7, sat=.6); wd = scan('oak_veneer_01', .6, box=True, coord='Object', value=.7)
    box('a', (2.2, 1.6, .7), (-.2, .3, .35), pl, .025); b = box('b', (1.3, 1.1, .55), (.05, .35, .975), st, .02); b.rotation_euler[2] = .28; c = box('c', (.45, 1.5, 1.5), (1.35, .55, .75), wd, .02); c.rotation_euler[2] = -.16; lathe('cy', [(0, 0), (.42, 0), (.44, .02), (.44, 1.38), (.42, 1.4), (0, 1.4)], pl, 128).location = (-1.75, .75, 0)
    br = mat('brass', (.78, .54, .25), .13, 1); lathe('ball', [(.32 * math.sin(a), .32 - .32 * math.cos(a)) for a in np.linspace(0, math.pi, 60)], br, 128).location = (.0, .3, 1.25); lathe('b2', [(.2 * math.sin(a), .2 - .2 * math.cos(a)) for a in np.linspace(0, math.pi, 50)], pl, 96).location = (.75, -.85, 0); camera((.3, -7, 2.5), (-.05, .3, .78), 62, 5, (0, -.2, 1.2))
frames(N, 1, lambda k, t: None)
