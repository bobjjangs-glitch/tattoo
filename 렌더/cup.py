from kit import *

KIND = ARG.get('drink', 'latte'); s = setup(1600, 1000, 100, 'photo_studio_loft_hall', .35, .4, exposure=.1, bounces=8); random.seed(5)
wood = scan('wood_table_001', .42, value=.62, sat=1.05, nor=.8); plane('table', 26, 26, wood)
glaze = mat('glaze', (.8, .77, .7), .12, Coat_Weight=1, Coat_Roughness=.04, Subsurface_Weight=.08); bump(glaze, .06, 9, 3, .02)
# 손으로 빚은 듯한 도자기 잔
out = spline([(.0, .03), (.2, .03), (.215, 0), (.245, 0), (.25, .05), (.34, .14), (.42, .3), (.455, .47), (.462, .6)], 10); inn = spline([(.455, .612), (.443, .6), (.43, .46), (.39, .3), (.3, .16), (.16, .09), (0, .08)], 10)
prof = [(max(0, a[0]), a[1]) for a in (tuple(p) for p in [(x[0], x[1]) for x in spline([(r, z, 0) for r, z in [(.0, .03), (.2, .03), (.215, 0), (.245, 0), (.25, .05), (.34, .14), (.42, .3), (.455, .47), (.462, .6), (.4525, .612), (.443, .6), (.43, .46), (.39, .3), (.3, .16), (.16, .09), (0, .08)]], 10)])]
cup = lathe('cup', prof, glaze, 200); root = bpy.data.objects.new('cup_root', None); bpy.context.collection.objects.link(root); cup.parent = root; root.location.z = .085
hp = spline([(.44, 0, .49), (.58, 0, .54), (.7, 0, .49), (.735, 0, .36), (.65, 0, .23), (.5, 0, .185), (.34, 0, .215)], 12)
V = []; F = []; U = 24
for i, p in enumerate(hp):
    a = Vector(hp[max(0, i - 1)]); b = Vector(hp[min(len(hp) - 1, i + 1)]); t = (b - a).normalized(); nrm = Vector((-t.z, 0, t.x)); k = i / (len(hp) - 1); w = .062 + .03 * (abs(k - .5) * 2) ** 3; h = .032 + .018 * (abs(k - .5) * 2) ** 3
    for j in range(U): c, q = math.cos(2 * math.pi * j / U), math.sin(2 * math.pi * j / U); V.append(tuple(Vector(p) + nrm * h * c + Vector((0, w * q, 0))))
for i in range(len(hp) - 1):
    for j in range(U): F.append((i * U + j, i * U + (j + 1) % U, (i + 1) * U + (j + 1) % U, (i + 1) * U + j))
