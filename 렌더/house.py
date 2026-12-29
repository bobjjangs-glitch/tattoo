from kit import *
import bmesh
s = setup(1600, 900, 110, None, 1, bounces=9, exposure=0); random.seed(12); np.random.seed(12); W = s.world.node_tree; sky = W.nodes.new('ShaderNodeTexSky')
for k in ('MULTIPLE_SCATTERING', 'NISHITA'):
    try: sky.sky_type = k; break
    except TypeError: pass
W.links.new(sky.outputs[0], W.nodes['Background'].inputs[0]); sky.sun_size = math.radians(1.2)
conc = scan('concrete_wall_006', .22, box=True, coord='Object', value=1.7, sat=.25, nor=.7); plas = scan('white_plaster_02', .3, box=True, coord='Object', value=1.3, sat=.15, nor=.5); oak = scan('oak_veneer_01', .5, box=True, coord='Object', value=.8); deck = scan('wood_floor_deck', .32, box=True, coord='Object', value=1.15, sat=.42); pav = scan('concrete_floor_02', .2, box=True, coord='Object', value=1.15, sat=.5); black = mat('black', (.018, .018, .02), .38, .6); lin = mat('linen', (.72, .67, .58), .9, Sheen_Weight=.3)
glass = mat('glass', (.93, .97, .96), .0, 0, Transmission_Weight=1, IOR=1.45); clear(glass, (.9, .94, .93)); rug = mat('rug', (.42, .36, .3), .95)
B = lambda n, x0, x1, y0, y1, z0, z1, m, bv=.012: box(n, (x1 - x0, y1 - y0, z1 - z0), ((x0 + x1) / 2, (y0 + y1) / 2, (z0 + z1) / 2), m, bv, 2)
# 1층: 바다(+y)와 마당(-y) 양쪽이 유리. 2층은 앞으로 2m 나온다
B('slab', -9.4, 9.4, -4.6, 5.2, -.35, .12, pav, .02); B('wallL', -8, -7.7, -3, 4.2, .12, 3.1, conc); B('core', 3.4, 7.8, 1.2, 4.2, .12, 3.1, oak); B('wallR', 7.8, 8.1, -3, 4.2, .12, 3.1, conc)
B('roof1', -9.2, 9.2, -4.5, 5, 3.1, 3.42, plas, .015); B('ceil', -7.7, 7.8, -3, 4.2, 3.06, 3.1, oak, 0); B('floorin', -7.7, 7.8, -3, 4.2, .12, .135, oak, 0)
B('up_floor', -4.2, 9.6, -6.4, 3.6, 3.42, 3.7, plas, .015); B('up_roof', -4.6, 10, -6.8, 4, 6.5, 6.82, plas, .015); B('upL', -4.2, -3.9, -5.4, 3.6, 3.7, 6.5, conc); B('upR', 9.2, 9.5, -5.4, 3.6, 3.7, 6.5, plas); B('up_ceil', -3.9, 9.2, -5.4, 3.6, 6.46, 6.5, oak, 0); B('up_in', -3.9, 9.2, 3.3, 3.6, 3.7, 6.5, plas)
B('col', 9.0, 9.35, -6.2, -5.85, .12, 3.42, conc)
def glazing(x0, x1, y, z0, z1, n):
    B('gl', x0, x1, y - .012, y + .012, z0, z1, glass, 0)
    for i in range(n + 1): x = mix(x0, x1, i / n); B('mu', x - .025, x + .025, y - .05, y + .05, z0, z1, black, .004)
    B('tr', x0, x1, y - .05, y + .05, z1 - .05, z1, black, .004); B('tr', x0, x1, y - .05, y + .05, z0, z0 + .05, black, .004)
