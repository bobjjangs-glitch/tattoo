import * as T from './three.js';
import { canLabel, citrusFace, coffeeTop, softDot, seascape, branch, canvasTexture, random } from './paint.js';
import { clamp, smooth } from './stage.js';

const lathe = (points, material, segments = 96) => new T.Mesh(new T.LatheGeometry(points.map(([x, y]) => new T.Vector2(x, y)), segments), material);
const shaded = object => { object.traverse(o => { if (o.isMesh && !o.userData.flat) o.castShadow = o.receiveShadow = true; }); return object; };
const matte = (color, roughness = .8, extra) => new T.MeshStandardMaterial({ color, roughness, ...extra });

/* ───────── 탄산 캔 ───────── */
export const FLAVORS = [
  { id: 'yuja', name: '유자', seed: 3, can: '#ffc21a', accent: '#ff8a00', pale: '#fff1b0', ink: '#174d2c', room: '#ffd23f', text: '#143d24', fruit: 'citrus' },
  { id: 'jadu', name: '자두', seed: 8, can: '#e8264f', accent: '#a50f3d', pale: '#ffb9c4', ink: '#fff4e6', room: '#ff6b84', text: '#4d0520', fruit: 'plum' },
  { id: 'podo', name: '청포도', seed: 5, can: '#7cc142', accent: '#3b8f3e', pale: '#e8f8b8', ink: '#12381f', room: '#b5e061', text: '#12381f', fruit: 'grape' },
];
export function makeCan(flavor) {
  const can = new T.Group(), rnd = random(flavor.seed);
  const paint = { metalness: .35, roughness: .34, clearcoat: .7, clearcoatRoughness: .25 };
  const metal = new T.MeshStandardMaterial({ color: '#d9dce0', metalness: 1, roughness: .24 });
  const body = new T.Mesh(new T.CylinderGeometry(1, 1, 2.95, 128, 1, true), new T.MeshPhysicalMaterial({ map: canLabel(flavor), ...paint }));
  body.position.y = 1.775;
  const neck = lathe([[1, 3.25], [.995, 3.31], [.97, 3.4], [.9, 3.58], [.865, 3.68], [.85, 3.74]], new T.MeshPhysicalMaterial({ color: flavor.can, ...paint }));
  const top = lathe([[.85, 3.74], [.845, 3.78], [.88, 3.82], [.885, 3.86], [.86, 3.885], [.83, 3.86], [.81, 3.76], [.77, 3.75], [.75, 3.78], [0, 3.78]], metal);
  const foot = lathe([[0, .16], [.55, .12], [.7, .02], [.76, 0], [.81, .03], [.95, .2], [1, .3]], metal);
  const tab = new T.Group();
  const ring = new T.Mesh(new T.TorusGeometry(.17, .045, 12, 40), metal); ring.scale.set(1, 1.25, .6); ring.position.y = -.12;
  const plate = new T.Mesh(new T.CylinderGeometry(.16, .16, .035, 40), metal); plate.rotation.x = Math.PI / 2; plate.position.y = .15;
  tab.add(ring, plate); tab.rotation.x = -Math.PI / 2; tab.position.set(0, 3.83, .08);
  const mouth = new T.Mesh(new T.TorusGeometry(.24, .014, 8, 48), metal); mouth.rotation.x = Math.PI / 2; mouth.scale.y = .75; mouth.position.set(0, 3.785, -.4);

  // 표면에 맺힌 물방울
  const drops = new T.InstancedMesh(new T.SphereGeometry(1, 12, 8), new T.MeshPhysicalMaterial({ color: '#fff', roughness: 0, metalness: 0, transparent: true, opacity: .34, clearcoat: 1, depthWrite: false }), 260);
  const o = new T.Object3D();
  for (let i = 0; i < 260; i++) {
    const a = rnd() * Math.PI * 2, size = .009 + Math.pow(rnd(), 3) * .034;
    o.position.set(Math.sin(a) * 1.001, .35 + rnd() * 2.85, Math.cos(a) * 1.001); o.rotation.set(0, a, 0); o.scale.set(size, size * (1 + rnd() * .7), size * .5); o.updateMatrix(); drops.setMatrixAt(i, o.matrix);
  }
  drops.userData.flat = true;
  const inner = new T.Group(); inner.add(body, neck, top, foot, tab, mouth, drops); inner.position.y = -1.94;
  can.add(inner); return shaded(can);
}
export function makeFruit(kind, rnd = random(2)) {
  const group = new T.Group();
  if (kind === 'citrus') {
    const face = new T.MeshPhysicalMaterial({ map: citrusFace(), roughness: .32, clearcoat: .6 }), peel = matte('#f7a600', .5);
    group.add(new T.Mesh(new T.CylinderGeometry(.62, .62, .16, 64), [peel, face, face]));
  } else if (kind === 'plum') {
    const g = new T.SphereGeometry(.55, 64, 48), p = g.attributes.position;
    for (let i = 0; i < p.count; i++) { const x = p.getX(i), y = p.getY(i), z = p.getZ(i), crease = Math.exp(-((Math.atan2(x, z) / .22) ** 2)) * .05, dip = Math.exp(-((Math.hypot(x, z) / .14) ** 2)) * (y > 0 ? .1 : 0), k = 1 - crease * 1.6; p.setXYZ(i, x * k, y * 1.05 - dip, z * k); }
    g.computeVertexNormals();
    const plum = new T.Mesh(g, new T.MeshPhysicalMaterial({ color: '#9c1238', roughness: .36, clearcoat: .75, clearcoatRoughness: .3, sheen: .7, sheenColor: new T.Color('#ff9ab5') }));
    const stem = new T.Mesh(new T.CylinderGeometry(.018, .025, .3, 8), matte('#5a4326')); stem.position.y = .6; stem.rotation.z = .25; group.add(plum, stem);
  } else {
    const skin = new T.MeshPhysicalMaterial({ color: '#a6d845', roughness: .2, clearcoat: .8, transparent: true, opacity: .94, emissive: '#5f8f12', emissiveIntensity: .25 });
    [[0, 0, 0], [.42, .1, .05], [.2, .4, .12], [-.2, .37, -.05], [.12, -.3, .22]].forEach(([x, y, z]) => { const m = new T.Mesh(new T.SphereGeometry(.27 + rnd() * .03, 40, 30), skin); m.position.set(x - .1, y, z); m.scale.y = 1.12; group.add(m); });
  }
  return shaded(group);
}

