import * as T from '../lib/three.js';
import { createStage, onDrag, progressOf, smooth, mix, ease, clamp, won, reduced } from '../lib/stage.js';
import { makeHouse } from '../lib/models.js';

const $ = id => document.getElementById(id);

/* 세대 정보: 방의 [이름, x, y, 너비, 높이] */
const HOMES = [
  { name: '동쪽 집', facts: { 전용면적: '142.6㎡', '방 / 욕실': '3 / 2', 수영장: '8.1 × 2.1m', '해가 드는 시간': '오전 7시부터', 분양가: won(1480000000) }, rooms: [['거실', 0, 40, 330, 190], ['주방', 330, 40, 150, 190], ['서재', 480, 40, 160, 190, ], ['데크', 0, 230, 640, 45, 'deck'], ['수영장', 40, 295, 380, 80, 'pool']] },
  { name: '가운데 집', facts: { 전용면적: '156.2㎡', '방 / 욕실': '4 / 3', 수영장: '9.0 × 2.4m', '해가 드는 시간': '오전 9시부터', 분양가: won(1690000000) }, rooms: [['거실', 160, 40, 300, 190], ['침실', 0, 40, 160, 190], ['주방', 460, 40, 180, 110], ['욕실', 460, 150, 180, 80], ['데크', 0, 230, 640, 45, 'deck'], ['수영장', 110, 295, 420, 85, 'pool']] },
  { name: '서쪽 집', facts: { 전용면적: '149.8㎡', '방 / 욕실': '3 / 3', 수영장: '8.1 × 2.1m', '해가 드는 시간': '일몰까지', 분양가: won(1750000000) }, rooms: [['거실', 290, 40, 350, 190], ['주방', 130, 40, 160, 190], ['욕실', 0, 40, 130, 80], ['서재', 0, 120, 130, 110], ['데크', 0, 230, 640, 45, 'deck'], ['수영장', 230, 295, 380, 80, 'pool']] },
];
function showHome(index) {
  [...$('homes').children].forEach((b, i) => { b.setAttribute('aria-selected', i === index); b.tabIndex = i === index ? 0 : -1; });
  $('plan').innerHTML = HOMES[index].rooms.map(([name, x, y, w, h, kind = '']) => `<rect class="${kind}" x="${x}" y="${y}" width="${w}" height="${h}"/><text x="${x + w / 2}" y="${y + h / 2 + 6}">${name}</text>`).join('');
  $('facts').innerHTML = Object.entries(HOMES[index].facts).map(([key, value]) => `<div><dt>${key}</dt><dd>${value}</dd></div>`).join('');
}
$('homes').append(...HOMES.map(({ name }, i) => { const b = Object.assign(document.createElement('button'), { textContent: name, onclick: () => showHome(i) }); b.setAttribute('role', 'tab'); return b; }));
$('homes').onkeydown = e => { const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key]; if (!step) return; const next = ([...$('homes').children].indexOf(e.target) + step + HOMES.length) % HOMES.length; showHome(next); $('homes').children[next].focus(); };
showHome(0);

/* 시간 */
let hour = 14, chosen = 14;
const NOTES = [[16.5, '볕이 데크 끝까지 듭니다.'], [18.4, '해가 낮아지며 거실 안쪽까지 빛이 들어옵니다.'], [19.6, '바다 위로 노을이 번집니다.'], [22, '방마다 불이 켜지고 수영장이 밝아집니다.']];
function clock(value) {
  const h = Math.floor(value), half = value - h >= .5;
  $('moment').textContent = `오후 ${h - 12}시${half ? ' 반' : ''}`;
  $('light').textContent = NOTES.find(([until]) => value < until)[1];
}
$('hour').oninput = e => { chosen = +e.target.value; clock(chosen); };
clock(14);

const lines = [...document.querySelectorAll('.line')].map(el => ({ el, from: +el.dataset.from, to: +el.dataset.to }));
function paint(p) { for (const { el, from, to } of lines) { const on = smooth(p, from - .035, from) * (1 - smooth(p, to, to + .035)); el.style.setProperty('--on', on.toFixed(3)); el.style.setProperty('--vis', on > .02 ? 'visible' : 'hidden'); } }

const stage = createStage($('stage'), { fov: 26, sun: 3, env: .5, area: 15 });
if (!stage) { addEventListener('scroll', () => paint(progressOf($('scroll'))), { passive: true }); paint(0); }
else {
  const { scene, camera, light } = stage, house = makeHouse(), day = new T.Color('#fff3df'), gold = new T.Color('#ff9a4d'), moon = new T.Color('#8fb0ff');
  scene.add(house);
  let p = progressOf($('scroll')), turn = 0, velocity = 0;
  onDrag($('stage'), dx => { velocity = dx * .22; });
  stage.onFrame = dt => {
    const goal = progressOf($('scroll')), wide = stage.aspect > 1; p = reduced || !dt ? goal : ease(p, goal, 7, dt); paint(p);
    house.build(clamp(p / .68));
    hour = ease(hour, p > .7 ? chosen : 14, 5, dt || 1);
    const sunset = smooth(hour, 16.5, 19), night = smooth(hour, 19, 20.7), angle = mix(-.75, -1.9, clamp((hour - 14) / 5.6)), height = mix(11, 1.6, smooth(hour, 14, 19.4));
    light.position.set(Math.sin(angle) * 14, height, Math.cos(angle) * 14 + 3);
    light.color.lerpColors(day, gold, sunset).lerp(moon, night); light.intensity = mix(mix(3, 3.4, sunset), .5, night);
    scene.environmentIntensity = mix(mix(.55, .36, sunset), .13, night);
    house.dusk(smooth(hour, 17.6, 20.4));
    $('sunset').style.opacity = sunset; $('night').style.opacity = night;
    document.querySelector('.view').style.setProperty('--fg', sunset > .55 || night > .1 ? '#fff8ec' : '#26302f');
    velocity = ease(velocity, 0, 2.2, dt); turn = p > .7 ? turn + velocity * dt : ease(turn, 0, 4, dt);
    const orbit = mix(-1.05, -.42, smooth(p, 0, .7)), near = smooth(p, .42, .56) * (1 - smooth(p, .64, .74)), yaw = orbit + turn;
    const distance = mix(wide ? 36 : 58, wide ? 27 : 46, near), pitch = mix(mix(.5, .27, smooth(p, 0, .6)), .2, near);
    camera.position.set(Math.sin(yaw) * Math.cos(pitch) * distance, 2.4 + Math.sin(pitch) * distance, Math.cos(yaw) * Math.cos(pitch) * distance); camera.lookAt(0, 2.4, 0);
    const { clientWidth: w, clientHeight: h } = stage.renderer.domElement; camera.setViewOffset(w, h, wide ? -.13 * w : 0, wide ? -.02 * h : .06 * h, w, h);
  };
  window.stage = stage; stage.setHour = v => { $('hour').value = v; $('hour').oninput({ target: $('hour') }); }; stage.start();
}