glazing(-7.7, 7.8, -3, .135, 3.06, 7); glazing(-7.7, 3.4, 4.2, .135, 3.06, 5); glazing(-3.9, 4.6, -5.3, 3.7, 6.46, 4)
for i in range(38): x = 4.7 + i * .12; B('lou', x, x + .05, -5.5, -5.36, 3.7, 6.46, oak, .004)
B('rail', -4.1, 9.5, -6.34, -6.31, 3.75, 4.7, glass, 0)
# 커튼과 가구
for x0, x1, y, z0, z1 in ((-7.6, -6.3, -2.7, .14, 3.05), (-3.8, -2.6, -5.0, 3.7, 6.45), (3.4, 4.5, -5.0, 3.7, 6.45)):
    n = 160; V = [(mix(x0, x1, i / n), y + .07 * math.sin(i * .55) + .02 * math.sin(i * 1.7), z) for z in (z0, z1) for i in range(n + 1)]; mesh('curtain', V, [(i, i + 1, n + 2 + i, n + 1 + i) for i in range(n)], lin)
B('sofa', -5.6, -2.4, 1.2, 2.2, .14, .52, lin, .08); B('sofab', -5.6, -2.4, 1.95, 2.25, .5, .95, lin, .09); B('sofaa', -5.7, -5.4, 1.2, 2.2, .3, .75, lin, .08)
for i in range(3): B('cush', -5.35 + i, -4.4 + i, 1.15, 1.95, .5, .68, lin, .08)
B('rug', -6, -1.8, -1.2, 1.7, .135, .15, rug, 0); model('coffee_table_round_01', (-4, -.1, .15), .9); model('modern_arm_chair_01', (-1.7, .2, .14), 1, (0, 0, -1.2)); model('modern_arm_chair_01', (-6.4, -.4, .14), 1, (0, 0, 1.6))
B('table', .4, 3, -.6, .5, .84, .9, oak, .01)
for x in (.55, 2.85):
    for y in (-.45, .35): B('leg', x - .03, x + .03, y - .03, y + .03, .14, .84, black, .004)
for i in range(4):
    for y in (-.95, .85): B('ch', .55 + i * .6, 1.0 + i * .6, y - .2, y + .2, .55, .6, black, .02); B('cb', .55 + i * .6, 1.0 + i * .6, y + (.17 if y > 0 else -.2), y + (.2 if y > 0 else -.17), .6, 1.0, black, .01)
B('isl', 4, 7, -1.3, -.4, .14, 1.06, conc, .01); B('bed', .2, 2.3, -.6, 2.6, 3.72, 4.2, lin, .1); B('bedh', .1, 2.4, 2.6, 2.75, 3.72, 5, oak, .02)
# 조명: 해가 지면 켜진다
lamps = []
def lamp(loc, w, col=(1, .74, .46), size=.5): o = area(loc, (loc[0], loc[1], loc[2] - 1), size, 1, col); o.data['w'] = w; o.visible_camera = o.visible_glossy = o.visible_transmission = False; lamps.append(o)
for x in (-5.6, -2.6, .4, 3): lamp((x, -.8, 3.0), 62, size=1.2); lamp((x, 2.4, 3.0), 42, size=1.2)
for x in (-2.4, 1, 4, 7): lamp((x, -1.4, 6.4), 58, size=1.2)
for x in (-7, -3.5, 0, 3.5, 7): lamp((x, -3.9, 3.05), 9, size=.12)
glow = mat('glow', (1, .8, .55), .5); bsdf(glow).inputs['Emission Color'].default_value = (1, .62, .3, 1)
for i in range(3): bpy.ops.mesh.primitive_uv_sphere_add(radius=.14, location=(1 + i * .7, -.05, 2.05)); o = bpy.context.object; o.data.materials.append(glow); o.data.polygons.foreach_set('use_smooth', [True] * len(o.data.polygons)); B('cord', 1 + i * .7 - .005, 1 + i * .7 + .005, -.055, -.045, 2.18, 3.06, black, 0)
# 수영장과 데크
px0, px1, py0, py1 = -8.6, 3.2, -11.4, -7.6; B('deck1', -9.6, 4.6, -7.6, -4.6, -.3, .06, deck, .01); B('deck2', 3.2, 9.4, -11.8, -7.6, -.3, .06, deck, .01); B('cop1', px0 - .5, px1, py0 - .45, py0, -1.6, .05, pav, .01); B('cop2', px0 - .5, px0, py0 - .45, py1, -1.6, .05, pav, .01); tile = mat('tile', (.32, .56, .55), .3); br = node(tile, 'TexBrick'); br.offset = 0; br.inputs['Scale'].default_value = 4; br.inputs['Color1'].default_value = (.24, .52, .52, 1); br.inputs['Color2'].default_value = (.32, .6, .58, 1); br.inputs['Mortar'].default_value = (.5, .66, .62, 1); br.inputs['Mortar Size'].default_value = .012; br.inputs['Brick Width'].default_value = .5; br.inputs['Row Height'].default_value = .5; tco = node(tile, 'TexCoord'); link(tile, tco.outputs['Object'], br.inputs[0]); link(tile, br.outputs[0], bsdf(tile).inputs['Base Color'])
B('pf', px0, px1, py0, py1, -1.6, -1.45, tile, 0); B('p1', px0, px1, py1 - .02, py1, -1.5, -.02, tile, 0); B('p2', px0, px1, py0, py0 + .02, -1.5, -.02, tile, 0); B('p3', px0, px0 + .02, py0, py1, -1.5, -.02, tile, 0); B('p4', px1 - .02, px1, py0, py1, -1.5, -.02, tile, 0)
def watery(m, sc, st, dist):
    t = node(m, 'TexCoord'); n = node(m, 'TexNoise'); n.noise_dimensions = '4D'; n.inputs['Scale'].default_value = sc; n.inputs['Detail'].default_value = 5; b = node(m, 'Bump'); b.inputs['Strength'].default_value = st; b.inputs['Distance'].default_value = dist; link(m, t.outputs['Object'], n.inputs['Vector']); link(m, n.outputs[0], b.inputs['Height']); link(m, b.outputs[0], bsdf(m).inputs['Normal']); return n
