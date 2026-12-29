"""실사 렌더 공용 도구 (Blender Cycles)"""
import bpy, os, sys, math, random, time
import numpy as np
from mathutils import Vector, noise
HERE = os.path.dirname(os.path.abspath(__file__)); A = os.path.join(HERE, 'assets')
ARG = dict(a.split('=', 1) for a in sys.argv[1:] if '=' in a)

HERO = 'hero' in ARG   # 첫 화면용: 왼쪽에 글자 자리를 비운다
TALL = 'tall' in ARG   # 휴대폰용 세로 화면
def setup(w, h, spp, hdr=None, power=1, turn=0, look='Medium High Contrast', view='Khronos PBR Neutral', exposure=0, bounces=10):
    bpy.ops.wm.read_factory_settings(use_empty=True); s = bpy.context.scene; s.render.engine = 'CYCLES'; c = s.cycles
    if TALL: w, h = 780, 1560
    k = float(ARG.get('scale', 1)); s.render.resolution_x = int(w * k) // 2 * 2; s.render.resolution_y = int(h * k) // 2 * 2
    c.samples = int(ARG.get('spp', spp)); c.use_adaptive_sampling = True; c.adaptive_threshold = .02; c.use_denoising = True; c.denoiser = 'OPENIMAGEDENOISE'
    c.max_bounces = bounces; c.transmission_bounces = bounces; c.transparent_max_bounces = 16; c.sample_clamp_indirect = 6; c.caustics_refractive = False; c.caustics_reflective = False; s.render.use_persistent_data = True
    p = bpy.context.preferences.addons['cycles'].preferences
    try:
        p.compute_device_type = 'OPTIX'; p.get_devices(); gpu = [d for d in p.devices if d.type == 'OPTIX']
        for d in p.devices: d.use = d.type == 'OPTIX'
        if gpu: c.device = 'GPU'; c.denoising_use_gpu = True
    except Exception: pass
    s.view_settings.view_transform = view
    try: s.view_settings.look = look
    except Exception as e: print(e)
    s.view_settings.exposure = exposure; s.render.image_settings.file_format = 'PNG'; s.render.image_settings.color_mode = 'RGB'
    world = bpy.data.worlds.new('w'); s.world = world; world.use_nodes = True; n = world.node_tree.nodes; l = world.node_tree.links; bg = n['Background'] if 'Background' in n else n.new('ShaderNodeBackground')
    out = next((x for x in n if x.type == 'OUTPUT_WORLD'), None) or n.new('ShaderNodeOutputWorld'); l.new(bg.outputs[0], out.inputs[0]); bg.inputs[1].default_value = power
    if hdr:
        e = n.new('ShaderNodeTexEnvironment'); e.image = bpy.data.images.load(f'{A}/{hdr}.hdr'); m = n.new('ShaderNodeMapping'); m.inputs['Rotation'].default_value[2] = turn; t = n.new('ShaderNodeTexCoord')
        l.new(t.outputs['Generated'], m.inputs[0]); l.new(m.outputs[0], e.inputs[0]); l.new(e.outputs[0], bg.inputs[0])
    else: bg.inputs[0].default_value = (1, 1, 1, 1)
    return s

def mat(name='m', color=(.8, .8, .8), rough=.5, metal=0, **kw):
    """Principled 재질. kw: 'Transmission Weight', 'IOR' 등 입력 이름을 _ 로 적는다"""
    m = bpy.data.materials.new(name); m.use_nodes = True; b = m.node_tree.nodes['Principled BSDF']
    b.inputs['Base Color'].default_value = (*color, 1); b.inputs['Roughness'].default_value = rough; b.inputs['Metallic'].default_value = metal
    for k, v in kw.items(): b.inputs[k.replace('_', ' ')].default_value = v
    return m
def bsdf(m): return m.node_tree.nodes['Principled BSDF']
def node(m, kind, **kw):
    n = m.node_tree.nodes.new('ShaderNode' + kind)
    for k, v in kw.items(): setattr(n, k, v)
    return n
def link(m, a, b): m.node_tree.links.new(a, b)
def tex(m, path, raw=False, vector=None):
    n = node(m, 'TexImage'); n.image = bpy.data.images.load(path, check_existing=True)
    if raw: n.image.colorspace_settings.name = 'Non-Color'
    if vector: link(m, vector, n.inputs[0])
    return n
