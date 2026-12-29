"""기존 작품의 그림 같은 첫 화면을 대신할 실사 장면: python scenes.py name=ribbon|coast|valley"""
from kit import *
N = ARG['name']; random.seed(4)
def terrain(name, size, m, cuts, f, loc=(0, 0, 0)):
    o = plane(name, *size, m, loc, cuts=cuts); P = np.array([v.co[:] for v in o.data.vertices])
    for p in P: p[2] = f(p[0] + loc[0], p[1] + loc[1])
    o.data.vertices.foreach_set('co', P.astype(np.float32).ravel()); o.data.update(); o.data.polygons.foreach_set('use_smooth', [True] * len(o.data.polygons)); return o
fbm = lambda x, y, s=0, o=6: sum(noise.noise(Vector((x * 2 ** i, y * 2 ** i, s + i * 7))) / 2 ** i for i in range(o))
ridge = lambda x, y, s=0, o=7: sum((1 - abs(noise.noise(Vector((x * 2 ** i, y * 2 ** i, s + i * 5)))) * 2) / 2 ** i for i in range(o))
def sky(el, rot, power):
    W = bpy.context.scene.world.node_tree; k = W.nodes.new('ShaderNodeTexSky')
    for t in ('MULTIPLE_SCATTERING', 'NISHITA'):
        try: k.sky_type = t; break
        except TypeError: pass
    k.sun_elevation = math.radians(el); k.sun_rotation = math.radians(rot); k.sun_size = math.radians(1.2); W.links.new(k.outputs[0], W.nodes['Background'].inputs[0]); W.nodes['Background'].inputs[1].default_value = power
def rock(name, scale, **k):
    m = scan('aerial_grass_rock', scale, box=True, coord='Object', **k); return m
if N == 'ribbon':   # 커브웍스: 어두운 스튜디오에서 천천히 도는 금속 띠
    s = setup(1600, 1000, 80, None, .0, bounces=10); s.world.node_tree.nodes['Background'].inputs[1].default_value = 0
    steel = mat('steel', (.62, .6, .6), .16, 1, Anisotropic=.6); bump(steel, .02, 160, 3, .004)
    n = 420; V = []; F = []; w = 26
    for i in range(n):
        a = 2 * math.pi * i / n; c = Vector((1.55 * math.sin(a) + .5 * math.sin(2 * a), .55 * math.cos(3 * a), 1.0 * math.cos(a) - .55 * math.cos(2 * a))); d = Vector((1.55 * math.cos(a) + math.cos(2 * a), -1.65 * math.sin(3 * a), -math.sin(a) + 1.1 * math.sin(2 * a))).normalized(); u = d.cross(Vector((.2, 1, .3))).normalized(); q = d.cross(u); tw = a * 1.0 + .7 * math.sin(2 * a); r = u * math.cos(tw) + q * math.sin(tw); h = d.cross(r)
        for j in range(w): k = j / (w - 1) - .5; V.append(tuple(c + r * k * .92 + h * (.12 - k * k * .5)))
    for i in range(n):
        i2 = (i + 1) % n
        for j in range(w - 1):
            if i2: F.append((i * w + j, i * w + j + 1, i2 * w + j + 1, i2 * w + j))
            else: F.append((i * w + j, i * w + j + 1, j + 1, j))
    o = mesh('ribbon', V, F, steel); so = o.modifiers.new('t', 'SOLIDIFY'); so.thickness = .03; so.offset = 0; be = o.modifiers.new('b', 'BEVEL'); be.width = .008; be.segments = 3; be.limit_method = 'ANGLE'
    fl = mat('fl', (.012, .012, .014), .28); plane('f', 40, 40, fl, (0, 0, -2.0))
    area((-4, -1.5, 3.5), (0, 0, 0), (.7, 5), 420, (1, .95, .9), shape=1); area((4.5, 1, 2), (0, 0, 0), (.5, 5), 330, (1, .62, .36), shape=1); area((0, 4, 3.5), (0, 0, 0), (5, .6), 420, (.75, .85, 1), shape=1); area((0, -4, -1), (0, 0, 0), (4, .4), 60, shape=1)
    def pose(k, t): o.rotation_euler = (.15 * math.sin(2 * math.pi * k / 90), 0, 2 * math.pi * k / 90); camera((0, -8.4, .7), (0, 0, -.12), 46, 4, (0, -.7, 0))
    frames('ribbon', 90, pose)