wat = mat('wat', (.82, .96, .96), 0, 0, Transmission_Weight=1, IOR=1.33); w1 = watery(wat, 1.5, .35, .06); clear(wat, (.85, .96, .97)); plane('water', px1 - px0, py1 - py0, wat, ((px0 + px1) / 2, (py0 + py1) / 2, -.06))
for x, y in ((-10.6, -8), (-10.8, -1), (5, -12.8), (12, -9.5), (-3, -13), (11, 1)): lamp((x, y, 1.1), 26, size=.3)
pl = area((-2.7, -7.72, -.8), (-2.7, -11, -1.2), (9, .3), 1, (.62, .95, 1), shape=1); pl.data['w'] = 330; pl.visible_camera = pl.visible_glossy = pl.visible_transmission = False; lamps.append(pl)
for x, a in ((5.2, .12), (6.9, -.06)):
    B('lb', x - .36, x + .36, -10.8, -8.9, .3, .38, oak, .01); B('lc', x - .34, x + .34, -10.75, -9.35, .38, .5, lin, .05); o = B('lk', x - .34, x + .34, -.35, .35, -.06, .06, lin, .05); o.location = (x, -9.12, .72); o.rotation_euler = (.95, 0, 0)
    for y in (-10.6, -9.1): B('ll', x - .3, x + .3, y - .03, y + .03, .06, .3, black, .005)
model('outdoor_table_chair_set_01', (7.6, -5.4, .13), 1.15, (0, 0, .5))
# 땅, 바다, 식물
def ground(x, y):
    d = max(abs(x) - 24, abs(y + 3) - 17, 0); return -.3 - .0045 * d ** 2.1 + noise.noise(Vector((x * .07, y * .07, 2))) * min(1, max(0, (max(abs(x) - 10, abs(y + 3) - 10)) / 8)) * 1.1
