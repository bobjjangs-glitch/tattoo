import { createStage, onDrag, loadFonts, ease, clamp, reduced } from '../lib/stage.js';
import { makeLetter } from '../lib/models.js';
import { seascape, branch } from '../lib/paint.js';

const $ = id => document.getElementById(id), DAY = new Date('2027-05-15T13:00:00+09:00');

/* 본문 그림 */
const draw = (name, w, h, paint) => { const canvas = document.querySelector(`[data-art=${name}]`); Object.assign(canvas, { width: w, height: h }); paint(canvas.getContext('2d')); };
draw('branch', 760, 520, c => { branch(c, 370, 270, 1.55, 3); });
draw('sea', 1100, 1300, c => { seascape(c, 1100, 1300, 11); branch(c, 150, 1160, 2, 5, .3); branch(c, 960, 1210, 1.7, 14); });

/* 달력 */
const first = new Date(2027, 4, 1).getDay(), cells = [...Array(first).fill(''), ...Array.from({ length: 31 }, (_, i) => i + 1)];
$('calendar').innerHTML = '<tr>' + [...'일월화수목금토'].map(d => `<th scope="col">${d}</th>`).join('') + '</tr>' + Array.from({ length: Math.ceil(cells.length / 7) }, (_, w) => '<tr>' + Array.from({ length: 7 }, (_, d) => { const n = cells[w * 7 + d] ?? ''; return `<td>${n === 15 ? '<b>15</b>' : n}</td>`; }).join('') + '</tr>').join('');
const days = Math.ceil((DAY - Date.now()) / 864e5);
$('dday').textContent = days > 0 ? `${days}일 뒤에 만나요.` : '함께해 주셔서 고맙습니다.';

/* 답장 */
let people = 1; const [less, more] = $('people').querySelectorAll('button');
const count = change => { people = clamp(people + change, 1, 9); $('people').querySelector('output').textContent = people + '명'; };
less.onclick = () => count(-1); more.onclick = () => count(1);
$('reply').onchange = e => { if (e.target.name === 'come') { $('people').hidden = e.target.value === '0'; $('sent').textContent = ''; } };
$('reply').onsubmit = e => { e.preventDefault(); $('sent').textContent = ($('reply').come.value === '1' ? `${people}명으로 적어 두었습니다. 그날 만나요.` : '전해 주신 마음 잘 간직하겠습니다.') + ' (시안이라 전송되지 않습니다)'; };

/* 봉투 */
await loadFonts(['700 100px "Gowun Batang"', '서윤도현바다가보이는귤밭에서토요일오후시제주귀포0123456789.']);
const stage = createStage($('stage'), { fov: 26, sun: 2.5, env: .62, sunAt: [-3, 4, 7], area: 4, exposure: 1.02 });
if (!stage) $('cover').classList.add('opening', 'opened');
else {
  const letter = makeLetter(); stage.scene.add(letter);
  let goal = 0, t = 0, x = 0, y = 0, aim = [0, 0];
  const open = () => { if (goal) return; goal = 1; $('cover').classList.add('opening'); };
  $('open').onclick = $('stage').onclick = open;
  $('stage').onkeydown = e => ['Enter', ' '].includes(e.key) && open();
  $('stage').addEventListener('pointermove', e => { aim = [e.offsetX / e.target.clientWidth - .5, e.offsetY / e.target.clientHeight - .5]; });
  onDrag($('stage'), () => {});
  stage.onFrame = (dt, time) => {
    t = reduced ? goal : Math.min(goal, t + dt / 4.6); letter.open(t);
    if (t >= 1) $('cover').classList.add('opened');
    x = ease(x, aim[1] * .28, 4, dt); y = ease(y, aim[0] * .5, 4, dt);
    const sway = reduced ? 0 : 1 - t * .7, wide = stage.aspect > 1;
    letter.rotation.set(x - .1 + Math.sin(time * .7) * .025 * sway, y + (1 - t) * -.22 + Math.sin(time * .5) * .05 * sway, (1 - t) * .035);
    const distance = wide ? 10.4 : 8.4 / Math.max(.42, stage.aspect) + 1.2, rise = Math.sin(clamp((t - .22) / .78) * Math.PI) * 1.05;
    stage.camera.position.set(0, .12 + rise, distance + rise * 2.2); stage.camera.lookAt(0, rise * .95 - .12, 0);
  };
  window.stage = stage; stage.openTo = v => { goal = t = v; }; stage.start();
}
