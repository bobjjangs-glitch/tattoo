import { reduced } from './lib/reel.js';

/* 업종별 작품: 줄마다 크기를 바꾸고, 어떤 분류를 골라도 빈칸이 남지 않게 채운다 */
const works = [...document.querySelectorAll('.work')], filters = document.getElementById('workFilters');
function arrange(group) {
  const shown = works.filter(work => !(work.hidden = group !== 'all' && work.dataset.group !== group)), ROWS = [[7, 5], [4, 4, 4], [5, 7], [4, 4, 4]];
  for (let i = 0, row = 0; i < shown.length; row++) {
    const left = shown.length - i, spans = left === 1 ? [12] : left === 2 || left === 4 ? ROWS[row % 4].length === 2 ? ROWS[row % 4] : [6, 6] : left === 3 ? [4, 4, 4] : ROWS[row % 4];
    for (const span of spans) shown[i++].style.setProperty('--span', span);
  }
}
filters.onclick = ({ target }) => {
  const button = target.closest('button'); if (!button) return;
  for (const b of filters.children) b.setAttribute('aria-pressed', b === button);
  arrange(button.dataset.filter);
};
arrange('all');

/* 작품 영상: 화면에 보일 때만 재생 */
if (!reduced) {
  const watcher = new IntersectionObserver(entries => { for (const { target, isIntersecting } of entries) { if (!isIntersecting) { target.pause(); continue; } target.src ||= target.dataset.src; target.play().catch(() => {}); } }, { threshold: .3 });
  for (const video of document.querySelectorAll('.piece video, .work video')) { video.addEventListener('playing', () => video.classList.add('on')); watcher.observe(video); }
}

/* 첫 화면: 네 작품을 차례로 보여 준다. 이름에 마우스를 올리면 그 작품으로 바뀐다. */
const show = document.getElementById('show'), films = [...show.querySelectorAll('video')], links = [...show.querySelectorAll('nav a')], pause = document.getElementById('showPause');
let now = 0, stopped = reduced, seen = true;
const prepare = film => { if (film.dataset.src) { film.poster = film.dataset.poster; if (!reduced) film.src = film.dataset.src; delete film.dataset.src; } };
const run = () => { pause.textContent = stopped ? '영상 재생' : '영상 멈추기'; if (stopped || !seen || document.hidden) films[now].pause(); else films[now].play().catch(() => {}); };
function turn(i) {
  if (i !== now) { const old = films[now]; setTimeout(() => old !== films[now] && old.pause(), 900); films[i].currentTime = 0; }
  now = i; prepare(films[now]); show.dataset.now = document.body.dataset.show = films[now].dataset.work;
  films.forEach((film, k) => film.classList.toggle('on', k === now)); links.forEach((link, k) => { link.classList.toggle('on', k === now); link.style.setProperty('--at', 0); }); run();
}
films.forEach((film, i) => {
  film.addEventListener('ended', () => i === now && turn((i + 1) % films.length));
  film.addEventListener('timeupdate', () => { if (i !== now) return; const at = film.currentTime / film.duration || 0; links[i].style.setProperty('--at', at); if (at > .3) prepare(films[(i + 1) % films.length]); });
});
links.forEach((link, i) => { link.onpointerenter = e => e.pointerType === 'mouse' && i !== now && turn(i); link.onfocus = () => i !== now && turn(i); });
pause.onclick = () => { stopped = !stopped; prepare(films[now]); if (!films[now].src) films[now].src = `/portfolio/3d/${films[now].dataset.work}/hero.mp4`; run(); };
new IntersectionObserver(([entry]) => { seen = entry.isIntersecting; run(); }).observe(show);
document.addEventListener('visibilitychange', run);
turn(0);