gm = scan('aerial_grass_rock', .13, coord='Object', value=.72, sat=.8, tint=(.72, 1, .55)); gp = plane('land', 150, 130, gm, cuts=220); P = np.array([v.co[:] for v in gp.data.vertices])
for p in P: p[2] = ground(p[0], p[1]) - (3 if px0 - .4 < p[0] < px1 + .1 and py0 - .35 < p[1] < py1 + .1 else 0) - (.1 if abs(p[0]) < 9.3 and -7.6 < p[1] < 5 else 0)
gp.data.vertices.foreach_set('co', P.astype(np.float32).ravel()); gp.data.update()
sea = mat('sea', (.012, .06, .085), .07, 0, Specular_IOR_Level=.5); w2 = watery(sea, .16, .8, 1.1); plane('sea', 9000, 9000, sea, (0, 0, -14)); path = scan('concrete_floor_02', .3, coord='Object', value=.95, sat=.4)
for i in range(7): B('step', 11 + i * 1.5 - .6, 11 + i * 1.5 + .6, -9.2 - i * .5, -7.6 - i * .5, -.4, -.2 + ground(11 + i * 1.5, -8.4 - i * .5) + .33, path, .02)
gr = variants('grass_medium_01'); sh = variants('shrub_03') + variants('periwinkle_plant') + variants('shrub_02'); inside = lambda x, y: (-10 < x < 10 and -12.2 < y < 5.4)
cam_pts = [(-17, -26), (-14, -21), (-9, -20)]
n = 0
while n < int(ARG.get('grass', 15000)):
    x, y = random.uniform(-26, 24), random.uniform(-29, 9)
    if inside(x, y) or (10 < x < 21.5 and abs(y + 8.4 + (x - 11) / 3) < 1.1) or noise.noise(Vector((x * .16, y * .16, 7))) < -.28 + random.random() * .15: continue
    place(random.choice(gr), (x, y, ground(x, y) - .03), (0, 0, random.uniform(0, 6.28)), random.uniform(.7, 1.5)); n += 1
for x, y, k in [(random.uniform(-9.8, 9.8), random.choice((-12.9, -13.3, -13.8)), .9) for _ in range(60)] + [(random.choice((-10.4, -10.8, -11.2)), random.uniform(-12, 5), 1.3) for _ in range(80)] + [(random.uniform(-24, 24), random.uniform(-24, 8), 1.5) for _ in range(110)]:
    if not inside(x, y) and not (10 < x < 22 and -15 < y < -6.5): place(random.choice(sh), (x, y, ground(x, y) - .05), (0, 0, random.uniform(0, 6.28)), k * random.uniform(.7, 1.4))
tr = [('island_tree_01', -12.6, -4.5, 1.25, 1), ('island_tree_02', 12.4, -13.5, 1.3, 3), ('island_tree_01', 14.5, -2, 1.45, 4), ('tree_small_02', -14.5, 2.5, 1.4, 2), ('island_tree_02', -17, -13, 1.2, 5), ('tree_small_02', 13, 6, 1.5, 0), ('island_tree_01', -8.5, 9, 1.3, 2.2)]; roots = {}
for name, x, y, k, a in tr:
    loc = (x, y, ground(x, y) - .1); roots[name] = copy(roots[name], loc, (0, 0, a), k) if name in roots else model(name, loc, k, (0, 0, a))
def pose(k, t):
    # 앞 80장: 하늘에서 내려온다 / 뒤 40장: 자리를 잡고 오후 2시부터 밤 9시까지
    fly = min(1, k / 79); hour = 0 if k < 80 else (k - 79) / 40; d = smooth(hour, 0, 1) * .6 + hour * .4; el = mix(mix(27, 17, fly), -2.4, d); sky.sun_elevation = math.radians(el); sky.sun_rotation = math.radians(mix(mix(205, 232, fly), 300, d)); W.nodes['Background'].inputs[1].default_value = mix(.085, .6, smooth(d, .6, 1))
    on = smooth(d, .66, .97)
    for o in lamps: o.data.energy = o.data['w'] * on
    bsdf(glow).inputs['Emission Strength'].default_value = 14 * on
    for w in (w1, w2): w.inputs['W'].default_value = k * .045
    e = smooth(fly); yaw = mix(-1.05, -.30, e); r = mix(46, 23.5, smooth(fly, 0, .95)); z = mix(17, 2.7, smooth(fly, .02, .95)); tgt = Vector((mix(-1, .6, e), mix(-4, -3.6, e), mix(1.4, 2.75, e)))
    camera((tgt.x + math.sin(yaw) * r, tgt.y - math.cos(yaw) * r, z), tgt, 30, shift=(mix(-.17, -.06, e), .03), tall=(.56, mix(0, -.03, e), -.03)); s.view_settings.exposure = mix(0, .75, on)
frames('house', 120, pose)