def bump(m, strength=.1, scale=50, detail=4, distance=.01, coord='Object'):
    t = node(m, 'TexCoord'); n = node(m, 'TexNoise'); n.inputs['Scale'].default_value = scale; n.inputs['Detail'].default_value = detail; b = node(m, 'Bump'); b.inputs['Strength'].default_value = strength; b.inputs['Distance'].default_value = distance
    link(m, t.outputs[coord], n.inputs[0]); link(m, n.outputs[0], b.inputs['Height']); link(m, b.outputs[0], bsdf(m).inputs['Normal']); return m
def scan(name, scale=1, tint=None, rough=None, nor=1, coord='UV', box=False, value=1, sat=1):
    """Poly Haven 재질. scale = 반복 횟수"""
    m = mat(name); b = bsdf(m); t = node(m, 'TexCoord'); mp = node(m, 'Mapping'); mp.inputs['Scale'].default_value = (scale,) * 3; link(m, t.outputs[coord], mp.inputs[0]); d = f'{A}/{name}'
    def im(f, raw):
        n = tex(m, f'{d}/{f}.jpg', raw, mp.outputs[0])
        if box: n.projection = 'BOX'; n.projection_blend = .2
        return n
    col = im('diff', False).outputs[0]
    h = node(m, 'HueSaturation'); h.inputs['Value'].default_value = value; h.inputs['Saturation'].default_value = sat; link(m, col, h.inputs['Color']); col = h.outputs[0]
    if tint: x = node(m, 'Mix', data_type='RGBA', blend_type='MULTIPLY'); x.inputs[0].default_value = 1; link(m, col, x.inputs[6]); x.inputs[7].default_value = (*tint, 1); col = x.outputs[2]
    link(m, col, b.inputs['Base Color'])
    if rough is None and os.path.exists(f'{d}/rough.jpg'): link(m, im('rough', True).outputs[0], b.inputs['Roughness'])
    elif rough is not None: b.inputs['Roughness'].default_value = rough
    if nor and os.path.exists(f'{d}/nor.jpg'): nm = node(m, 'NormalMap'); nm.inputs[0].default_value = nor; link(m, im('nor', True).outputs[0], nm.inputs[1]); link(m, nm.outputs[0], b.inputs['Normal'])
    return m

def mesh(name, v, f, m=None, smooth=True, uv=None):
    me = bpy.data.meshes.new(name); me.from_pydata([tuple(x) for x in v], [], f); me.update()
    if smooth: me.polygons.foreach_set('use_smooth', [True] * len(me.polygons))
    if uv is not None: u = me.uv_layers.new(); u.data.foreach_set('uv', np.asarray(uv, dtype=np.float32).ravel())
    o = bpy.data.objects.new(name, me); bpy.context.collection.objects.link(o)
    if m: me.materials.append(m)
    return o
def lathe(name, pts, m=None, seg=160, close=False):
    """(반지름, 높이) 단면을 돌려 만든다. UV: u 둘레, v 단면 길이"""
    n = len(pts); v = []; f = []; uv = []; d = [0]
    for a, b in zip(pts, pts[1:]): d.append(d[-1] + math.dist(a, b))
    for i in range(seg):
        a = 2 * math.pi * i / seg; v += [(r * math.cos(a), r * math.sin(a), z) for r, z in pts]
    for i in range(seg):
        j = (i + 1) % seg
        for k in range(n - 1):
            f.append((i * n + k, j * n + k, j * n + k + 1, i * n + k + 1)); uv += [(i / seg, d[k] / d[-1]), ((i + 1) / seg, d[k] / d[-1]), ((i + 1) / seg, d[k + 1] / d[-1]), (i / seg, d[k + 1] / d[-1])]
    return mesh(name, v, f, m, uv=uv)
def spline(pts, n=12):
    """점을 부드럽게 잇는다(Catmull-Rom)"""
    P = [Vector(p) for p in pts]; P = [P[0] * 2 - P[1]] + P + [P[-1] * 2 - P[-2]]; out = []
    for a, b, c, d in zip(P, P[1:], P[2:], P[3:]):
        for i in range(n): t = i / n; out.append(.5 * ((2 * b) + (c - a) * t + (2 * a - 5 * b + 4 * c - d) * t * t + (3 * b - a - 3 * c + d) * t ** 3))
    return [tuple(x) for x in out] + [tuple(P[-2])]
