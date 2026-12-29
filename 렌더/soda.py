from kit import *
KEY = ARG.get('flavor', 'lemon'); FR = {'lemon': ('lemon', (.93, .56, .02)), 'pome': ('food_pomegranate_01', (.50, .012, .03)), 'lime': ('food_lime_01', (.10, .27, .02))}[KEY]
s = setup(1600, 1000, 90, 'studio_small_09', .3, 1.2, bounces=14); random.seed(4)
bg = bump(mat('paper', FR[1], .62), .05, 400, 3); sweep(m=bg, y=4.4, bend=2.4)

# 캔: 330mL 실제 비율 (1 = 10cm)
R = .331; body = [(.05, .05), (.17, .045), (.225, .02), (.242, 0), (.255, .004), (.27, .03), (.3, .075), (.322, .11)] + [(R, z) for z in np.linspace(.15, 1.06, 40)] + [(.328, 1.085), (.315, 1.12), (.295, 1.155), (.276, 1.185), (.268, 1.2), (.268, 1.212), (.283, 1.222), (.289, 1.232), (.284, 1.242), (.274, 1.24), (.266, 1.226), (.262, 1.19), (.252, 1.18), (.24, 1.19), (.02, 1.192), (0, 1.192)]
alu = mat('alu', (.86, .87, .88), .2, 1); can = lathe('can', body, alu, 256)
lab = mat('label', (.9, .9, .9), .24, 1, Coat_Weight=.8, Coat_Roughness=.06); g = tex(lab, f'{A}/label-{KEY}.png'); uv = node(lab, 'TexCoord'); sep = node(lab, 'SeparateXYZ'); link(lab, uv.outputs['Object'], sep.inputs[0])
ang = node(lab, 'Math', operation='ARCTAN2'); link(lab, sep.outputs[1], ang.inputs[0]); link(lab, sep.outputs[0], ang.inputs[1]); fr = node(lab, 'MapRange'); fr.inputs[1].default_value = -math.pi; fr.inputs[2].default_value = math.pi; link(lab, ang.outputs[0], fr.inputs[0])
zz = node(lab, 'MapRange'); zz.inputs[1].default_value = .1; zz.inputs[2].default_value = 1.1; link(lab, sep.outputs[2], zz.inputs[0]); cmb = node(lab, 'CombineXYZ'); link(lab, fr.outputs[0], cmb.inputs[0]); link(lab, zz.outputs[0], cmb.inputs[1]); link(lab, cmb.outputs[0], g.inputs[0])
mx = node(lab, 'Mix', data_type='RGBA'); link(lab, g.outputs[1], mx.inputs[0]); mx.inputs[6].default_value = (.93, .93, .94, 1); link(lab, g.outputs[0], mx.inputs[7]); link(lab, mx.outputs[2], bsdf(lab).inputs['Base Color'])
mt = node(lab, 'MapRange'); mt.inputs[3].default_value = 1; mt.inputs[4].default_value = .45; link(lab, g.outputs[1], mt.inputs[0]); link(lab, mt.outputs[0], bsdf(lab).inputs['Metallic'])
can.data.materials.append(lab)
for p in can.data.polygons:
    if .1 < p.center.z < 1.1: p.material_index = 1
def tube(pts, r, m, cyc=True):
    c = bpy.data.curves.new('t', 'CURVE'); c.dimensions = '3D'; c.bevel_depth = r; c.bevel_resolution = 6; sp = c.splines.new('POLY'); sp.points.add(len(pts) - 1); sp.use_cyclic_u = cyc
    for q, p in zip(sp.points, pts): q.co = (*p, 1)
    o = bpy.data.objects.new('t', c); bpy.context.collection.objects.link(o); c.materials.append(m); return o
el = lambda cx, a, b, z: [(cx + a * math.cos(t), b * math.sin(t), z) for t in np.linspace(0, 2 * math.pi, 48, False)]
top = [tube(el(.02, .13, .075, 1.212), .011, alu), tube(el(-.05, .042, .046, 1.212), .012, alu), tube(el(.13, .085, .1, 1.193), .004, alu), lathe('rivet', [(0, 1.225), (.02, 1.224), (.03, 1.215), (.032, 1.19)], alu, 32)]
plate = mesh('tab', [(x, y, 1.213) for x, y, _ in el(.06, .085, .062, 0)], [tuple(range(48))], alu, False); top.append(plate)