/* ───────── 커피잔 ───────── */
export const DRINKS = {
  espresso: { dark: '#4a230d', light: '#b06a2c', level: 1.0 },
  americano: { dark: '#24110a', light: '#4d260f', level: 1.12 },
  latte: { dark: '#a0632f', light: '#c48a50', art: true, level: 1.14 },
};
const bowl = y => .5 + .54 * Math.sin(clamp((y - .12) / 1.2) * Math.PI / 2) ** .8; // 높이별 잔 안쪽 반지름
export function makeCup(drinks = Object.keys(DRINKS), glaze = '#f6efe3') {
  const cup = new T.Group(), ceramic = new T.MeshPhysicalMaterial({ color: glaze, roughness: .3, clearcoat: .55, clearcoatRoughness: .2, side: T.DoubleSide });
  const outer = Array.from({ length: 28 }, (_, i) => { const y = .12 + 1.2 * i / 27; return [bowl(y) + .055, y]; });
  const inner = Array.from({ length: 28 }, (_, i) => { const y = 1.3 - 1.12 * i / 27; return [bowl(y), y]; });
  const wall = lathe([[0, .05], [.42, .05], [.44, 0], [.5, 0], [.53, .05], ...outer, [1.093, 1.345], [1.075, 1.362], [1.052, 1.345], ...inner, [0, .16]], ceramic, 128);
  const curve = new T.CatmullRomCurve3([[1.1, 1.12], [1.28, 1.2], [1.55, 1.06], [1.6, .78], [1.38, .5], [1.08, .4], [.87, .43]].map(([x, y]) => new T.Vector3(x, y, 0)));
  const handle = new T.Mesh(new T.TubeGeometry(curve, 80, .088, 20), ceramic); handle.scale.z = 1.5;
  const tops = Object.fromEntries(drinks.map(key => {
    const { level } = DRINKS[key];
    const disc = new T.Mesh(new T.CircleGeometry(bowl(level) + .006, 96), new T.MeshPhysicalMaterial({ map: coffeeTop(DRINKS[key]), roughness: .55, envMapIntensity: .35, specularIntensity: .5, transparent: true, opacity: 0 }));
    disc.rotation.x = -Math.PI / 2; disc.position.y = level; disc.visible = false; cup.add(disc); return [key, disc];
  }));
  cup.add(wall, handle); shaded(cup);
  cup.tops = tops;
  cup.pour = weights => { for (const [key, disc] of Object.entries(tops)) { disc.material.opacity = weights[key] || 0; disc.visible = disc.material.opacity > .01; } };
  cup.pour({ [drinks[0]]: 1 });
  return cup;
}
export const makeSaucer = (glaze = '#f6efe3') => shaded(lathe([[0, .06], [.5, .06], [.56, .09], [.62, .07], [1.2, .12], [1.66, .27], [1.72, .31], [1.7, .335], [1.62, .32], [1.18, .175], [.7, .13], [.6, .14], [.55, .12], [0, .12]].reverse(), new T.MeshPhysicalMaterial({ color: glaze, roughness: .3, clearcoat: .55, side: T.DoubleSide }), 128));
export function makeBeans(count, spread, seed = 6) {
  const g = new T.SphereGeometry(.13, 28, 20), p = g.attributes.position, rnd = random(seed);
  for (let i = 0; i < p.count; i++) { const x = p.getX(i), y = p.getY(i), z = p.getZ(i); const groove = y > 0 ? Math.exp(-(((z + Math.sin(x * 22) * .008) / .016) ** 2)) * .045 : 0; p.setXYZ(i, x * 1.45, (y > 0 ? y * .62 : y * .8) - groove, z); }
  g.computeVertexNormals();
  const beans = new T.InstancedMesh(g, new T.MeshPhysicalMaterial({ color: '#5a2d14', roughness: .42, clearcoat: .35 }), count), o = new T.Object3D(), tint = new T.Color();
  for (let i = 0; i < count; i++) { const [x, y, z] = spread(rnd, i); o.position.set(x, y, z); o.rotation.set(rnd() * .7 - .35 + (rnd() > .5 ? Math.PI : 0), rnd() * 7, rnd() * .6 - .3); o.scale.setScalar(.85 + rnd() * .35); o.updateMatrix(); beans.setMatrixAt(i, o.matrix); beans.setColorAt(i, tint.setHSL(.05, .5 + rnd() * .15, .75 + rnd() * .25)); }
  return shaded(beans);
}
export function makeSteam(count = 7) {
  const steam = new T.Group(), map = softDot('rgba(255,255,255,.55)');
  for (let i = 0; i < count; i++) { const s = new T.Sprite(new T.SpriteMaterial({ map, transparent: true, opacity: 0, depthWrite: false })); s.userData.offset = i / count; steam.add(s); }
  steam.update = (time, strength = 1) => steam.children.forEach((s, i) => { const t = (time * .13 + s.userData.offset) % 1; s.position.set(Math.sin(t * 5 + i * 1.7) * .26 * (t + .3), t * 1.9, Math.cos(i * 2.3) * .2); s.scale.setScalar(.35 + t * 1.1); s.material.opacity = Math.sin(t * Math.PI) * .3 * strength; });
  return steam;
}