def box(name, size, loc=(0, 0, 0), m=None, bevel=0, seg=3):
    x, y, z = [s / 2 for s in size]; v = [(sx * x, sy * y, sz * z) for sx in (-1, 1) for sy in (-1, 1) for sz in (-1, 1)]
    o = mesh(name, v, [(0, 1, 3, 2), (4, 6, 7, 5), (0, 4, 5, 1), (2, 3, 7, 6), (0, 2, 6, 4), (1, 5, 7, 3)], m, smooth=bevel > 0); o.location = loc
    if bevel: b = o.modifiers.new('b', 'BEVEL'); b.width = bevel; b.segments = seg; b.limit_method = 'NONE'; b.harden_normals = False
    return o
def plane(name, w, d, m=None, loc=(0, 0, 0), cuts=1):
    n = cuts; v = [((i / n - .5) * w, (j / n - .5) * d, 0) for j in range(n + 1) for i in range(n + 1)]; f = [(j * (n + 1) + i, j * (n + 1) + i + 1, (j + 1) * (n + 1) + i + 1, (j + 1) * (n + 1) + i) for j in range(n) for i in range(n)]
    o = mesh(name, v, f, m, uv=[(v[k][0], v[k][1]) for q in f for k in q]); o.location = loc; return o
def sweep(wall=(12, 14), m=None, bend=3, y=5, floor=14):
    """바닥에서 벽으로 이어지는 촬영용 배경지"""
    prof = [(-floor, 0), (y - bend, 0)] + [(y - bend + bend * math.sin(a), bend - bend * math.cos(a)) for a in np.linspace(0, math.pi / 2, 24)[1:]] + [(y, wall[1])]
    v = [(x, a, b) for x in (-wall[0], wall[0]) for a, b in prof]; n = len(prof); return mesh('sweep', v, [(k, n + k, n + k + 1, k + 1) for k in range(n - 1)], m)
def model(name, loc=(0, 0, 0), scale=1, rot=(0, 0, 0), pick=None):
    """Poly Haven 스캔 모델. 부모 하나로 묶어 돌려준다"""
    old = set(bpy.data.objects); bpy.ops.import_scene.gltf(filepath=f'{A}/{name}/{name}.gltf'); new = [o for o in bpy.data.objects if o not in old]
    root = bpy.data.objects.new(name + '_root', None); bpy.context.collection.objects.link(root)
    for o in new:
        if o.parent is None: o.parent = root
        if pick is not None and o.type == 'MESH' and not any(p in o.name for p in pick): o.hide_render = True
    root.location = loc; root.rotation_euler = rot; root.scale = (scale,) * 3; return root
def copy(root, loc, rot=(0, 0, 0), scale=1):
    r = root.copy(); bpy.context.collection.objects.link(r); r.location = loc; r.rotation_euler = rot; r.scale = (scale,) * 3
    def kids(a, b):
        for c in a.children: d = c.copy(); bpy.context.collection.objects.link(d); d.parent = b; d.matrix_parent_inverse = c.matrix_parent_inverse.copy(); kids(c, d)
    kids(root, r); return r
def area(loc, target, size, power, color=(1, 1, 1), shape=None, spread=math.pi):
    d = bpy.data.lights.new('a', 'AREA'); d.energy = power; d.color = color; d.spread = spread
    if shape: d.shape = 'RECTANGLE'; d.size, d.size_y = size
    else: d.size = size
    o = bpy.data.objects.new('a', d); bpy.context.collection.objects.link(o); o.location = loc; o.rotation_euler = (Vector(target) - Vector(loc)).to_track_quat('-Z', 'Y').to_euler(); return o
def sun(direction, power, angle=.01, color=(1, .95, .88)):
    d = bpy.data.lights.new('s', 'SUN'); d.energy = power; d.angle = angle; d.color = color; o = bpy.data.objects.new('s', d); bpy.context.collection.objects.link(o); o.rotation_euler = Vector(direction).to_track_quat('-Z', 'Y').to_euler(); return o
def camera(loc, target, lens=70, fstop=None, focus=None, shift=(0, 0), tall=(1, 0, 0), hero=(.84, -.19, -.02)):
    if TALL: lens *= tall[0]; shift = tall[1:]
    if HERO: lens *= hero[0]; shift = hero[1:]
    c = bpy.context.scene.camera
    if not c: c = bpy.data.objects.new('c', bpy.data.cameras.new('c')); bpy.context.collection.objects.link(c); bpy.context.scene.camera = c
    c.location = loc; c.rotation_euler = (Vector(target) - Vector(loc)).to_track_quat('-Z', 'Y').to_euler(); d = c.data; d.lens = lens; d.shift_x, d.shift_y = shift; d.clip_end = 5000; d.clip_start = .01
    if fstop: d.dof.use_dof = True; d.dof.aperture_fstop = fstop; d.dof.focus_distance = (Vector(focus or target) - Vector(loc)).length
    return c
