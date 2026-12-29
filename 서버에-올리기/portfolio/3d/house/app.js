import { createReel, loadSet, captions, progressOf, ease, clamp, won, reduced } from '../lib/reel.js';

const $ = id => document.getElementById(id);

/* 세대 정보: 방의 [이름, x, y, 너비, 높이] */
const HOMES = [
  { name: '동쪽 집', facts: { 전용면적: '142.6㎡', '방 / 욕실': '3 / 2', 수영장: '11.8 × 3.8m', '해가 드는 시간': '오전 7시부터', 분양가: won(1480000000) }, rooms: [['거실', 0, 40, 330, 190], ['주방', 330, 40, 150, 190], ['서재', 480, 40, 160, 190, ], ['데크', 0, 230, 640, 45, 'deck'], ['수영장', 40, 295, 380, 80, 'pool']] },
  { name: '가운데 집', facts: { 전용면적: '156.2㎡', '방 / 욕실': '4 / 3', 수영장: '13.2 × 4.0m', '해가 드는 시간': '오전 9시부터', 분양가: won(1690000000) }, rooms: [['거실', 160, 40, 300, 190], ['침실', 0, 40, 160, 190], ['주방', 460, 40, 180, 110], ['욕실', 460, 150, 180, 80], ['데크', 0, 230, 640, 45, 'deck'], ['수영장', 110, 295, 420, 85, 'pool']] },
  { name: '서쪽 집', facts: { 전용면적: '149.8㎡', '방 / 욕실': '3 / 3', 수영장: '11.8 × 3.8m', '해가 드는 시간': '일몰까지', 분양가: won(1750000000) }, rooms: [['거실', 290, 40, 350, 190], ['주방', 130, 40, 160, 190], ['욕실', 0, 40, 130, 80], ['서재', 0, 120, 130, 110], ['데크', 0, 230, 640, 45, 'deck'], ['수영장', 230, 295, 380, 80, 'pool']] },
];
function showHome(index) {
  [...$('homes').children].forEach((b, i) => { b.setAttribute('aria-selected', i === index); b.tabIndex = i === index ? 0 : -1; });
  $('plan').innerHTML = HOMES[index].rooms.map(([name, x, y, w, h, kind = '']) => `<rect class="${kind}" x="${x}" y="${y}" width="${w}" height="${h}"/><text x="${x + w / 2}" y="${y + h / 2 + 6}">${name}</text>`).join('');
  $('facts').innerHTML = Object.entries(HOMES[index].facts).map(([key, value]) => `<div><dt>${key}</dt><dd>${value}</dd></div>`).join('');
}
$('homes').append(...HOMES.map(({ name }, i) => { const b = Object.assign(document.createElement('button'), { textContent: name, onclick: () => showHome(i) }); b.setAttribute('role', 'tab'); return b; }));
$('homes').onkeydown = e => { const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key]; if (!step) return; const next = ([...$('homes').children].indexOf(e.target) + step + HOMES.length) % HOMES.length; showHome(next); $('homes').children[next].focus(); };
showHome(0);

/* 앞 80장은 하늘에서 내려오는 길, 뒤 40장은 오후 4시부터 8시 반까지 */
const LAND = 79, LAST = 119, FROM = 16, TO = 20.5, START = .62;
const NOTES = [[17.2, '볕이 데크 끝까지 듭니다.'], [18.6, '해가 낮아지며 거실 안쪽까지 빛이 들어옵니다.'], [19.6, '바다 위로 노을이 번집니다.'], [24, '방마다 불이 켜지고 수영장이 밝아집니다.']];
let p = progressOf($('scroll')), hour = FROM, chosen = null, scrolled = p, film; const paint = captions(.035);
function clock(value) {
  const h = Math.floor(value), text = `오후 ${h - 12}시${value - h >= .5 ? ' 반' : ''}`;
  if ($('moment').textContent !== text) $('moment').textContent = text;
  const note = NOTES.find(([until]) => value < until)[1]; if ($('light').textContent !== note) $('light').textContent = note;
}
$('hour').oninput = e => { chosen = +e.target.value; };
const reel = createReel($('stage'), dt => {
  const goal = progressOf($('scroll')); if (Math.abs(goal - scrolled) > .004) { scrolled = goal; chosen = null; }   // 다시 스크롤하면 시간도 스크롤을 따른다
  p = reduced || !dt ? goal : ease(p, goal, 7, dt); paint(p);
  const target = chosen ?? FROM + clamp((goal - START) / (.96 - START)) * (TO - FROM); hour = reduced || !dt ? target : ease(hour, target, 6, dt);
  if (chosen === null) $('hour').value = hour; clock(hour);
  if (p < START) return [[film?.at(p / START * LAND), 1]];
  const at = LAND + (hour - FROM) / (TO - FROM) * (LAST - LAND), low = Math.floor(at / step) * step;
  return [[film?.at(low), 1], [film?.at(Math.min(LAST, low + step)), (at - low) / step]];   // 해가 지는 구간은 두 장을 섞어 부드럽게
});
const step = reel.tall ? 2 : 1;
film = loadSet('f/' + (reel.tall ? 'tall' : 'wide'), LAST + 1, step, () => reel.draw(0));
