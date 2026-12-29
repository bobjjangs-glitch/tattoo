import * as T from './lib/three.js';
import { createStage, loadFonts, ease, reduced } from './lib/stage.js';
import { makeCan, makeCup, makeSaucer, makeLetter, makeHouse, makeFloor, FLAVORS } from './lib/models.js';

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

/* 3D 작품 미리보기: 화면에 보일 때만 재생 */
if (!reduced) {
  const watcher = new IntersectionObserver(entries => { for (const { target, isIntersecting } of entries) { if (!isIntersecting) { target.pause(); continue; } target.src ||= target.dataset.src; target.play().catch(() => {}); } }, { threshold: .3 });
  for (const video of document.querySelectorAll('.piece video')) { video.addEventListener('playing', () => video.classList.add('on')); watcher.observe(video); }
}

/* 첫 화면 무대 */
await loadFonts(['400 100px "Bagel Fat One"', '톡탄'], ['700 40px "Pretendard Variable"', '유자두청포도탄산수355ml'], ['700 100px "Gowun Batang"', '서윤도현바다가보이는귤밭에서토요일오후시제주귀포0123456789.']);
const canvas = document.getElementById('showStage'), stage = createStage(canvas, { fov: 24, sun: 2.7, env: .62, sunAt: [-7, 10, 7], area: 11 });
if (stage) {
  const { scene, camera } = stage, links = [...document.querySelectorAll('#showLinks a')];
  const group = (...objects) => { const g = new T.Group(); g.add(...objects); scene.add(g); return g; };
  const cans = FLAVORS.map((flavor, i) => { const can = makeCan(flavor); can.position.set([0, 1.75, -1.55][i], 1.94, [.5, -1.1, -1.3][i]); can.rotation.y = Math.PI / 2 - [.25, .7, -.2][i]; return can; });
  const cup = makeCup(['latte']); cup.position.y = .12; cup.rotation.y = -.45;
  const letter = makeLetter(); letter.position.y = 1.2; letter.rotation.x = -.16;
  const house = makeHouse(); house.position.y = 1; house.dusk(.55);
  // 넓은 화면 / 세로 화면에서의 [x, z, 크기, 이름표 높이]
  const items = {
    soda: { object: group(...cans), wide: [-5.2, .9, .64], tall: [-1.02, -1.1, .36] },
    cup: { object: group(cup, makeSaucer()), wide: [-1.35, 2.1, .76], tall: [1, 3.1, .43] },
    letter: { object: group(letter), wide: [1.95, 2.3, .78], tall: [-1, 3.4, .42] },
    house: { object: group(house), wide: [5.7, -1.8, .43], tall: [.95, -1.9, .135] },
  };
  scene.add(makeFloor(.2, 80, '#7a5a00'));
  for (const [key, item] of Object.entries(items)) { item.link = links.find(a => a.dataset.work === key); item.lift = 0; item.on = false; item.link.onpointerenter = item.link.onfocus = () => { item.on = true; }; item.link.onpointerleave = item.link.onblur = () => { item.on = false; }; }

  const ray = new T.Raycaster(), point = new T.Vector2(), aim = [0, 0]; let hovered = null;
  const pick = e => { const { left, top, width, height } = canvas.getBoundingClientRect(); point.set((e.clientX - left) / width * 2 - 1, 1 - (e.clientY - top) / height * 2); ray.setFromCamera(point, camera); return Object.values(items).find(({ object }) => ray.intersectObject(object, true).length); };
  let waiting = false;
  canvas.addEventListener('pointermove', e => {
    aim[0] = e.offsetX / canvas.clientWidth - .5; aim[1] = e.offsetY / canvas.clientHeight - .5;
    if (waiting || e.pointerType === 'touch') return; waiting = true;
    setTimeout(() => { waiting = false; const next = pick(e) || null; if (next === hovered) return; if (hovered) { hovered.on = false; hovered.link.classList.remove('on'); } hovered = next; if (hovered) { hovered.on = true; hovered.link.classList.add('on'); } canvas.style.cursor = hovered ? 'pointer' : ''; }, 60);
  });
  canvas.addEventListener('click', e => { const item = pick(e); if (item) location.href = item.link.href; });

  let wide = true, x = 0, y = 0; const spot = new T.Vector3();
  stage.onResize = (w, h) => {
    wide = w / h > 1.05;
    for (const item of Object.values(items)) { const [px, pz, scale] = wide ? item.wide : item.tall; item.object.position.set(px, 0, pz); item.object.scale.setScalar(scale); item.size = scale; }
    camera.position.set(0, wide ? 5.6 : 8, wide ? 25 * Math.max(1, 1.62 / camera.aspect) : 20 * Math.max(1, .5 / camera.aspect));
    
  };
  stage.onFrame = (dt, time) => {
    x = ease(x, aim[0], 3, dt); y = ease(y, aim[1], 3, dt); camera.position.x = x * 2.2; camera.lookAt(0, (wide ? 3.55 : 1.75) + y * .3, 0);
    for (const [i, item] of Object.values(items).entries()) {
      item.lift = ease(item.lift, item.on ? 1 : 0, 7, dt);
      const idle = reduced ? 0 : Math.sin(time * .8 + i * 1.7) * .06; item.object.position.y = item.lift * .35; item.object.rotation.y = [-.05, 0, -.16, -.32][i] + idle + item.lift * .22;
      spot.set(item.object.position.x, 0, item.object.position.z + (i === 3 ? 7.4 : i === 0 ? 1.9 : i === 1 ? 1.75 : .7) * item.size).project(camera);
      const width = item.link.offsetWidth; item.link.style.transform = `translate(${(spot.x + 1) / 2 * canvas.clientWidth - width / 2}px,${(1 - spot.y) / 2 * canvas.clientHeight + 10}px)`;
    }
  };
  window.stage = stage; stage.start();
}
