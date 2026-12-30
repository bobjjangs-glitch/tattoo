import { clamp, smooth, progressOf, reduced } from '../lib/reel.js';

const $ = id => document.getElementById(id), root = document.documentElement;
const size = matchMedia('(max-aspect-ratio:4/5)').matches ? 9 : 16, clip = name => `a/${name}${size}.mp4`;
const DAY = new Date('2027-05-15T13:00:00+09:00');

/* 매듭을 누르면 보자기가 풀리고, 카드 속 그림이 그대로 화면이 된다 */
const film = $('film'), scene = $('scene');
const arrive = () => { $('cover').classList.add('arrived'); root.classList.replace('wait', 'ready'); if (!reduced) { scene.classList.add('on'); scene.play().catch(() => {}); } };
root.classList.add('wait'); scrollTo(0, 0);
scene.poster = `a/hero${size}.webp`; film.src = clip('film'); scene.src = clip('loop');
if (reduced || location.hash) { scene.classList.add('on'); arrive(); }
$('untie').onclick = () => {
  if (film.classList.contains('on')) return film.currentTime = film.duration - .1;   // 한 번 더 누르면 건너뛴다
  scene.load(); film.play().then(() => film.classList.add('on')).catch(() => { scene.classList.add('on'); arrive(); });
  $('untie').firstElementChild.hidden = true;
};
film.onended = arrive;

/* 남은 시간과 달력 파일 */
const boxes = $('left').querySelectorAll('dd');
const tick = () => { const s = Math.max(0, Math.floor((DAY - Date.now()) / 1000)); [s / 86400, s / 3600 % 24, s / 60 % 60, s % 60].forEach((v, i) => boxes[i].textContent = Math.floor(v)); };
tick(); setInterval(tick, 1000);
const stamp = date => date.toISOString().replace(/[-:]|\.\d+/g, '');
$('save').href = URL.createObjectURL(new Blob([['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//freeweb//letter//KO', 'BEGIN:VEVENT', 'UID:seoyun-dohyun@freeweb', `DTSTAMP:${stamp(new Date())}`, `DTSTART:${stamp(DAY)}`, `DTEND:${stamp(new Date(+DAY + 3 * 36e5))}`, 'SUMMARY:서윤과 도현 결혼식', 'LOCATION:제주 바닷가 돌집', 'END:VEVENT', 'END:VCALENDAR'].join('\r\n')], { type: 'text/calendar' }));

/* 계절 이야기와 지도 길은 스크롤을 따라간다 */
const story = $('story'), acts = [...story.querySelectorAll('article')], map = document.querySelector('.map');
const follow = () => {
  const p = progressOf(story) * acts.length;
  acts.forEach((act, i) => { const t = p - i, last = i === acts.length - 1; act.style.setProperty('--show', smooth(t, i ? 0 : -1, i ? .1 : -.9)); act.style.setProperty('--open', reduced ? 1 : smooth(t, 0, .45)); act.style.setProperty('--say', smooth(t, .34, .55) * (last ? 1 : 1 - smooth(t, .98, 1.12))); });
  const { top, height } = map.getBoundingClientRect(); map.style.setProperty('--go', smooth(clamp((innerHeight * .85 - top) / height)));
};
addEventListener('scroll', follow, { passive: true }); addEventListener('resize', follow); follow();

/* 화면에 들어올 때 한 번 떠오르고, 저녁 영상은 보일 때만 돈다 */
const watch = (items, act, rootMargin = '0px 0px -12%') => { const eye = new IntersectionObserver(list => list.forEach(e => act(e, eye)), { rootMargin }); items.forEach(x => eye.observe(x)); };
const risers = [...document.querySelectorAll('.letter .words p, .date .words > *, .day h2, .day li, .way .words')];
risers.forEach(x => x.classList.add('rise')); document.querySelectorAll('.letter .words p').forEach((x, i) => x.style.transitionDelay = i * .22 + 's');
watch(risers, (e, eye) => { if (e.isIntersecting) { e.target.classList.add('seen'); eye.unobserve(e.target); } });
if (!reduced) watch([$('dusk'), scene], ({ target, isIntersecting }) => { if (target === scene && !root.classList.contains('ready')) return; if (isIntersecting) { target.src ||= clip('dusk'); target.play().catch(() => {}); } else target.pause(); }, '0px');

/* 답장 */
let people = 1; const [less, more] = $('people').querySelectorAll('button'), wrap = $('wrap');
const count = change => { people = clamp(people + change, 1, 9); $('people').querySelector('output').textContent = people + '명'; };
less.onclick = () => count(-1); more.onclick = () => count(1);
$('reply').onchange = e => { if (e.target.name === 'come') $('people').hidden = e.target.value === '0'; };
$('reply').addEventListener('focusin', () => { wrap.src ||= clip('send'); });
$('reply').onsubmit = e => {
  e.preventDefault(); wrap.src ||= clip('send'); wrap.play().catch(() => {}); $('reply-section').classList.add('done'); $('reply').inert = true;
  $('sent').textContent = $('reply').come.value === '1' ? `${people}명 자리를 비워 두겠습니다. 그날 만나요.` : '보내 주신 마음, 오래 간직하겠습니다.';
};

$('sound').onclick = async () => { const on = $('music').paused; on ? await $('music').play() : $('music').pause(); $('sound').setAttribute('aria-pressed', on); $('sound').textContent = on ? '음악 끄기' : '음악 켜기'; };
