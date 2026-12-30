import { scrollFilm, captions, smooth, clamp, won } from '../lib/reel.js?v=4';

const $ = id => document.getElementById(id), HOLD = .84, tall = matchMedia('(max-aspect-ratio:4/5)').matches;

/* 거실의 시간: 네 장의 사진을 시각에 맞춰 섞는다 */
const HOURS = [[16, 'day', 'h4', '볕이 거실 바닥을 가로지릅니다.'], [18.5, 'sun', 'h4-sun', '해가 수평선에 닿고 돌벽이 붉어집니다.'], [19.5, 'dusk', 'h4-dusk', '바다가 먼저 어두워지고 난로에 불이 붙습니다.'], [20.5, 'night', 'h4-night', '고깃배 불빛과 달이 창에 들어옵니다.']];
const view = document.querySelector('.view'); let hour = 16, own = false; const paint = captions(.035);
const mixAt = value => { const i = Math.max(0, HOURS.findLastIndex(([h]) => h <= value)), next = HOURS[i + 1], now = { [HOURS[i][1]]: 1 }; if (next) now[next[1]] = smooth(value, HOURS[i][0], next[0]); return now; };
function clock(value) {
  const minutes = Math.round((value - 12) * 60 / 10) * 10, text = `오후 ${Math.floor(minutes / 60)}시${minutes % 60 ? ` ${minutes % 60}분` : ''}`;
  const note = HOURS.reduce((a, b) => Math.abs(b[0] - value) < Math.abs(a[0] - value) ? b : a)[3];
  if ($('moment').textContent !== text) $('moment').textContent = text; if ($('light').textContent !== note) $('light').textContent = note;
}
$('hour').oninput = e => { own = true; clock(hour = +e.target.value); };
clock(hour);
scrollFilm({
  section: $('scroll'), canvas: $('stage'), frames: 180, hold: HOLD, stills: Object.fromEntries(HOURS.map(([, key, file]) => [key, file])), picked: () => mixAt(hour),
  onProgress(p, goal) { paint(p); view.classList.toggle('inside', p > .36); view.classList.toggle('late', p > HOLD && hour > 18.9); if (goal < HOLD) own = false; if (!own) { const next = 16 + clamp((p - HOLD - .03) / (.97 - HOLD)) * 4.5; if (next !== hour) { $('hour').value = hour = next; clock(hour); } } },
});

/* 세 채: 언덕 사진에서 고르면 그 집으로 넘어간다 */
const HOMES = [
  { name: '동쪽 집', photo: 'h-east', at: [44, 56, 9], tall: [45, 60, 6], say: '수영장 끝에서 해가 올라옵니다.', facts: { 전용면적: '142.6㎡', '방과 욕실': '3개, 2개', 수영장: '11.8 × 3.8m', '해가 드는 시간': '오전 7시부터', 분양가: won(1480000000) } },
  { name: '가운데 집', photo: 'h-mid', at: [62.5, 36, 9], tall: [65, 45, 3.5], say: '한낮에도 처마 아래는 시원합니다.', facts: { 전용면적: '156.2㎡', '방과 욕실': '4개, 3개', 수영장: '13.2 × 4.0m', '해가 드는 시간': '오전 9시부터', 분양가: won(1690000000) } },
  { name: '서쪽 집', photo: 'h-west', at: [85, 26, 9], tall: [88, 37.5, 6], say: '노을이 물 위에 한 번 더 집니다.', facts: { 전용면적: '149.8㎡', '방과 욕실': '3개, 3개', 수영장: '11.8 × 3.8m', '해가 드는 시간': '일몰까지', 분양가: won(1750000000) } },
];
let current = 0; const tail = tall ? '-tall' : '';
$('photos').innerHTML = HOMES.map(({ name, photo }) => `<div><img src="a/${photo}${tail}.webp" alt="${name}과 수영장" loading="lazy"></div>`).join('');
$('pins').append(...HOMES.map((home, i) => { const b = document.createElement('button'), [x, y, h] = tall ? home.tall : home.at; b.innerHTML = `<span>${home.name}</span>`; b.style.cssText = `--x:${x}%;--y:${y}%;--h:${h}`; b.onclick = () => { show(i); $('home').scrollIntoView({ behavior: 'smooth' }); }; return b; }));
function show(i) {
  current = (i + HOMES.length) % HOMES.length; const home = HOMES[current];
  [...$('photos').children].forEach((x, k) => x.classList.toggle('on', k === current)); [...$('pins').children].forEach((x, k) => x.setAttribute('aria-current', k === current));
  $('name').textContent = home.name; $('say').textContent = home.say; $('facts').innerHTML = Object.entries(home.facts).map(([key, value]) => `<div><dt>${key}</dt><dd>${value}</dd></div>`).join('');
}
$('prev').onclick = () => show(current - 1); $('next').onclick = () => show(current + 1); show(0);