V2 = ARG.get('v') == '2'   # 서윤과 도현 본문에 쓰는 다른 각도의 바다
if N == 'coast':   # 연서: 해 질 무렵 제주 바다. 세로 한 장
    s = setup(1200, 1800, 200, None, 1, bounces=6, exposure=.25); sky(*((15, -62, .2) if V2 else (8, -34, .26))); s.cycles.use_denoising = True
    sea = mat('sea', (.012, .075, .085), .08); t = node(sea, 'TexCoord'); nz = node(sea, 'TexNoise'); nz.inputs['Scale'].default_value = .35; nz.inputs['Detail'].default_value = 7; b = node(sea, 'Bump'); b.inputs['Strength'].default_value = .85; b.inputs['Distance'].default_value = .8; link(sea, t.outputs['Object'], nz.inputs['Vector']); link(sea, nz.outputs[0], b.inputs['Height']); link(sea, b.outputs[0], bsdf(sea).inputs['Normal']); plane('sea', 20000, 20000, sea, (0, 0, 0))
    isle = mat('isle', (.05, .075, .06), .95); V2 or terrain('isle', (900, 700), isle, 200, lambda x, y: max(-5, 88 * math.exp(-((x + 40) / 95) ** 2 - ((y - 1500) / 120) ** 2) - 10 * math.exp(-((x + 40) / 26) ** 2 - ((y - 1490) / 60) ** 2) + 26 * math.exp(-((x - 20) / 250) ** 2 - ((y - 1500) / 170) ** 2) + fbm(x * .02, y * .02) * 6 - 6), (0, 1500, 0))
    rk = rock('rk', .3, value=.42, sat=.25)
    def cliff(x, y): return 5.4 - .32 * max(0, y - 6) - .26 * (max(0, 3 - x) if V2 else max(0, x + 9)) - .9 + ridge(x * .16, y * .16, 21 if V2 else 3) * 1.9 - 1.6 + fbm(x * .9, y * .9, 8, 4) * .35
    terrain('cliff', (44, 60), rk, 420, cliff, (-6, 22, 0))
    gr = variants('grass_medium_01'); c0 = Vector((0, -3, 8.2))
    for _ in range(1500):
        x, y = random.uniform(-16, 6), random.uniform(3, 22); z = cliff(x, y)
        if z > 2.4: place(random.choice(gr), (x, y, z - .05), (0, 0, random.uniform(0, 6)), random.uniform(.8, 1.7))
    frames('coast2' if V2 else 'coast', 1, lambda k, t: camera(tuple(c0), (0, 60, 5.2), 40, 9, (0, 14, 5)))
if N == 'valley':   # 궤도: 붉은 협곡에 선 돌 고리
    s = setup(1600, 1000, 160, None, 1, bounces=6, exposure=.15); sky(11, 222, .17)
    sand = rock('sand', .09, value=.62, sat=.55, tint=(1, .52, .3)); far = rock('far', .02, value=.6, sat=.5, tint=(1, .5, .3))
    base = lambda x, y: fbm(x * .035, y * .035, 2) * 1.6 + max(0, abs(x + 4) - 13) * .32 * (1 + .6 * fbm(x * .05, y * .05, 9)) + fbm(x * .5, y * .5, 4, 5) * .22
    terrain('ground', (120, 110), sand, 460, lambda x, y: base(x, y), (0, 40, 0))
    def mesa(x, y): h = ridge(x * .0042, y * .0042, 5) * 26 - 12 + 6 * fbm(x * .02, y * .02, 1); h = h * smooth(y, 175, 300) - 4 * (1 - smooth(y, 175, 300)); return (np.floor(h / 9) * 9 + 9 * min(1, ((h / 9) % 1) * 2.6)) if h > 0 else h * .3 - 2
    terrain('mesa', (1500, 900), far, 420, mesa, (0, 620, 0)); plane('flat', 4000, 4000, far, (0, 0, -1.2))
    # 돌 고리: 큰 바위 조각을 이어 붙이고 틈에서 빛이 샌다
    R = 5.2; cx, cy, cz = 5.2, 21, 4.9; st = rock('stone', .35, value=.55, sat=.5, tint=(1, .6, .42))
    for ring, (rr, nn, th) in enumerate(((R, 26, .95), (R * 1.0, 26, .55))):
        for i in range(nn):
            a = 2 * math.pi * (i + ring * .5) / nn
            if ring == 0 and i in (6, 7): continue   # 부서진 자리
            bpy.ops.mesh.primitive_cube_add(size=1); o = bpy.context.object; sd = o.modifiers.new('s', 'SUBSURF'); sd.subdivision_type = 'SIMPLE'; sd.levels = sd.render_levels = 5; o.scale = (th * random.uniform(.9, 1.25), 1.7 * (1.1 if ring == 0 else .8), 2 * math.pi * rr / nn * (.9 if ring == 0 else 1.02)); bpy.ops.object.transform_apply(location=False, rotation=False, scale=True); bpy.ops.object.modifier_apply(modifier='s')
            P = np.array([v.co[:] for v in o.data.vertices]); q = np.array([noise.noise_vector(Vector(p) * .9 + Vector((i * 3, ring * 9, 0))) * .2 + noise.noise_vector(Vector(p) * 3.3 + Vector((i, 0, 5))) * .075 + noise.noise_vector(Vector(p) * 9 + Vector((i, 0, 5))) * .025 for p in P]); L = np.abs(P) / np.abs(P).max(0); P = P * (1 - .07 * (L ** 8).sum(1, keepdims=True).clip(1, 3) + .07) + q; o.data.vertices.foreach_set('co', P.astype(np.float32).ravel()); o.data.update(); o.data.materials.append(st); o.rotation_euler = (0, -a, 0); o.location = (cx + rr * math.cos(a), cy + random.uniform(-.12, .12), cz + rr * math.sin(a))
    for _ in range(170):
        x, y = random.uniform(-18, 20), random.uniform(3, 34); r = random.expovariate(3.2) + .08; bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=4, radius=r, location=(x, y, base(x, y) + r * .2)); o = bpy.context.object
        P = np.array([v.co[:] for v in o.data.vertices]); P = P * np.array([1 + .55 * noise.noise(Vector(p) / r * .9 + Vector((x, y, 0))) + .16 * noise.noise(Vector(p) / r * 3 + Vector((x, y, 0))) for p in P])[:, None] * (1, .8, .62); o.data.vertices.foreach_set('co', P.astype(np.float32).ravel()); o.data.update(); o.data.materials.append(st)
    frames('valley', 1, lambda k, t: camera((-1.5, -7, 2.6), (1.6, 20, 4.9), 34, 8, (4, 20, 4)))