n0 = len(V); V += [tuple(hp[0]), tuple(hp[-1])]; e = (len(hp) - 1) * U; F += [(n0, (j + 1) % U, j) for j in range(U)] + [(n0 + 1, e + j, e + (j + 1) % U) for j in range(U)]
hd = mesh('handle', V, F, glaze); hd.location.z = 0; bpy.ops.object.select_all(action='DESELECT'); cup.parent = None; hd.select_set(True); cup.select_set(True); bpy.context.view_layer.objects.active = cup; bpy.ops.object.join()
rm = cup.modifiers.new('r', 'REMESH'); rm.mode = 'VOXEL'; rm.voxel_size = .0055; rm.use_smooth_shade = True; sq = cup.modifiers.new('s', 'SMOOTH'); sq.factor = .5; sq.iterations = 9; cup.parent = root; root.rotation_euler.z = -.5
sau = [(x[0], x[1]) for x in spline([(0, .03, 0), (.2, .03, 0), (.28, .0, 0), (.33, .0, 0), (.36, .03, 0), (.55, .065, 0), (.8, .14, 0), (.812, .152, 0), (.795, .158, 0), (.56, .092, 0), (.32, .062, 0), (.26, .075, 0), (0, .075, 0)], 10)]; lathe('saucer', [(max(0, a), b) for a, b in sau], glaze, 200)
lv = .52; cof = mat('coffee', (.2, .1, .04), .16, Coat_Weight=.35, Coat_Roughness=.05); co = node(cof, 'TexCoord'); mp = node(cof, 'Mapping'); mp.inputs['Scale'].default_value = (1 / .875,) * 3; mp.inputs['Location'].default_value = (.5, .5, 0); link(cof, co.outputs['Object'], mp.inputs[0]); im = tex(cof, f"{A}/{'latte' if KIND == 'latte' else 'crema'}.png", vector=mp.outputs[0]); im.extension = 'EXTEND'; dk = node(cof, 'HueSaturation'); dk.inputs['Value'].default_value = .32 if KIND == 'black' else 1; link(cof, im.outputs[0], dk.inputs['Color']); link(cof, dk.outputs[0], bsdf(cof).inputs['Base Color'])
lq = lathe('liquid', [(0, lv), (.36, lv), (.415, lv + .001), (.428, lv + .006), (.4385, lv + .022)], cof, 160); lq.parent = root; lq.rotation_euler.z = .5 + math.pi
# 원두
bm = mat('bean', (.075, .026, .010), .46, Coat_Weight=.12, Coat_Roughness=.3); nz = node(bm, 'TexNoise'); nz.inputs['Scale'].default_value = 22; nz.inputs['Detail'].default_value = 6; rp = node(bm, 'ValToRGB'); rp.color_ramp.elements[0].color = (.028, .009, .004, 1); rp.color_ramp.elements[1].color = (.13, .05, .02, 1); oi = node(bm, 'ObjectInfo'); link(bm, nz.outputs[0], rp.inputs[0]); hs = node(bm, 'HueSaturation'); mr = node(bm, 'MapRange'); mr.inputs[3].default_value = .6; mr.inputs[4].default_value = 1.35; link(bm, oi.outputs['Random'], mr.inputs[0]); link(bm, mr.outputs[0], hs.inputs['Value']); link(bm, rp.outputs[0], hs.inputs['Color']); link(bm, hs.outputs[0], bsdf(bm).inputs['Base Color']); bp = node(bm, 'Bump'); bp.inputs['Strength'].default_value = .25; bp.inputs['Distance'].default_value = .004; link(bm, nz.outputs[0], bp.inputs['Height']); link(bm, bp.outputs[0], bsdf(bm).inputs['Normal'])
def bean(seed):
    r = random.Random(seed); bpy.ops.mesh.primitive_uv_sphere_add(segments=72, ring_count=48, radius=1); o = bpy.context.object; P = np.array([v.co[:] for v in o.data.vertices]); x, yy, z = P.T; w = r.uniform(.035, .06); curve = .16 * np.sin(x * 2.4 + r.uniform(-.3, .3)); flat = np.where(z > 0, z * .52, z * .9); g = np.exp(-((yy - curve) / .085) ** 2) * (z > 0) * np.clip(1.08 - np.abs(x) ** 4, 0, 1); lip = np.exp(-((np.abs(yy - curve) - .19) / .1) ** 2) * (z > 0) * .06
    nn = np.array([noise.noise(Vector((a * 1.6 + seed * 9, b * 1.6, c * 1.6))) for a, b, c in P]); q = np.stack([x * (.088 + r.uniform(-.006, .008)), yy * .062 * (1 - .08 * x), (flat - g * .4 + lip) * .05], 1) * (1 + .07 * nn[:, None]); o.data.vertices.foreach_set('co', q.astype(np.float32).ravel()); o.data.update(); o.data.polygons.foreach_set('use_smooth', [True] * len(o.data.polygons)); o.data.materials.append(bm); return o
kinds = [bean(i) for i in range(5)]; beans = []; bpy.ops.mesh.primitive_uv_sphere_add(segments=12, ring_count=7, radius=1); low = bpy.context.object; low.hide_render = True; low.data.transform(__import__('mathutils').Matrix.Diagonal((.088, .06, .036, 1))); bpy.ops.rigidbody.world_add(); g = plane('g', 20, 20); g.hide_render = True; rigid(g, 'PASSIVE', 'MESH', friction=.8); c = lathe('col', [(0, 0), (.4, 0), (.86, .16), (.86, 2), (0, 2)], None, 48); c.hide_render = True; rigid(c, 'PASSIVE', 'CONVEX_HULL')
for i in range(150):
    a = random.gauss(2.5, .55) if i < 110 else random.uniform(0, 6.28); d = 1.05 + abs(random.gauss(0, .5)) + (.25 if i >= 110 else 0); o = place(low.data, (d * math.cos(a), d * math.sin(a), .1 + .035 * (i % 30)), [random.uniform(0, 6) for _ in range(3)]); rigid(o, 'ACTIVE', 'CONVEX_HULL', friction=.8, mass=.05, linear_damping=.4, angular_damping=.7); beans.append(o)