# 결로: 크고 작은 물방울을 겹치지 않게 붙인다
water = mat('water', (1, 1, 1), .0, 0, Transmission_Weight=1, IOR=1.33); clear(water)
def prof(z): zs = [b[1] for b in body[7:52]]; rs = [b[0] for b in body[7:52]]; return float(np.interp(z, zs, rs))
def drops(count, seed):
    rnd = random.Random(seed); bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=3, radius=1); ico = bpy.context.object; base = np.array([v.co[:] for v in ico.data.vertices]); fc = np.array([p.vertices[:] for p in ico.data.polygons]); bpy.data.objects.remove(ico)
    cell = {}; V = []; F = []; n = 0
    for i in range(count):
        big = i < count * .05; r = rnd.uniform(.012, .021) if big else min(.012, .0022 * math.exp(rnd.gauss(.35, .55))); a = rnd.uniform(-math.pi, math.pi); z = rnd.uniform(.13, 1.13); u = a * R; key = (int(u / .03), int(z / .03))
        if any((u - q[0]) ** 2 + (z - q[1]) ** 2 < (r + q[2]) ** 2 * 1.05 for dx in (-1, 0, 1) for dy in (-1, 0, 1) for q in cell.get((key[0] + dx, key[1] + dy), ())): continue
        cell.setdefault(key, []).append((u, z, r)); rad = prof(z); st = rnd.uniform(1, 1.35) if big else rnd.uniform(.9, 1.15)
        wob = 1 + .12 * np.sin(base[:, 1] * 3 + i) * np.cos(base[:, 2] * 2 + i * 1.7); b = base * wob[:, None]; b = b * [r * .5, r, r * st]; b[:, 2] -= (b[:, 0] > 0) * r * .12; b[:, 0] += rad + r * .02
        c, sn = math.cos(a), math.sin(a); V.append(np.stack([b[:, 0] * c - b[:, 1] * sn, b[:, 0] * sn + b[:, 1] * c, b[:, 2] + z], 1)); F.append(fc + n); n += len(base)
    return mesh('drops', np.concatenate(V), np.concatenate(F).tolist(), water)