def frames(name, total, pose):
    """pose(k, 0~1)을 부르며 그린다. 인자: at=0,.5 로 골라 보기 / part=0/2 로 나누기 / step=2"""
    out = os.path.join(HERE, 'out', name + ('-tall' if TALL else '-hero' if HERO else '') + ARG.get('tag', '')); os.makedirs(out, exist_ok=True)
    if 'at' in ARG: ks = [round(float(x) * (total - 1)) for x in ARG['at'].split(',')]
    else: ks = range(int(ARG.get('from', 0)), total, int(ARG.get('step', 2 if TALL else 1)))
    for k in ks:
        p = f'{out}/{k:03d}.png'
        if 'at' not in ARG and os.path.exists(p): continue
        t = time.time(); pose(k, k / max(1, total - 1)); bpy.context.scene.render.filepath = p; bpy.ops.render.render(write_still=True); print('FRAME', name, k, round(time.time() - t, 1), flush=True)
def mix(a, b, t): return a + (b - a) * t
def smooth(t, a=0, b=1): t = min(1, max(0, (t - a) / (b - a))); return t * t * (3 - 2 * t)
def variants(name):
    """여러 포기가 나란히 든 식물 모델을 낱개로 나눈다"""
    r = model(name); bpy.context.view_layer.update(); out = []
    for o in [c for c in r.children_recursive if c.type == 'MESH']:
        me = o.data.copy(); me.transform(o.matrix_world); P = np.empty(len(me.vertices) * 3, np.float32); me.vertices.foreach_get('co', P); P = P.reshape(-1, 3)
        if np.ptp(P[:, 0]) > 3 * max(np.ptp(P[:, 1]), np.ptp(P[:, 2])) and name == 'shrub_01': pass
        low = P[P[:, 2] < P[:, 2].min() + .1 * np.ptp(P[:, 2])].mean(0); P -= [low[0], low[1], P[:, 2].min()]; me.vertices.foreach_set('co', P.ravel()); out.append(me); o.hide_render = True
    return out
def place(me, loc, rot=(0, 0, 0), scale=1):
    o = bpy.data.objects.new('i', me); bpy.context.collection.objects.link(o); o.location = loc; o.rotation_euler = rot; o.scale = (scale,) * 3; return o
def rigid(o, kind, shape, **k):
    bpy.context.view_layer.objects.active = o; bpy.ops.object.select_all(action='DESELECT'); o.select_set(True); bpy.ops.rigidbody.object_add(type=kind); o.rigid_body.collision_shape = shape; o.rigid_body.use_margin = True; o.rigid_body.collision_margin = .001   # 기본 여백(4mm)이면 바닥에서 떠 보인다
    for a, b in k.items(): setattr(o.rigid_body, a, b)
def settle(objs, n=110):
    s = bpy.context.scene; rw = s.rigidbody_world; rw.point_cache.frame_end = n; rw.substeps_per_frame = 8
    for f in range(1, n + 1): s.frame_set(f)
    dg = bpy.context.evaluated_depsgraph_get(); M = [o.evaluated_get(dg).matrix_world.copy() for o in objs]; bpy.ops.rigidbody.world_remove()
    for o, m in zip(objs, M): o.matrix_world = m
def clear(m, tint=(1, 1, 1)):
    """유리·물·얼음: 그림자 광선은 통과시켜 속이 까맣게 보이지 않게 한다"""
    n = m.node_tree.nodes; out = next(x for x in n if x.type == 'OUTPUT_MATERIAL'); lp = node(m, 'LightPath'); t = node(m, 'BsdfTransparent'); t.inputs[0].default_value = (*tint, 1); mx = node(m, 'MixShader'); link(m, lp.outputs['Is Shadow Ray'], mx.inputs[0]); link(m, bsdf(m).outputs[0], mx.inputs[1]); link(m, t.outputs[0], mx.inputs[2]); link(m, mx.outputs[0], out.inputs[0]); return m
