from kit import *
s = setup(1600, 1000, 90, None, .5, bounces=6); random.seed(8); s.world.node_tree.nodes['Background'].inputs[0].default_value = (.86, .92, 1, 1)
# 구김이 있는 리넨 천
lin = scan('rough_linen', .34, tint=(1, .93, .82), value=1.25, sat=.55, nor=1); cl = plane('cloth', 16, 16, lin, cuts=360); P = np.array([v.co[:] for v in cl.data.vertices])
def folds(x, y):
    a = noise.noise(Vector((x * .35 + y * .22, y * .12 - x * .1, 3))) ; b = noise.noise(Vector((x * .9 - y * .3, y * .5, 9))); flat = min(1, max(0, (max(abs(x) / 1.5, abs(y) / 1.15) - .75) * 1.1)); return (abs(a) ** .8 * .42 + b * .07) * flat
P[:, 2] = [folds(x, y) - .012 for x, y, _ in P]; cl.data.vertices.foreach_set('co', P.astype(np.float32).ravel()); cl.data.update()
W, H = 1.02, .72   # 반너비, 반높이 (1 = 10cm)
def paper(name, col, r=.82): m = mat(name, col, r, Sheen_Weight=.15); return bump(m, .22, 34, 8, .006)
env = paper('env', (.20, .29, .235)); inn = paper('inn', (.80, .60, .36)); cardm = paper('card', (.93, .9, .83)); b = bsdf(cardm)
uv = node(cardm, 'TexCoord'); ink = tex(cardm, f'{A}/card.png', True, uv.outputs['UV']); mx = node(cardm, 'Mix', data_type='RGBA'); link(cardm, ink.outputs[0], mx.inputs[0]); mx.inputs[6].default_value = (.10, .16, .12, 1); mx.inputs[7].default_value = (.93, .9, .83, 1); link(cardm, mx.outputs[2], b.inputs['Base Color']); old = b.inputs['Normal'].links[0].from_node; b2 = node(cardm, 'Bump'); b2.inputs['Strength'].default_value = .6; b2.inputs['Distance'].default_value = .008; link(cardm, ink.outputs[0], b2.inputs['Height']); link(cardm, old.outputs[0], b2.inputs['Normal']); link(cardm, b2.outputs[0], b.inputs['Normal'])
def sheet(name, poly, z, m, th=.006, n=60, warp=.006):
    """종이 한 장: 다각형을 잘게 나누고 살짝 휘게 한다"""
    import bmesh; bm = bmesh.new(); vs = [bm.verts.new((x, y, 0)) for x, y in poly]; bm.faces.new(vs); 
    for ax, lim in ((0, W), (1, H * 1.4)):
        for c in np.linspace(-lim, lim, n)[1:-1]: bmesh.ops.bisect_plane(bm, geom=bm.verts[:] + bm.edges[:] + bm.faces[:], plane_co=(c if ax == 0 else 0, c if ax else 0, 0), plane_no=(1, 0, 0) if ax == 0 else (0, 1, 0))
    for v in bm.verts: v.co.z = noise.noise(Vector((v.co.x * 1.3, v.co.y * 1.3, z * 50))) * warp
    me = bpy.data.meshes.new(name); bm.to_mesh(me); bm.free(); me.materials.append(m); o = bpy.data.objects.new(name, me); bpy.context.collection.objects.link(o); o.location.z = z; so = o.modifiers.new('t', 'SOLIDIFY'); so.thickness = th; so.offset = 0
    be = o.modifiers.new('b', 'BEVEL'); be.width = .0015; be.segments = 2; be.limit_method = 'ANGLE'; me.polygons.foreach_set('use_smooth', [True] * len(me.polygons)); return o
