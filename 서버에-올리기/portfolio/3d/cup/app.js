import * as T from '../lib/three.js';
import { createStage, onDrag, progressOf, clamp, smooth, mix, ease, won, reduced } from '../lib/stage.js';
import { makeCup, makeSaucer, makeBeans, makeSteam, makeFloor, DRINKS } from '../lib/models.js';

const $ = id => document.getElementById(id);
const MENU = {
  espresso: ['에스프레소', 3800, '30ml. 진하고 짧습니다. 물 한 잔을 같이 드립니다.'],
  americano: ['아메리카노', 4300, '280ml. 뒷맛이 깨끗해서 아침에 가장 많이 나갑니다.'],
  latte: ['카페라떼', 5000, '280ml. 우유를 65도까지만 데워 단맛을 살렸습니다.'],
};
let drink = 'espresso';
$('drinks').insertAdjacentHTML('beforeend', Object.entries(MENU).map(([key, [name, price]]) => `<label><input type="radio" name="drink" value="${key}"${key === drink ? ' checked' : ''}>${name}<span>${won(price)}</span></label>`).join(''));
const button = document.querySelector('.pay button');
const choose = key => { drink = key; $('about').textContent = MENU[key][2]; $('price').textContent = won(MENU[key][1]); button.textContent = '이 잔으로 주문'; };
$('drinks').onchange = e => choose(e.target.value);
$('order').onsubmit = e => { e.preventDefault(); button.textContent = '주문 완료 (시안)'; };
choose(drink);

const lines = [...document.querySelectorAll('.line')].map(el => ({ el, from: +el.dataset.from, to: +el.dataset.to }));
const view = document.querySelector('.view'), dark = new T.Color('#34422b'), butter = new T.Color('#f0d98c'), cream = new T.Color('#f3e6bf'), ink = new T.Color('#2a331f'), a = new T.Color(), b = new T.Color();
document.querySelector('header a[href="#order"]').onclick = e => { e.preventDefault(); scrollTo({ top: $('scroll').offsetHeight - innerHeight, behavior: 'smooth' }); };
function paint(p) {
  for (const { el, from, to } of lines) { const on = smooth(p, from - .05, from) * (1 - smooth(p, to, to + .05)); el.style.setProperty('--on', on.toFixed(3)); el.style.setProperty('--vis', on > .02 ? 'visible' : 'hidden'); }
  const day = smooth(p, .7, .84);
  view.style.setProperty('--bg', '#' + a.lerpColors(dark, butter, day).getHexString()); view.style.setProperty('--fg', '#' + b.lerpColors(cream, ink, day > .5 ? 1 : 0).getHexString());
}

const stage = createStage($('stage'), { fov: 27, sun: 2.7, env: .5, sunAt: [-5, 7, 4], area: 6 });
if (!stage) { document.body.classList.add('flat'); addEventListener('scroll', () => paint(progressOf($('scroll'))), { passive: true }); paint(0); }
else {
  const { scene, camera } = stage, set = new T.Group(), cup = makeCup(), steam = makeSteam();
  cup.position.y = .12; steam.position.y = 1.35;
  const beans = makeBeans(74, (rnd, i) => { const angle = i * 2.399, r = Math.sqrt(4.4 + 5.6 * i / 74); return [Math.cos(angle) * r, .09 + rnd() * .05, Math.sin(angle) * r]; });
  set.add(cup, makeSaucer(), steam); scene.add(set, beans, makeFloor(.32));
  // [구간, 카메라 각도(좌우), 높이각, 거리, 화면 속 잔의 가로·세로 위치]
  const KEYS = [[0, .5, .2, 9.2, -.21, .03], [.36, -.75, .42, 7.6, .2, 0], [.62, -1.5, 1.555, 11.4, -.2, 0], [.72, -1.5, 1.555, 11.4, -.2, 0], [.9, .55, .62, 9.6, .22, 0], [1, .55, .62, 9.6, .22, 0]];
  const TALL = [[0, .5, .24, 13.5, 0, -.14], [.36, -.75, .5, 12, 0, .12], [.62, -1.5, 1.555, 17.5, 0, .12], [.72, -1.5, 1.555, 17.5, 0, .12], [.9, .55, .62, 16, 0, .24], [1, .55, .62, 16, 0, .24]];
  let spin = 0, velocity = 0, p = progressOf($('scroll')); const amount = { espresso: 1 };
  onDrag($('stage'), dx => { velocity = dx * .35; });
  stage.onFrame = (dt, time) => {
    const goal = progressOf($('scroll')); p = reduced || !dt ? goal : ease(p, goal, 7, dt); paint(p);
    const keys = stage.aspect < 1 ? TALL : KEYS, i = Math.max(0, keys.findLastIndex(k => k[0] <= p)), from = keys[i], to = keys[Math.min(i + 1, keys.length - 1)], t = smooth(p, from[0], to[0] + 1e-6);
    const [, yaw, pitch, distance, x, y] = from.map((v, n) => mix(v, to[n], t));
    velocity = ease(velocity, 0, 2.4, dt); spin += velocity * dt; set.rotation.y = spin;
    camera.up.set(0, 1, 0); camera.position.set(Math.sin(yaw) * Math.cos(pitch) * distance, .65 + Math.sin(pitch) * distance, Math.cos(yaw) * Math.cos(pitch) * distance); camera.lookAt(0, .65, 0);
    const { clientWidth: w, clientHeight: h } = stage.renderer.domElement; camera.setViewOffset(w, h, x * w, y * h, w, h);
    const ring = smooth(p, .42, .62) * (1 - smooth(p, .76, .9)); beans.visible = ring > .01; beans.scale.setScalar(1.7 - ring * .7); beans.position.y = (1 - ring) * 3; beans.rotation.y = time * .02 + ring * .8; beans.material.transparent = true; beans.material.opacity = ring;
    for (const key in DRINKS) amount[key] = ease(amount[key] || 0, key === drink ? 1 : 0, 4.5, dt); cup.pour(amount);
    steam.update(reduced ? 3 : time, 1 - smooth(pitch, .9, 1.4) * .8);
  };
  window.stage = stage; stage.start();
}
