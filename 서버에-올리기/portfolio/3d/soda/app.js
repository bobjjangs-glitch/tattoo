import * as T from '../lib/three.js';
import { createStage, onDrag, loadFonts, clamp, ease, won, reduced } from '../lib/stage.js';
import { makeCan, makeFruit, FLAVORS } from '../lib/models.js';

const $ = id => document.getElementById(id);
const TASTES = { yuja: '고흥 유자 껍질의 쌉쌀함에 센 탄산을 넣었습니다. 단맛은 뒤에 조금만 남습니다.', jadu: '잘 익은 자두의 새콤한 속살 맛. 얼음을 넣으면 빛깔이 더 진해집니다.', podo: '알이 톡 터지는 청포도 맛. 세 가지 가운데 가장 부드럽고 달콤합니다.' };
const PRICE = 1900, FULL = 6;
let current = FLAVORS[0], swapTo = () => {};

/* 맛 고르기 */
$('flavors').append(...FLAVORS.map(flavor => {
  const button = Object.assign(document.createElement('button'), { textContent: flavor.name });
  button.onclick = () => flavor !== current && show(flavor);
  return button;
}));
function show(flavor) {
  current = flavor;
  for (const key of ['room', 'text', 'can', 'accent']) document.documentElement.style.setProperty('--' + key, flavor[key]);
  [...$('flavors').children].forEach((b, i) => b.setAttribute('aria-pressed', FLAVORS[i] === flavor));
  $('flavor').textContent = flavor.name + ' 탄산수';
  $('taste').textContent = TASTES[flavor.id];
  const word = $('word').parentElement;
  word.classList.add('swap');
  setTimeout(() => { $('word').textContent = flavor.name; word.style.fontSize = flavor.name.length > 2 ? 'min(33vw,60svh)' : ''; word.classList.remove('swap'); }, 230);
  swapTo(flavor);
}

/* 여섯 캔 담기 */
const picked = [];
$('counts').append(...FLAVORS.map(flavor => {
  const row = document.createElement('li');
  row.style.setProperty('--c', flavor.can);
  row.innerHTML = `<i></i><span>${flavor.name}</span><button aria-label="${flavor.name} 빼기">−</button><output>0</output><button aria-label="${flavor.name} 넣기">+</button>`;
  const [minus, plus] = row.querySelectorAll('button');
  minus.onclick = () => { picked.splice(picked.lastIndexOf(flavor), 1); pack(); };
  plus.onclick = () => { picked.push(flavor); pack(); };
  return row;
}));
$('crate').append(...Array.from({ length: FULL }, () => Object.assign(document.createElement('div'), { className: 'slot' })));
function pack() {
  [...$('crate').children].forEach((slot, i) => {
    const color = picked[i]?.can;
    if (!color) slot.replaceChildren();
    else if (slot.firstChild?.dataset.color !== color) { const can = document.createElement('span'); can.dataset.color = color; can.style.setProperty('--c', color); slot.replaceChildren(can); }
  });
  FLAVORS.forEach((flavor, i) => {
    const count = picked.filter(f => f === flavor).length, [minus, plus] = $('counts').children[i].querySelectorAll('button');
    $('counts').children[i].querySelector('output').textContent = count;
    minus.disabled = !count; plus.disabled = picked.length === FULL;
  });
  const left = FULL - picked.length;
  $('bag').textContent = picked.length;
  $('left').textContent = left ? `${left}캔 더 담을 수 있습니다` : '여섯 캔이 다 찼습니다';
  $('price').textContent = won(picked.length * PRICE);
  $('buy').disabled = left > 0; $('buy').textContent = '상자 닫기';
}
$('buy').onclick = () => { $('buy').textContent = '상자를 닫았습니다 (시안이라 결제는 없습니다)'; $('buy').disabled = true; };
pack(); show(current);