dr = drops(int(ARG.get('drops', 6500)), 3)
turn = bpy.data.objects.new('turn', None); bpy.context.collection.objects.link(turn)
for o in (can, dr, *top): o.parent = turn
turn.location.z = .02
if ARG.get('mode') == 'crate':   # 골라 담기 상자: 여섯 칸을 같은 맛으로 채운 사진 (flavor=none 은 빈 상자)
    wd = scan('oak_veneer_01', .9, coord='Object', box=True, value=1.0, sat=.9); PX, PY = .76, .76; X0, Y0 = PX * 1.5, PY
    floor = bump(mat('floor', (.03, .14, .06), .6), .05, 300, 3); plane('f', 40, 40, floor)
    box('b', (PX * 3, PY * 2, .04), (0, 0, .02), wd)
    for y in (-Y0, Y0): box('w', (PX * 3 + .16, .07, 1.0), (0, y, .5), wd, .012)
    for x in (-X0, X0): box('w', (.07, PY * 2, 1.0), (x, 0, .5), wd, .012)
    for x in (-PX / 2, PX / 2): box('d', (.025, PY * 2, .7), (x, 0, .35), wd, .004)
    box('d', (PX * 3, .025, .7), (0, 0, .35), wd, .004); parts = [can, dr, *top]
    for i in range(6):
        for o in parts: c = o.copy(); bpy.context.collection.objects.link(c); c.parent = None; c.location = ((i % 3 - 1) * PX, (.5 - i // 3) * PY, .06); c.rotation_euler.z = -1.2 + i * .9; c.hide_render = ARG.get('empty') == '1'
    for o in parts: o.hide_render = True
    area((-3, 3.4, 7), (0, 0, .5), 1.4, 1500, (1, .95, .88)); area((3, -4, 7), (0, 0, .5), 5, 700); s.world.node_tree.nodes['Background'].inputs[1].default_value = 1
    s.render.resolution_y = s.render.resolution_x * 3 // 4 // 2 * 2; frames('crate-' + ('empty' if ARG.get('empty') else KEY), 1, lambda k, t: camera((0, -1.2, 11), (0, 0, .6), 128)); sys.exit()

# 얼음: 실제로 떨어뜨려 쌓는다
ice = mat('ice', (.97, .99, 1), .04, 0, Transmission_Weight=1, IOR=1.31); bump(ice, .35, 5, 5, .03); clear(ice, (.93, .95, .96))
bpy.ops.rigidbody.world_add(); rw = s.rigidbody_world; rw.point_cache.frame_end = 110; rw.substeps_per_frame = 20
gnd = plane('g', 20, 20); gnd.hide_render = True; rigid(gnd, 'PASSIVE', 'MESH'); col = lathe('col', [(0, 0), (.36, 0), (.36, 1.3), (0, 1.3)], None, 48); col.hide_render = True; rigid(col, 'PASSIVE', 'CONVEX_HULL')
cubes = []
for i in range(46):
    q = random.uniform(.2, .3); o = box('ice', (q, q * random.uniform(.8, 1), q * random.uniform(.75, 1)), m=ice, bevel=q * .16, seg=5); sb = o.modifiers.new('s', 'SUBSURF'); sb.levels = sb.render_levels = 2
    tx = bpy.data.textures.new('n', 'CLOUDS'); tx.noise_scale = .12; dm = o.modifiers.new('d', 'DISPLACE'); dm.texture = tx; dm.strength = .045; dm.texture_coords = 'GLOBAL' if False else 'LOCAL'
    a = random.uniform(0, 6.28); d = random.uniform(.55, 1.05); o.location = (d * math.cos(a) * 1.35, d * math.sin(a) * .9 + .1, .3 + i * .1); o.rotation_euler = [random.uniform(0, 6) for _ in range(3)]; rigid(o, 'ACTIVE', 'CONVEX_HULL', friction=.35, mass=.1, linear_damping=.3, angular_damping=.4); cubes.append(o)
FS = {'lemon': 7.6, 'pome': 5.6, 'lime': 8.4}[KEY]; fruit = model(FR[0], scale=FS); fr_pos = [((-1.02, .12, .34), (.4, .5, .3)), ((1.12, -.12, .3), (1.3, .2, 2.4)), ((.86, .95, .36), (.2, 1.1, 4)), ((-.8, 1.05, .36), (2, .3, 1))]
fr_all = [fruit] + [copy(fruit, (0, 0, 0), scale=FS) for _ in fr_pos[1:]]
hulls = []
for (p, r), o in zip(fr_pos, fr_all):
    bpy.ops.mesh.primitive_uv_sphere_add(radius=.28, location=(p[0], p[1], p[2])); h = bpy.context.object; h.hide_render = True; rigid(h, 'PASSIVE', 'SPHERE'); o.location = p; o.rotation_euler = r; hulls.append(h); bpy.context.view_layer.update()
    low = min((c.matrix_world @ v.co).z for c in o.children_recursive if c.type == 'MESH' for v in c.data.vertices); o.location.z -= low; h.location.z = o.location.z
for f in range(1, 111): s.frame_set(f)
dg = bpy.context.evaluated_depsgraph_get(); M = [o.evaluated_get(dg).matrix_world.copy() for o in cubes]
bpy.ops.rigidbody.world_remove()
for o, m in zip(cubes, M): o.matrix_world = m
# 바닥에 고인 물과 튄 물방울
pud = mat('pud', (1, 1, 1), 0, 0, Transmission_Weight=1, IOR=1.33); clear(pud); V = []; F = []; n = 0
bpy.ops.mesh.primitive_ico_sphere_add(subdivisions=3, radius=1); ico = bpy.context.object; base = np.array([v.co[:] for v in ico.data.vertices]); fc = np.array([p.vertices[:] for p in ico.data.polygons]); bpy.data.objects.remove(ico)
for i in range(420):
    a = random.uniform(0, 6.28); d = random.gauss(1.3, .5); r = min(.09, .012 * math.exp(random.gauss(.2, .75))); w = 1 + .3 * np.sin(np.arctan2(base[:, 1], base[:, 0]) * 2 + i) + .15 * np.sin(np.arctan2(base[:, 1], base[:, 0]) * 3 + i * 2); b = base * [r, r, min(.014, r * .45)]; b[:, :2] *= w[:, None]; V.append(b + [d * math.cos(a) * 1.3, d * math.sin(a), 0]); F.append(fc + n); n += len(base)
mesh('pud', np.concatenate(V), np.concatenate(F).tolist(), pud)

area((-3.4, 2.4, 3.6), (0, 0, .6), 1.1, 420, (1, .97, .92)); area((3, -1.2, 2.2), (0, 0, .6), (1, 2.6), 90, shape=1); area((0, 2.6, 4.4), (0, 1, 0), 2.2, 130)
HERO = 'hero' in ARG   # 첫 화면용: 왼쪽에 글자 자리를 비운다
def pose(k, t):
    turn.rotation_euler.z = -math.pi + math.pi / 2 * 0 + t * 0 + 2 * math.pi * k / 60 + float(ARG.get('yaw', 0)); camera((0, -5.4, 1.35), (0, 0, .66), 60 if HERO else 72, 5.6, (0, -.33, .7), (-.19, -.02) if HERO else (0, 0), tall=(.94, 0, -.07))
frames('soda-' + KEY + ('-hero' if HERO else ''), 60, pose)