rnd = lambda c, a, b2, r=.03: c
sheet('back', [(-W, -H), (W, -H), (W, H), (-W, H)], .012, env); sheet('lining', [(-W + .02, -H + .02), (W - .02, -H + .02), (W - .02, H - .005), (-W + .02, H - .005)], .02, inn, .003)
sheet('left', [(-W, -H), (-.12, .06), (-.12, .11), (-W, H)], .062, env); sheet('right', [(W, -H), (W, H), (.12, .11), (.12, .06)], .064, env); sheet('front', [(-W, -H), (W, -H), (.07, .10), (-.07, .10)], .074, env)
cw, ch = .955, .665; card = mesh('card', [(-cw, -ch, 0), (cw, -ch, 0), (cw, ch, 0), (-cw, ch, 0)], [(0, 1, 2, 3)], cardm, uv=[(0, 0), (1, 0), (1, 1), (0, 1)]); so = card.modifiers.new('t', 'SOLIDIFY'); so.thickness = .016; so.offset = 0; be = card.modifiers.new('b', 'BEVEL'); be.width = .003; be.segments = 2
# 뚜껑: 접힌 자리에서 종이가 휘며 열린다
FL = .86; flap = sheet('flap', [(-W, 0), (-.06, -FL + .035), (0, -FL), (.06, -FL + .035), (W, 0)], 0, env); fin = sheet('flapin', [(-W + .05, -.008), (-.05, -FL + .07), (.05, -FL + .07), (W - .05, -.008)], 0, inn, .002)
base = {o: np.array([v.co[:] for v in o.data.vertices]) for o in (flap, fin)}
def fold(t):
    a = mix(0, math.pi * .985, t); lift = math.sin(t * math.pi) * .55
    for o, off in ((flap, 0), (fin, -.0065)):
        B = base[o]; d = -B[:, 1]; ang = a - lift * d / FL   # 끝으로 갈수록 덜 따라온다
        n = 24; y = np.zeros(len(d)); z = np.zeros(len(d))
        for i in range(n): r = d * (i + .5) / n; q = a - lift * r / FL; y -= np.cos(q) * d / n; z += np.sin(q) * d / n
        nz = off + B[:, 2] * 1; Y = H + y + np.sin(ang) * nz; Z = mix(.086, .036, t) + z + np.cos(ang) * nz; o.location = (0, 0, 0); o.data.vertices.foreach_set('co', np.stack([B[:, 0], Y, Z], 1).astype(np.float32).ravel()); o.data.update()
# 봉랍
wax = mat('wax', (.36, .05, .035), .3, Subsurface_Weight=.25, Coat_Weight=.35, Coat_Roughness=.2); wax.node_tree.nodes['Principled BSDF'].inputs['Subsurface Radius'].default_value = (.03, .008, .005); bpy.ops.mesh.primitive_grid_add(x_subdivisions=260, y_subdivisions=260, size=.46); sl = bpy.context.object; img = np.asarray(__import__('PIL.Image', fromlist=['x']).open(f'{A}/seal.png'), float) / 255; Q = np.array([v.co[:] for v in sl.data.vertices]); r = np.hypot(Q[:, 0], Q[:, 1]); th = np.arctan2(Q[:, 1], Q[:, 0]); edge = .188 + .012 * np.sin(th * 3 + 1) + .008 * np.sin(th * 5 + 2) + .006 * np.sin(th * 8); q = np.clip(r / edge, 0, 1); hh = .05 * np.sqrt(np.clip(1 - q ** 6, 0, 1)); px = np.clip(((Q[:, 0] / .36 + .5) * 1023).astype(int), 0, 1023); py = np.clip(((.5 - Q[:, 1] / .36) * 1023).astype(int), 0, 1023); hh += (img[py, px] - .5) * .035 * (r < .175); sc = np.where(r > edge, edge / np.maximum(r, 1e-6), 1); Q[:, 0] *= sc; Q[:, 1] *= sc; Q[:, 2] = np.where(r > edge, 0, hh); sl.data.vertices.foreach_set('co', Q.astype(np.float32).ravel()); sl.data.update(); sl.data.polygons.foreach_set('use_smooth', [True] * len(sl.data.polygons)); sl.data.materials.append(wax)
# 비단 리본: 세로로 감기고, 풀리면 옆으로 미끄러진다
silk = mat('silk', (.86, .72, .52), .32, Sheen_Weight=.5, Anisotropic=.7, Coat_Weight=.1)
def ribbon(path, w, m, tw=None):
    P = [Vector(p) for p in path]; V = []; F = []
    for i, p in enumerate(P):
        t = (P[min(i + 1, len(P) - 1)] - P[max(i - 1, 0)]).normalized(); a = tw(i / (len(P) - 1)) if tw else 0; side = Vector((-t.y, t.x, 0)).normalized(); up = t.cross(side); d = side * math.cos(a) + up * math.sin(a)
        for j in range(9): k = j / 8 - .5; V.append(tuple(p + d * k * w + up * .006 * math.cos(k * 9 + i * .11)))
    for i in range(len(P) - 1):
        for j in range(8): F.append((i * 9 + j, i * 9 + j + 1, i * 9 + j + 10, i * 9 + j + 9))
    o = mesh('ribbon', V, F, m); x = o.modifiers.new('t', 'SOLIDIFY'); x.thickness = .003; return o