/* ───────── 바닷가 집: build(0~1)로 지어지고 dusk(0~1)로 해가 진다 ───────── */
export function makeHouse() {
  const house = new T.Group(), parts = [], rnd = random(21);
  const white = matte('#f3efe7', .85), concrete = matte('#c9c3b8', .95), stone = matte('#a89a86', 1), wood = matte('#a86f42', .7), deckWood = matte('#c49a6c', .75), dark = matte('#2d2a28', .6);
  const glass = new T.MeshPhysicalMaterial({ color: '#bcd6dd', roughness: .05, metalness: .1, transparent: true, opacity: .28, side: T.DoubleSide });
  const lamp = new T.MeshStandardMaterial({ color: '#ffe3b0', emissive: '#ffb765', emissiveIntensity: 0 });
  const room = new T.MeshStandardMaterial({ color: '#ecdcc3', roughness: .9, emissive: '#ff9f4a', emissiveIntensity: 0 });
  const water = new T.MeshPhysicalMaterial({ color: '#3cb4bd', roughness: .06, clearcoat: 1, emissive: '#1aa6b4', emissiveIntensity: .1 });
  /** at: 등장 시점, from: 어디서 움직여 오는지 */
  const add = (geometry, material, [x, y, z], at, from = [0, 1.6, 0], span = .09) => { const m = new T.Mesh(geometry, material); m.position.set(x, y, z); house.add(m); parts.push({ m, home: m.position.clone(), from: new T.Vector3(...from), at, span }); return m; };
  const box = (w, h, d, material, at, when, from, r = 0) => add(r ? new T.RoundedBoxGeometry(w, h, d, 3, r) : new T.BoxGeometry(w, h, d), material, at, when, from);

  const ground = new T.Mesh(new T.RoundedBoxGeometry(19, 1, 14, 4, .14), matte('#d8c4a0', 1)); ground.position.y = -.5; house.add(ground);
  const lawn = new T.Mesh(new T.BoxGeometry(18.4, .06, 4), matte('#8f9f5f', 1)); lawn.position.set(0, .01, -4.7); house.add(lawn);

  box(12.4, .3, 7.2, concrete, [-1, .15, -1.2], .02, [0, -.6, 0]);                       // 기초
  for (const [x, z] of [[-6.6, 1.9], [-3.2, 1.9], [.4, 1.9], [4.4, 1.9], [-6.6, -4.2], [4.4, -4.2]]) box(.22, 2.7, .22, concrete, [x, 1.65, z], .1 + rnd() * .05, [0, -2.7, 0]); // 골조
  box(12.6, .28, 7.4, white, [-1, 3.12, -1.1], .2);                                      // 2층 바닥
  box(12, 2.68, .18, room, [-1, 1.64, -4.5], .28, [0, 0, -2]);                           // 1층 벽
  box(.2, 2.68, 5.4, white, [-7, 1.64, -1.8], .3, [-2, 0, 0]);
  box(3.1, 2.68, 5.6, stone, [3.5, 1.64, -1.7], .32, [2, 0, 0]);
  for (const x of [2.45, 2.2, 1.95]) box(.03, 2.6, .5, wood, [x - .1, 1.6, .9], .36, [0, 2, 0]);
  for (let i = 0; i < 12; i++) box(1.12, .13, .32, deckWood, [-6, .42 + i * .22, -3.8 + i * .3], .3 + i * .006, [0, 1, 0]); // 계단

  for (const [x, z] of [[-4.4, -4.3], [4.9, -4.3], [-4.4, 1.1], [4.9, 1.1]]) box(.18, 2.45, .18, concrete, [x, 4.5, z], .38, [0, 2, 0]);
  box(9.3, 2.4, .16, room, [.25, 4.46, -4.3], .42, [0, 0, -2]);                          // 2층
  box(.16, 2.4, 5.4, white, [-4.4, 4.46, -1.6], .44, [-2, 0, 0]);
  box(.16, 2.4, 5.4, white, [4.9, 4.46, -1.6], .44, [2, 0, 0]);
  for (let i = 0; i < 17; i++) box(.08, 2.4, .16, wood, [2.35 + i * .155, 4.46, 1.16], .48 + i * .003, [0, 2.4, 0]); // 나무 루버
  box(10.6, .26, 7.2, white, [.2, 5.8, -1.3], .52, [0, 3, 0]);                           // 지붕
  box(7, .08, 4.2, dark, [.2, 5.96, -1.5], .56, [0, 2, 0]);
  for (let i = 0; i < 3; i++) box(1.9, .07, 1.2, matte('#1d2b45', .25, { metalness: .4 }), [-1.9 + i * 2.1, 6.06, -1.5], .58, [0, 2, 0]);

  for (let i = 0; i < 4; i++) { box(2.02, 2.6, .05, glass, [-5.7 + i * 2.05, 1.62, 1.85], .6 + i * .01, [0, 0, 2]); box(.05, 2.66, .09, dark, [-6.72 + i * 2.05, 1.63, 1.87], .6, [0, 2, 0]); } // 유리
  for (let i = 0; i < 3; i++) { box(2.1, 2.3, .05, glass, [-3.25 + i * 2.15, 4.44, 1.1], .63 + i * .01, [0, 0, 2]); box(.05, 2.4, .09, dark, [-4.3 + i * 2.15, 4.45, 1.12], .63, [0, 2, 0]); }
  box(9.4, .7, .03, glass, [.2, 3.62, 2.5], .66, [0, 1, 0]);                             // 난간
  box(9.4, .04, .08, dark, [.2, 3.98, 2.5], .66, [0, 1, 0]);

  const fabric = matte('#e8dfd0', .95), clay = matte('#c4714d', .9);                     // 가구
  box(2.6, .4, .95, fabric, [-3, .58, -.6], .68, [0, 1.5, 0], .1); box(2.6, .62, .28, fabric, [-3, .9, -1.02], .68, [0, 1.5, 0], .1);
  box(1.2, .14, .7, wood, [-3, .52, .55], .69, [0, 1.5, 0], .04); box(1.6, 1.1, .06, clay, [-2.6, 1.95, -4.36], .7, [0, 1, 0]);
  box(2.4, .4, 2.6, fabric, [-1.4, 3.5, -2.4], .7, [0, 1.5, 0], .1); box(2.4, 1, .16, wood, [-1.4, 3.8, -3.9], .7, [0, 1.5, 0]);
  for (const [x, y, z] of [[-3, 2.55, .1], [-.3, 2.35, -1.6], [-.3, 2.55, -.2], [.9, 5.05, -1.4]]) add(new T.SphereGeometry(.2, 32, 20), lamp, [x, y, z], .7);
  box(8.4, .05, .05, lamp, [-2.8, 2.93, 1.7], .7, [0, 0, 0]); box(6.2, .05, .05, lamp, [-1.2, 5.62, .95], .7, [0, 0, 0]);

  for (let i = 0; i < 20; i++) box(.56, .12, 1.3, deckWood, [-6.6 + i * .6, .1, 2.85], .7 + i * .004, [0, .9, 0]);      // 데크
  box(8.6, .3, 2.6, white, [-2.2, .1, 4.9], .74, [0, -.7, 0]);                           // 수영장
  box(8.1, .04, 2.1, water, [-2.2, .27, 4.9], .8, [0, -.4, 0]);
  for (const x of [3.2, 4.5]) { box(.72, .1, 1.9, wood, [x, .34, 4.8], .82, [0, 1, 0]); box(.68, .12, 1.3, fabric, [x, .45, 5.05], .83, [0, 1, 0], .05); const back = box(.68, .12, .75, fabric, [x, .66, 4.12], .83, [0, 1, 0], .05); back.rotation.x = .7; }

  const foliage = ['#6f8752', '#5c7646', '#879a63'].map(c => matte(c, 1)), trunk = matte('#8a7055', 1); // 나무
  const tree = (x, z, s, at) => { const t = new T.Group(); const stem = new T.Mesh(new T.CylinderGeometry(.05, .09, 1.3, 10), trunk); stem.position.y = .65; t.add(stem);
    for (let i = 0; i < 16; i++) { const a = rnd() * 7, r = rnd() * .52, m = new T.Mesh(new T.IcosahedronGeometry(.3 + rnd() * .2, 3), foliage[i % 3]); m.position.set(Math.cos(a) * r, 1.35 + rnd() * .75, Math.sin(a) * r); m.scale.y = .8; t.add(m); }
    t.position.set(x, 0, z); t.scale.setScalar(s); house.add(t); parts.push({ m: t, home: t.position.clone(), from: new T.Vector3(), at, span: .1, grow: s }); };
  [[7.6, 1.2, 1.35], [7.1, 4.6, 1], [-8.3, 1.4, 1.2], [-8.1, 5.2, .9], [6.9, -4.6, 1.5], [-8.2, -4.4, 1.6], [1.6, -5.9, 1.1]].forEach(([x, z, s], i) => tree(x, z, s, .82 + i * .012));
  const cypress = (x, z, h, at) => { const m = new T.Mesh(new T.SphereGeometry(.42, 24, 24), foliage[1]); m.position.set(x, h / 2, z); const g = new T.Group(); m.scale.set(1, h / .84, 1); g.add(m); g.position.set(x * 0, 0, 0); house.add(g); parts.push({ m: g, home: new T.Vector3(), from: new T.Vector3(), at, span: .1, growY: true }); };
  [[8.4, -1.4, 3.4], [8.5, -2.6, 2.8], [5.9, 1.9, 1.5]].forEach(([x, z, h], i) => cypress(x, z, h, .86 + i * .015));
  for (let i = 0; i < 26; i++) { const g = new T.IcosahedronGeometry(.16 + rnd() * .16, 2); const m = add(g, i % 3 ? foliage[i % 3] : stone, [i % 2 ? 6.4 + rnd() * 2.2 : -8.8 + rnd() * 1.6, .1, -3 + rnd() * 9], .88 + rnd() * .04, [0, -.5, 0]); m.scale.y = .8; }

  shaded(house); house.traverse(o => { if ([glass, water, lamp].includes(o.material)) o.castShadow = false; });
  const glow = [[-3, 1.9, -.6, 60], [.6, 4.7, -1.4, 45], [-2.2, .6, 5, 6]].map(([x, y, z, power], i) => { const p = new T.PointLight(i === 2 ? '#4fe0e6' : '#ffab58', 0, 11, 1.8); p.position.set(x, y, z); p.userData.power = power; house.add(p); return p; });
  house.build = progress => { for (const { m, home, from, at, span, grow, growY } of parts) { const t = smooth(progress, at, at + span); m.visible = t > .002; if (grow) m.scale.setScalar(grow * t); else if (growY) m.scale.y = t; else m.position.copy(from).multiplyScalar(1 - t).add(home); } };
  house.dusk = t => { const on = smooth(t, .25, .8); lamp.emissiveIntensity = on * 5; room.emissiveIntensity = on * .75; glass.opacity = .28 - on * .16; water.emissiveIntensity = .08 + on * .75; for (const p of glow) p.intensity = on * p.userData.power; };
  house.build(1); house.dusk(0);
  return house;
}