settle(beans, 150)
for o in beans: o.data = random.choice(kinds).data; o.hide_render = math.dist(o.location.xy, (1.75, .8)) < 1.12   # 접시 자리는 비운다
for k in kinds: k.hide_render = True
model('croissant', (1.75, .75, .0), 9, (0, 0, .5)); pl = lathe('plate', [(0, .02), (.6, .02), (.95, .07), (1.02, .11), (1.0, .118), (.6, .05), (0, .045)], mat('plate', (.12, .15, .13), .35, Coat_Weight=.6, Coat_Roughness=.15), 160); pl.location = (1.75, .8, 0)
bpy.data.objects['croissant_root'].location.z = .05
# 김: 시간에 따라 흐르는 옅은 연기
sm = bpy.data.materials.new('steam'); sm.use_nodes = True; n = sm.node_tree.nodes; n.clear(); o = n.new('ShaderNodeOutputMaterial'); vol = n.new('ShaderNodeVolumePrincipled'); vol.inputs['Anisotropy'].default_value = .35; link(sm, vol.outputs[0], o.inputs['Volume']); tc = n.new('ShaderNodeTexCoord'); smp = n.new('ShaderNodeMapping'); smp.inputs['Scale'].default_value = (3.4, 3.4, 1.15); link(sm, tc.outputs['Object'], smp.inputs[0]); tn = n.new('ShaderNodeTexNoise'); tn.noise_dimensions = '4D'; tn.inputs['Scale'].default_value = 1.5; tn.inputs['Detail'].default_value = 5; tn.inputs['Distortion'].default_value = 1.3; link(sm, smp.outputs[0], tn.inputs['Vector']); cr = n.new('ShaderNodeMapRange'); cr.inputs[1].default_value = .53; cr.inputs[2].default_value = .8; link(sm, tn.outputs[0], cr.inputs[0])
sp = n.new('ShaderNodeSeparateXYZ'); link(sm, tc.outputs['Object'], sp.inputs[0]); ln = n.new('ShaderNodeVectorMath'); ln.operation = 'MULTIPLY'; ln.inputs[1].default_value = (1, 1, 0); link(sm, tc.outputs['Object'], ln.inputs[0]); le = n.new('ShaderNodeVectorMath'); le.operation = 'LENGTH'; link(sm, ln.outputs[0], le.inputs[0]); fr = n.new('ShaderNodeMapRange'); fr.inputs[1].default_value = .4; fr.inputs[2].default_value = .12; link(sm, le.outputs['Value'], fr.inputs[0]); fz = n.new('ShaderNodeMapRange'); fz.inputs[1].default_value = 1.5; fz.inputs[2].default_value = .15; link(sm, sp.outputs[2], fz.inputs[0])
def mul(a, b): m = n.new('ShaderNodeMath'); m.operation = 'MULTIPLY'; link(sm, a, m.inputs[0]); (link(sm, b, m.inputs[1]) if not isinstance(b, float) else setattr(m.inputs[1], 'default_value', b)); return m.outputs[0]
den = mul(mul(mul(cr.outputs[0], fr.outputs[0]), fz.outputs[0]), 5.); link(sm, den, vol.inputs['Density']); st = lathe('steam', [(0, 0), (.41, 0), (.41, 1.5), (0, 1.5)], sm, 32); st.location.z = lv + .11; s.cycles.volume_max_steps = 128
area((-4.2, 2.6, 2.7), (0, 0, .4), (2.6, 2), 460, (1, .9, .76), shape=1); area((3.4, -2.5, 2.4), (0, 0, .4), 2.5, 26, (.8, .88, 1)); area((1, 4.4, 2.6), (0, 0, .8), 1.2, 120, (1, .86, .7))
def pose(k, t):
    if HERO: t = t * .3 + .02   # 첫 화면에서는 옆모습을 천천히 다가가며 본다
    e = smooth(t, .08, .8); pitch = mix(.17, 1.45, e); r = mix(4.3, 4.9, e); yaw = mix(-.35, .12, smooth(t)); x = r * math.cos(pitch) * math.sin(yaw); y = -r * math.cos(pitch) * math.cos(yaw)
    tgt = Vector((mix(0, .0, e), 0, mix(.5, .35, e))); camera(Vector((x, y, r * math.sin(pitch))) + tgt, tgt, 56, mix(2.6, 5, e), (0, -.3, .6), (float(np.interp(t, [0, .2, .32, .5, .62, .76, .88, 1], [-.17, -.17, .17, .17, -.15, -.15, .18, .18])), 0), tall=(.92, .03, float(np.interp(t, [0, .2, .32, 1], [.1, .1, -.14, -.16]))), hero=(.92, -.17, .02)); smp.inputs['Location'].default_value = (0, 0, -k * .035); tn.inputs['W'].default_value = k * .02
    vol.inputs['Density'].default_value = 0
    for q in list(den.node.inputs): pass
    den.node.inputs[1].default_value = mix(8., .8, e)
frames('cup-' + KIND, 80 if HERO else 120, pose)