if N == 'panel':   # 해온에너지: 태양광 모듈 정면. 셀·은선·유리·알루미늄 틀
    s = setup(1000, 1500, 120, 'studio_small_09', .35, 1.2, bounces=6); cell = mat('cell', (.008, .018, .055), .22, Coat_Weight=1, Coat_Roughness=.02); nz = node(cell, 'TexNoise'); nz.inputs['Scale'].default_value = 1.7; nz.inputs['Detail'].default_value = 3; rp = node(cell, 'ValToRGB'); rp.color_ramp.elements[0].color = (.005, .012, .04, 1); rp.color_ramp.elements[1].color = (.014, .035, .10, 1); link(cell, nz.outputs[0], rp.inputs[0]); link(cell, rp.outputs[0], bsdf(cell).inputs['Base Color'])
    back = mat('back', (.55, .57, .58), .5, Coat_Weight=1, Coat_Roughness=.03); silver = mat('silver', (.75, .75, .76), .3, 1); alu = mat('alu', (.6, .61, .62), .28, 1); W, H = 2.0, 3.0; plane('b', W, H, back)
    for i in range(6):
        for j in range(18):
            cw, ch = 1.9 / 6, 2.88 / 18; x, y = -.95 + cw * (i + .5), -1.44 + ch * (j + .5) + (.012 if j > 8 else -.012); box('c', (cw - .008, ch - .006, .004), (x, y, .003), cell, 0)
    for i in range(6):
        for k in range(9): x = -.95 + 1.9 / 6 * (i + (k + .5) / 9); box('w', (.0022, 2.88, .002), (x, 0, .0062), silver, 0)
    for x in (-1, 1): box('f', (.045, 3.04, .06), (x, 0, .02), alu, .006, 3)
    for y in (-1.5, 1.5): box('f', (2.04, .045, .06), (0, y, .02), alu, .006, 3)
    area((-2.6, 2.4, 4.6), (0, 0, 0), (1.2, 4), 130, (1, .96, .9), shape=1); area((3, -3, 4), (0, 0, 0), 2, 50)
    def pose(k, t): c = camera((0, 0, 9), (0, 0, 0), 50); c.data.type = 'ORTHO'; c.data.ortho_scale = 3.06
    frames('panel', 1, pose)
if N == 'silk':   # 파동 디자인: 소리처럼 밀려오는 붉은 비단
    s = setup(1280, 960, 80, None, .02, bounces=6); L = 96; silk = mat('silk', (.42, .010, .018), .47, Sheen_Weight=.35, Anisotropic=.85, Specular_IOR_Level=.55); bump(silk, .3, 420, 2, .0022); o = plane('silk', 13, 12, silk, cuts=640); P = np.array([v.co[:] for v in o.data.vertices]); x, y = P[:, 0], P[:, 1]
    area((-4.5, 3, 2.6), (0, 0, 0), (1, 6), 520, (1, .93, .86), shape=1); area((4, -3.4, 3.4), (0, 0, 0), 1.6, 90, (1, .8, .7)); w2 = np.array([noise.noise(Vector((a * .5, b * .35, 2))) for a, b in zip(x, y)]); w3 = np.array([noise.noise(Vector((a * 1.1 + 5, b * .8, 6))) for a, b in zip(x, y)])
    def pose(k, t):
        q = 2 * math.pi * k / L; u = x * .8 + y * .55 + w2 * 1.7; h = .34 * np.sin(u * 2.2 - q) + .15 * np.sin(u * 4.6 - 2 * q + w3 * 2.4) + .055 * np.sin(u * 9.5 - 3 * q + w2 * 7) + .02 * np.sin(u * 21 - 4 * q + w3 * 11) * (.5 + .5 * np.sin(y * 1.7 + w2 * 5)); h *= .55 + .45 * np.sin(y * .7 - x * .3 + 1 + .4 * np.sin(q)); R = P.copy(); R[:, 2] = h; R[:, 0] += .08 * np.cos(u * 2.2 - q); o.data.vertices.foreach_set('co', R.astype(np.float32).ravel()); o.data.update(); o.data.polygons.foreach_set('use_smooth', [True] * len(o.data.polygons)); camera((.4, -3.6, 3.4), (0, .1, 0), 50, 4, (0, -.2, .2))
    frames('silk', L, pose)