/* ───────── 봉투와 편지 ───────── */
const paper = (draw, w = 1500, h = 1050, tint = '#f6efe1') => canvasTexture(w, h, c => {
  c.fillStyle = tint; c.fillRect(0, 0, w, h); draw?.(c, w, h);
  const rnd = random(9); for (let i = 0; i < 9000; i++) { c.globalAlpha = .035; c.fillStyle = rnd() > .5 ? '#fff' : '#6b5638'; c.fillRect(rnd() * w, rnd() * h, 1 + rnd() * 9, 1 + rnd() * 2); } c.globalAlpha = 1;
});
function flat(points, width, height, material) { // 봉투 면: 그림이 봉투 전체 좌표에 맞게 이어진다
  const shape = new T.Shape(points.map(([x, y]) => new T.Vector2(x, y))), g = new T.ExtrudeGeometry(shape, { depth: .008, bevelEnabled: false }), p = g.attributes.position, uv = g.attributes.uv;
  for (let i = 0; i < p.count; i++) uv.setXY(i, p.getX(i) / width + .5, p.getY(i) / height + .5);
  return new T.Mesh(g, material);
}
function band(points, width, material, twist = 0) { // 새틴 리본
  const curve = new T.CatmullRomCurve3(points.map(p => new T.Vector3(...p))), n = 90, pos = [], index = [];
  for (let i = 0; i <= n; i++) { const t = i / n, c = curve.getPoint(t), tangent = curve.getTangent(t), side = new T.Vector3(0, 0, 1).applyAxisAngle(tangent, Math.PI / 2 + twist * t).cross(tangent).normalize(); if (!twist) side.crossVectors(tangent, new T.Vector3(0, 0, 1)).normalize(); const w = width * (.5 + .05 * Math.sin(t * 9)); pos.push(c.x - side.x * w, c.y - side.y * w, c.z - side.z * w, c.x + side.x * w, c.y + side.y * w, c.z + side.z * w); if (i < n) { const a = i * 2; index.push(a, a + 1, a + 2, a + 1, a + 3, a + 2); } }
  const g = new T.BufferGeometry(); g.setAttribute('position', new T.Float32BufferAttribute(pos, 3)); g.setIndex(index); g.computeVertexNormals(); return new T.Mesh(g, material);
}
export function makeLetter({ names = ['서윤', '도현'], date = '2027. 5. 15' } = {}) {
  const W = 3.4, H = 2.36, w = W / 2, h = H / 2, letter = new T.Group();
  const art = canvasTexture(1500, 1050, (c, a, b) => { seascape(c, a, b); branch(c, 190, 900, 1.5, 3); branch(c, 1340, 930, 1.3, 5, .4); });
  const side = map => new T.MeshStandardMaterial({ map, roughness: .88 });
  const outside = side(art), inside = side(paper((c, a, b) => { c.globalAlpha = .9; for (let y = 60; y < b; y += 210) for (let x = (y % 420 ? 60 : 200); x < a; x += 290) branch(c, x, y, .5, x + y, x); c.globalAlpha = 1; }, 1500, 1050, '#eadfc6')), cream = side(paper());
  const back = flat([[-w, -h], [w, -h], [w, h], [-w, h]], W, H, inside);
  const front = flat([[-w, h], [-w, -h], [w, -h], [w, h], [.16, -.12], [0, -.2], [-.16, -.12]], W, H, outside); front.position.z = .07;

  const card = new T.Group();
  const face = canvasTexture(1400, 960, (c, a, b) => {
    seascape(c, a, b, 11); c.fillStyle = '#fbf6ea'; c.beginPath(); c.moveTo(150, 130); for (let i = 1; i <= 40; i++) c.lineTo(150 + 1100 * i / 40, 126 + Math.sin(i * 2.7) * 5); for (let i = 1; i <= 28; i++) c.lineTo(1250 + Math.sin(i * 3.1) * 5, 126 + 710 * i / 28); for (let i = 1; i <= 40; i++) c.lineTo(1250 - 1100 * i / 40, 836 + Math.sin(i * 2.2) * 5); for (let i = 1; i <= 28; i++) c.lineTo(150 + Math.sin(i * 3.3) * 5, 836 - 710 * i / 28); c.fill();
    branch(c, 130, 130, 1.05, 14, .4); branch(c, 1290, 840, 1.15, 17, .2);
    c.fillStyle = '#26443b'; c.textAlign = 'center'; c.font = '700 132px "Gowun Batang", serif'; c.fillText(names[0] + '  ' + names[1], a / 2, 470); c.font = '700 48px "Gowun Batang", serif'; c.fillText('바다가 보이는 귤밭에서', a / 2, 330); c.fillText(date + '  토요일 오후 1시', a / 2, 585); c.fillText('제주 서귀포', a / 2, 655);
  });
  const sheet = new T.Mesh(new T.BoxGeometry(3.12, 2.14, .018), [cream, cream, cream, cream, side(face), cream]); card.add(sheet); card.position.z = .035;

  const hinge = new T.Group(); hinge.position.set(0, h, .1); hinge.rotation.x = 0;
  const triangle = [[-w, 0], [0, -1.5], [w, 0]], shift = g => { const p = g.attributes.position, uv = g.attributes.uv; for (let i = 0; i < p.count; i++) uv.setXY(i, p.getX(i) / W + .5, (p.getY(i) + h) / H + .5); return g; };
  const flap = flat(triangle, W, H, outside), lining = flat(triangle, W, H, inside), edge = flat([[-w, 0], [0, -1.545], [w, 0]], W, H, cream); shift(flap.geometry); shift(lining.geometry); edge.position.z = -.006; lining.position.z = -.012; hinge.add(lining, edge, flap);

  const satin = new T.MeshPhysicalMaterial({ color: '#e9ddc8', roughness: .42, sheen: 1, sheenColor: new T.Color('#fff'), sheenRoughness: .3, side: T.DoubleSide });
  const ribbon = new T.Group(), strip = band([[-w - .02, -.32, .02], [-w, -.32, .13], [0, -.32, .15], [w, -.32, .13], [w + .02, -.32, .02]], .3, satin);
  ribbon.add(strip);
  const loop = s => band([[0, -.32, .19], [s * .28, -.1, .36], [s * .66, -.02, .4], [s * .84, -.22, .3], [s * .6, -.4, .22], [0, -.33, .22]], .2, satin);
  const tail = s => band([[0, -.33, .2], [s * .2, -.62, .28], [s * .36, -.92, .2], [s * .56, -1.3, .24]], .2, satin);
  const knot = new T.Mesh(new T.SphereGeometry(.13, 32, 20), satin); knot.scale.set(1, .85, .6); knot.position.set(0, -.33, .24);
  ribbon.add(loop(1), loop(-1), tail(1), tail(-1), knot);

  letter.add(back, card, front, hinge, ribbon); shaded(letter);
  letter.card = card;
  /** 0 묶인 봉투 → 1 편지가 앞으로 나온 상태 */
  letter.open = t => {
    const untie = smooth(t, 0, .26), lift = smooth(t, .22, .52), rise = smooth(t, .48, .78), forward = smooth(t, .72, 1);
    ribbon.position.set(untie * 1.5, -untie * 2.9, untie * 1.1); ribbon.rotation.set(untie * .5, 0, -untie * .9); ribbon.visible = untie < .995;
    hinge.rotation.x = -lift * Math.PI * 1.05; hinge.position.z = .1 - lift * .1;
    card.position.set(0, rise * 2.25 - forward * 2.0, .035 + forward * 1.5); card.rotation.x = -forward * .06;
  };
  letter.open(0);
  return letter;
}
/** 바닥 그림자만 받는 투명한 면 */
export function makeFloor(opacity = .22, size = 60, color = '#000') {
  const floor = new T.Mesh(new T.PlaneGeometry(size, size), new T.ShadowMaterial({ opacity, color })); floor.rotation.x = -Math.PI / 2; floor.receiveShadow = true; return floor;
}
