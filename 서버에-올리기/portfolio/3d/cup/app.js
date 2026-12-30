import { scrollFilm, captions, won } from '../lib/reel.js?v=4';

const $ = id => document.getElementById(id), scroll = $('scroll');
const MENU = {
  latte: ['카페라떼', 5000, '280ml. 우유를 65도까지만 데워 단맛을 살렸습니다.', 'c4'],
  black: ['아메리카노', 4300, '280ml. 뒷맛이 깨끗해서 아침에 가장 많이 나갑니다.', 'c-black'],
  crema: ['룽고', 4000, '110ml. 에스프레소를 길게 내려 크레마가 두껍게 올라옵니다.', 'c-crema'],
};
let drink = 'latte'; const button = document.querySelector('#order button'), paint = captions();
$('drinks').insertAdjacentHTML('beforeend', Object.entries(MENU).map(([key, [name, price]]) => `<label><input type="radio" name="drink" value="${key}"${key === drink ? ' checked' : ''}>${name}<span>${won(price)}</span></label>`).join(''));
const choose = key => { drink = key; $('about').textContent = MENU[key][2]; button.textContent = `${MENU[key][0]} 주문하기`; };
$('drinks').onchange = e => choose(e.target.value);
$('order').onsubmit = e => { e.preventDefault(); button.textContent = '주문 완료 (시안입니다)'; };
choose(drink);
document.querySelector('header a[href="#order"]').onclick = e => { e.preventDefault(); scrollTo({ top: scroll.offsetHeight - innerHeight, behavior: 'smooth' }); };

scrollFilm({ section: scroll, canvas: $('stage'), frames: 180, hold: .88, stills: Object.fromEntries(Object.entries(MENU).map(([key, item]) => [key, item[3]])), picked: () => ({ [drink]: 1 }), onProgress: paint });
