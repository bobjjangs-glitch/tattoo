import { createReel, loadSet, clamp, reduced } from '../lib/reel.js';

const $ = id => document.getElementById(id), DAY = new Date('2027-05-15T13:00:00+09:00');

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

/* 봉투: 누르면 봉랍이 떨어지고 카드가 올라온다 */
const LAST = 109; let goal = 0, frame = 0, film;
const reel = createReel($('stage'), dt => {
  frame = reduced ? goal : Math.min(goal, frame + dt * 24);
  if (goal && frame >= LAST) $('cover').classList.add('opened');
  return [[film?.at(frame), 1]];
});
film = loadSet('f/' + (reel.tall ? 'tall' : 'wide'), LAST + 1, reel.tall ? 2 : 1, () => reel.draw(0));
const open = () => { goal = LAST; $('cover').classList.add('opening'); };
$('open').onclick = $('stage').onclick = open;
$('stage').onkeydown = e => ['Enter', ' '].includes(e.key) && open();
