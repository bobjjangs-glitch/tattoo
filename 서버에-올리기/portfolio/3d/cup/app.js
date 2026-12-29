import { createReel, loadSet, captions, progressOf, clamp, ease, won, reduced } from '../lib/reel.js';

const $ = id => document.getElementById(id), LAST = 119, HOLD = .88;   // 마지막 12%는 잔을 고르는 동안 멈춰 있는다
const MENU = {
  latte: ['카페라떼', 5000, '280ml. 우유를 65도까지만 데워 단맛을 살렸습니다.'],
  black: ['아메리카노', 4300, '280ml. 뒷맛이 깨끗해서 아침에 가장 많이 나갑니다.'],
  crema: ['룽고', 4000, '110ml. 에스프레소를 길게 내려 크레마가 두껍게 올라옵니다.'],
};
let drink = 'latte', p = progressOf($('scroll')); const amount = { black: 0, crema: 0 }, paint = captions();
$('drinks').insertAdjacentHTML('beforeend', Object.entries(MENU).map(([key, [name, price]]) => `<label><input type="radio" name="drink" value="${key}"${key === drink ? ' checked' : ''}>${name}<span>${won(price)}</span></label>`).join(''));
const button = document.querySelector('.pay button');
const choose = key => { drink = key; $('about').textContent = MENU[key][2]; $('price').textContent = won(MENU[key][1]); button.textContent = '이 잔으로 주문'; };
$('drinks').onchange = e => choose(e.target.value);
$('order').onsubmit = e => { e.preventDefault(); button.textContent = '주문 완료 (시안)'; };
choose(drink);
document.querySelector('header a[href="#order"]').onclick = e => { e.preventDefault(); scrollTo({ top: $('scroll').offsetHeight - innerHeight, behavior: 'smooth' }); };

let film, cups = {};
const reel = createReel($('stage'), dt => {
  const goal = progressOf($('scroll')); p = reduced || !dt ? goal : ease(p, goal, 7, dt); const t = clamp(p / HOLD); paint(t * .94 + p * .06);
  for (const key in amount) amount[key] = ease(amount[key], key === drink && t > .97 ? 1 : 0, 6, dt);
  return [[film?.at(t * LAST), 1], ...Object.keys(amount).map(key => [cups[key]?.at(0), amount[key]])];
});
const tall = reel.tall ? '-tall' : '', redraw = () => reel.draw(0);
film = loadSet(`f/latte${tall}`, LAST + 1, reel.tall ? 2 : 1, redraw);
for (const key in amount) cups[key] = loadSet(`f/${key}${tall}`, 1, 1, redraw, LAST);