/* 3D */
await loadFonts(['400 100px "Bagel Fat One"', '톡탄'], ['700 40px "Pretendard Variable"', '유자두청포도탄산수355ml']);
const stage = createStage($('stage'), { fov: 26, sun: 2.6, env: .7, area: 6 });
if (stage) {
  const { scene, camera } = stage, bubbleCount = 340;
  const holder = new T.Group(); scene.add(holder);
  const sets = FLAVORS.map(flavor => {
    const group = new T.Group(), can = makeCan(flavor), fruits = Array.from({ length: 5 }, () => makeFruit(flavor.fruit));
    fruits.forEach((fruit, i) => { fruit.userData = { a: i * 1.26 + .5, r: 2.2 + (i % 2) * .75, y: [1.1, -1.35, .2, 1.7, -.6][i], s: [.95, 1.1, .6, .7, .85][i] }; fruit.scale.setScalar(fruit.userData.s); });
    group.add(can, ...fruits); group.visible = flavor === current; holder.add(group);
    return { flavor, group, can, fruits, y: 0 };
  });
  let active = sets[0], leaving = null, spin = Math.PI / 2 - .45, velocity = 0, held = false, gas = 0, burst = 0, tiltX = 0, tiltY = 0, pointer = [0, 0];

  // 거품: 평소에는 천천히 오르고, 터지면 캔 입구에서 솟구친다
  const bubbles = new T.InstancedMesh(new T.SphereGeometry(1, 20, 14), new T.MeshPhysicalMaterial({ color: '#fff', roughness: .02, transparent: true, opacity: .42, clearcoat: 1, depthWrite: false }), bubbleCount);
  bubbles.frustumCulled = false; scene.add(bubbles);
  const list = Array.from({ length: bubbleCount }, (_, i) => ({ p: new T.Vector3((Math.random() - .5) * 13, (Math.random() - .5) * 9, (Math.random() - .5) * 5 - 1), v: new T.Vector3(), size: .02 + Math.random() ** 3 * .11, calm: i < 90 }));
  for (const b of list) if (!b.calm) b.p.y = 99;
  const o = new T.Object3D();

  swapTo = flavor => { leaving = active; active = sets.find(s => s.flavor === flavor); active.group.visible = true; active.y = -8; spin = Math.PI / 2 - .45; velocity = 0; };
  onDrag($('stage'), dx => { velocity = dx * .5; spin += dx * .008; });
  $('stage').addEventListener('pointermove', e => { pointer = [e.offsetX / e.target.clientWidth - .5, e.offsetY / e.target.clientHeight - .5]; });

  const press = e => { e.preventDefault(); held = true; };
  const release = () => {
    if (!held) return; held = false;
    if (gas > .12) { burst = gas; const mouth = new T.Vector3(0, 1.95, 0).applyEuler(holder.rotation).add(holder.position); for (const b of list) if (!b.calm && Math.random() < gas) { const a = Math.random() * 7, r = Math.random() * (1.6 + gas * 1.6); b.p.copy(mouth); b.v.set(Math.cos(a) * r, 4 + Math.random() * 7 * gas, Math.sin(a) * r); } }
    gas = 0;
  };
  const shake = $('shake');
  shake.addEventListener('pointerdown', press); addEventListener('pointerup', release); addEventListener('pointercancel', release);
  shake.addEventListener('keydown', e => ['Enter', ' '].includes(e.key) && press(e)); shake.addEventListener('keyup', release); shake.addEventListener('blur', release);

  stage.onResize = () => { const tall = stage.aspect < 1; camera.position.set(0, tall ? -.9 : 0, tall ? 17.5 : 13); camera.lookAt(0, tall ? -.9 : -.05, 0); };
  stage.onFrame = (dt, time) => {
    const still = reduced ? 0 : 1;
    gas = clamp(gas + (held ? dt * .75 : 0)); burst = ease(burst, 0, 3, dt); shake.style.setProperty('--gas', gas);
    velocity = ease(velocity, 0, 2.6, dt); spin += (velocity * .5 + .16 * still) * dt;
    tiltX = ease(tiltX, pointer[1] * .3, 5, dt); tiltY = ease(tiltY, pointer[0] * -.25, 5, dt);
    const shiver = held ? Math.sin(time * 46) * (.05 + gas * .16) : 0;
    holder.position.set(shiver, Math.sin(time * 1.1) * .09 * still + burst * .9, 0);
    holder.rotation.set(.12 + tiltX, 0, -.17 + tiltY + shiver * .7);
    active.y = ease(active.y, 0, 5, dt);
    if (leaving && leaving !== active) { leaving.y += (6 + leaving.y * 5) * dt; if (leaving.y > 8) { leaving.group.visible = false; leaving = null; } }
    for (const set of sets) if (set.group.visible) {
      set.group.position.y = set.y; set.can.rotation.y = spin;
      set.fruits.forEach((fruit, i) => { const { a, r, y } = fruit.userData, angle = a + time * .1 * still + spin * .12, wide = Math.min(1, stage.aspect * 1.05); fruit.position.set(Math.cos(angle) * r * (1 + burst * .6) * wide, y + Math.sin(time * .8 + i) * .12 * still, Math.sin(angle) * r * .8); fruit.rotation.set(1.1 + i + time * .22 * still, i * 2 + spin * .3, .4); });
    }
    list.forEach((b, i) => {
      if (b.calm) { b.p.y += (.25 + b.size * 6 + gas * 3) * dt * still; if (b.p.y > 4.6) b.p.set((Math.random() - .5) * 13, -4.6, (Math.random() - .5) * 5 - 1); }
      else if (b.p.y < 50) { b.v.y -= 7.5 * dt; b.p.addScaledVector(b.v, dt); if (b.p.y < -6) b.p.y = 99; }
      o.position.copy(b.p); o.scale.setScalar(b.size); o.updateMatrix(); bubbles.setMatrixAt(i, o.matrix);
    });
    bubbles.instanceMatrix.needsUpdate = true;
  };
  window.stage = stage; stage.start();
}
