import { createReel, loadSet, onDrag, ease, won, reduced } from '../lib/reel.js';

const $ = id => document.getElementById(id), PRICE = 1900, FULL = 6, TURN = 60;
const FLAVORS = [
  { id: 'lemon', name: '레몬', deep: '#4a3000', can: '#ffc21a', taste: '껍질째 짠 레몬의 쌉쌀함에 센 탄산을 넣었습니다. 단맛은 뒤에 조금만 남습니다.' },
  { id: 'pome', name: '석류', deep: '#4b0713', can: '#d3203a', taste: '붉은 알을 터뜨려 짠 새콤한 맛. 얼음을 넣으면 빛깔이 더 진해집니다.' },
  { id: 'lime', name: '라임', deep: '#0d3a12', can: '#3fa02b', taste: '갓 자른 라임의 싱그러운 산미. 세 가지 가운데 가장 가볍고 시원합니다.' },
];
let current = null, before = null, blend = 1, frame = 0, spin = 0;

/* 캔 돌리기 */
const reel = createReel($('stage'), dt => {
  spin = ease(spin, 0, 1.9, dt); frame += spin * dt; blend = ease(blend, 1, 7, dt); if (blend > .995) blend = 1;
  const turn = ((frame % TURN) + TURN) % TURN;
  return [[before && blend < 1 && before.set.at(turn), 1], [current?.set?.at(turn), before ? blend : 1]];
});
onDrag($('stage'), dx => { frame += dx * .075; spin = dx * 1.6; });

/* 맛 고르기 */
$('flavors').append(...FLAVORS.map(flavor => Object.assign(document.createElement('button'), { textContent: flavor.name, onclick: () => flavor !== current && show(flavor) })));
function show(flavor) {
  before = current; current = flavor; blend = before ? 0 : 1; spin = reduced ? 0 : 74;
  flavor.set ||= loadSet(`f/${flavor.id}${reel.tall ? '-tall' : ''}`, TURN, reel.tall ? 2 : 1, () => reel.draw(0));
  document.documentElement.style.setProperty('--deep', flavor.deep); document.documentElement.style.setProperty('--can', flavor.can);
  [...$('flavors').children].forEach((button, i) => button.setAttribute('aria-pressed', FLAVORS[i] === flavor));
  $('flavor').textContent = flavor.name + ' 탄산수'; $('taste').textContent = flavor.taste;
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
$('crate').append(...Array.from({ length: FULL }, () => document.createElement('div')));
function pack() {
  [...$('crate').children].forEach((slot, i) => { const flavor = picked[i]; slot.classList.toggle('in', !!flavor); if (flavor) slot.style.backgroundImage = `url(f/crate-${flavor.id}/000.webp)`; });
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
pack(); show(FLAVORS[0]);
