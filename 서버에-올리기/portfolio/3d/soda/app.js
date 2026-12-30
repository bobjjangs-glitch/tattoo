import { won, reduced, clamp } from '../lib/reel.js?v=4';

const $ = id => document.getElementById(id), PRICE = 1900, FULL = 6, tail = matchMedia('(max-aspect-ratio:4/5)').matches ? '-tall' : '';
const FLAVORS = [
  { id: 'lemon', name: '레몬', deep: '#3d3000', water: '#e0cc66', taste: '껍질째 짜서 끝이 쌉쌀합니다. 단맛은 아주 조금만 남겼습니다.' },
  { id: 'pome', name: '석류', deep: '#4b0510', water: '#ee7d70', taste: '붉은 알을 터뜨려 짠 새콤한 맛. 얼음을 넣으면 빛깔이 더 진해집니다.' },
  { id: 'lime', name: '라임', deep: '#123607', water: '#9fce62', taste: '갓 자른 라임의 산미. 셋 가운데 가장 가볍고 시원합니다.' },
];

/* 맛을 고르면 그 색 물속으로 캔이 빠진다 */
let current = null; const layers = {};
function layer(id) {
  if (layers[id]) return layers[id];
  const still = Object.assign(new Image(), { src: `a/s-${id}${tail}.webp`, alt: '' }), film = Object.assign(document.createElement('video'), { muted: true, playsInline: true, preload: 'auto', src: `a/v-${id}${tail}.mp4` });
  $('tanks').append(still, film); film.playbackRate = 1.15; return layers[id] = { still, film };
}
function show(flavor) {
  const old = current && layers[current.id], { still, film } = layer(flavor.id); current = flavor;
  for (const x of $('tanks').children) x.style.zIndex = 0;
  const finish = () => { if (current !== flavor) return; still.classList.add('on'); hide(); }, hide = () => old && [old.still, old.film].forEach(x => x.classList.remove('on'));
  if (reduced) finish(); else { still.classList.remove('on'); film.style.zIndex = 1; film.currentTime = 0; film.play().then(() => { film.classList.add('on'); setTimeout(hide, 450); }).catch(finish); film.onended = () => layer(FLAVORS[(FLAVORS.indexOf(flavor) + 1) % 3].id); film.onerror = finish; }
  document.documentElement.style.setProperty('--deep', flavor.deep); document.documentElement.style.setProperty('--water', flavor.water);
  [...$('flavors').children].forEach((button, i) => button.setAttribute('aria-pressed', FLAVORS[i] === flavor));
  $('flavor').textContent = flavor.name; $('taste').textContent = flavor.taste;
}
$('flavors').append(...FLAVORS.map(flavor => Object.assign(document.createElement('button'), { textContent: flavor.name, onclick: () => flavor !== current && show(flavor) })));

/* 뚜껑은 스크롤하면 천천히 다가온다 */
if (!reduced) addEventListener('scroll', () => { const { top, height } = $('open').getBoundingClientRect(); $('open').style.setProperty('--zoom', 1 + .2 * clamp((innerHeight - top) / (innerHeight + height))); }, { passive: true });

/* 여섯 캔 담기: 얼음 구멍 [가로, 세로]% */
const picked = [], SIZE = 17.8, SLOTS = [.265, .4985, .735].flatMap(x => [[x, .352]]).concat([.265, .4985, .735].map(x => [x, .667]));
$('counts').append(...FLAVORS.map(flavor => {
  const row = document.createElement('li');
  row.innerHTML = `<span>${flavor.name}</span><button aria-label="${flavor.name} 빼기">−</button><output>0</output><button aria-label="${flavor.name} 넣기">+</button>`;
  const [minus, plus] = row.querySelectorAll('button');
  minus.onclick = () => { picked.splice(picked.lastIndexOf(flavor), 1); pack(); };
  plus.onclick = () => { picked.push(flavor); pack(); };
  return row;
}));
$('crate').append(...SLOTS.map(([x, y]) => {   // 캔이 가득 찬 사진에서 그 자리만 동그랗게 보여 준다
  const slot = document.createElement('div'), d = SIZE / 100, h = d * 4 / 3;
  slot.style.cssText = `--d:${SIZE}%;--x:${x * 100}%;--y:${y * 100}%;--s:${100 / d}%;--px:${(x - d / 2) / (1 - d) * 100}%;--py:${(y - h / 2) / (1 - h) * 100}%`; return slot;
}));
function pack() {
  [...$('crate').children].forEach((slot, i) => { const flavor = picked[i]; slot.classList.toggle('in', !!flavor); if (flavor) slot.style.backgroundImage = `url(a/crate-${flavor.id}.webp)`; });
  FLAVORS.forEach((flavor, i) => { const row = $('counts').children[i], count = picked.filter(f => f === flavor).length, [minus, plus] = row.querySelectorAll('button'); row.querySelector('output').textContent = count; minus.disabled = !count; plus.disabled = picked.length === FULL; });
  const left = FULL - picked.length;
  $('bag').textContent = picked.length; $('left').textContent = left ? `${left}캔 더 담을 수 있습니다` : '여섯 캔이 다 찼습니다'; $('price').textContent = won(picked.length * PRICE);
  $('buy').disabled = left > 0; $('buy').textContent = '상자 닫기';
}
$('buy').onclick = () => { $('buy').textContent = '상자를 닫았습니다 (시안이라 결제는 없습니다)'; $('buy').disabled = true; };
new IntersectionObserver(([seen], watch) => { if (seen.isIntersecting) { watch.disconnect(); FLAVORS.forEach(({ id }) => { new Image().src = `a/crate-${id}.webp`; }); } }, { rootMargin: '100%' }).observe($('pack'));   // 캔 사진은 상자가 가까워지면 미리 받는다
pack(); show(FLAVORS[0]);