r1 = ribbon(spline([(-3.4, .7, .12), (-2.5, .25, .1), (-1.95, .6, .26), (-1.45, .15, .1), (-1.6, -.45, .08), (-2.2, -.6, .18), (-2.0, -1.05, .1), (-1.3, -1.12, .06), (-.6, -.98, .1), (.2, -1.2, .05), (1.1, -1.12, .14), (2.0, -1.7, .1)], 22), .15, silk, lambda k: .5 * math.sin(k * 19))
# 꽃과 귤
def scatter(name, spots, sc, tilt=1.25):
    vs = variants(name)
    for i, (x, y, a) in enumerate(spots): place(vs[i % len(vs)], (x, y, .1), (tilt, 0, a), sc)
scatter('flower_empodium', [(1.3, .62, 2.2), (1.42, .2, 1.8), (1.15, 1.0, 2.6), (1.6, .75, 2.0), (-1.3, 1.0, 4.2)], 4.6); scatter('periwinkle_plant', [(1.4, -.2, 1.4), (1.7, .35, 1.8), (-1.2, 1.15, 4.0), (1.0, 1.2, 2.9), (1.9, 1.0, 2.2), (-1.6, .85, 4.4)], 3.3)
for x, y, z, r in ((1.95, -.85, .24, (1.2, .3, 0)), (2.35, -.35, .26, (.2, 1.4, 2)), (-2.0, 1.35, .26, (1, 1, 1))):
    o = model('lemon', (x, y, z), 5.6, r)
# 나뭇잎 사이로 드는 햇살
sun((.62, .5, -.72), 5.2, .012, (1, .91, .77)); tree = model('island_tree_02', (-9.5, -7.2, 6.2), 2.1, (0, .5, .4))
for o in tree.children_recursive: o.visible_camera = False
def pose(k, t):
    tree.rotation_euler = (math.sin(t * 9) * .012, .5 + math.sin(t * 6.3) * .014, .4)
    a = smooth(t, .04, .2); sl.location = (mix(0, 1.62, a), mix(-.14, -1.02, a), .094 + math.sin(a * math.pi) * .75 - .05 * a); sl.rotation_euler = (math.sin(a * math.pi) * .9, math.sin(a * math.pi) * .5, a * 1.3); sl.location.z = mix(sl.location.z, .035, smooth(a, .8, 1))
    fold(smooth(t, .16, .46)); u = smooth(t, .42, .72); v = smooth(t, .66, .95); card.location = (0, mix(-.02, 1.42, u) - v * 1.36, mix(.04, .075, smooth(t, .42, .5)) + smooth(t, .58, .78) * .6 - smooth(t, .8, 1) * .47); card.rotation_euler = (-math.sin(smooth(t, .5, .98) * math.pi) * .22, 0, mix(0, .035, v))
    e = smooth(t, .4, 1); camera((mix(.35, .0, e), mix(-1.9, -1.0, e), mix(5.6, 5.0, e)), (0, mix(.1, .12, e), .05), 50, 4.5, (0, .0, mix(.1, .24, v)))
frames('letter', 110, pose)
