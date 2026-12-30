/** 미리 렌더한 연속 사진을 끌기·스크롤에 맞춰 넘기는 재생기 */
export const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
export const clamp = (v, min = 0, max = 1) => Math.min(max, Math.max(min, v));
export const mix = (a, b, t) => a + (b - a) * t;
export const smooth = (v, from = 0, to = 1) => { const t = clamp((v - from) / (to - from)); return t * t * (3 - 2 * t); };
export const ease = (now, goal, speed, dt) => goal + (now - goal) * Math.exp(-speed * dt);
export const won = value => value.toLocaleString('ko-KR') + '원';
export const progressOf = section => { const { top, height } = section.getBoundingClientRect(); return clamp(-top / (height - innerHeight)); };

/** 사진 묶음. 처음에는 듬성듬성 받고 점점 촘촘하게 채워서 바로 움직일 수 있게 한다. */
export function loadSet(folder, count, step, onLoad, first = 0) {
  const list = Array.from({ length: Math.ceil(count / step) }), order = [...new Set([0, ...[8, 4, 2, 1].flatMap(gap => list.map((_, i) => i).filter(i => i % gap === 0))])];
  let next = 0;
  const load = async () => {
    while (next < order.length) {
      const i = order[next++], image = new Image(); image.src = `${folder}/${String(first + i * step).padStart(3, '0')}.webp`;
      await image.decode().then(() => { list[i] = image; onLoad(i); }, () => {});
    }
  };
  for (let i = 0; i < 6; i++) load();
  return { count, at(frame) { const want = Math.round(frame / step); for (let gap = 0; gap < list.length; gap++) { const found = list[want - gap] || list[want + gap]; if (found) return found; } } };
}

/** 캔버스 무대. onFrame(dt)이 그릴 목록 [[사진, 투명도], ...]을 돌려준다. 화면에 보일 때만 돈다. */
export function createReel(canvas, onFrame) {
  const c = canvas.getContext('2d', { alpha: false }), tall = matchMedia('(max-aspect-ratio: 4/5)').matches;
  let last = 0, visible = false, id = 0, drawn = '';
  const draw = dt => {
    const layers = onFrame(dt).filter(([image, alpha]) => image && alpha > .003), key = layers.map(([image, alpha]) => image.src + alpha.toFixed(3)).join() + canvas.width;
    if (!layers.length || key === drawn) return; drawn = key;
    for (const [image, alpha] of layers) {
      const { width: w, height: h } = canvas, scale = Math.max(w / image.naturalWidth, h / image.naturalHeight), iw = image.naturalWidth * scale, ih = image.naturalHeight * scale;
      c.globalAlpha = alpha; c.drawImage(image, (w - iw) / 2, (h - ih) / 2, iw, ih);
    }
    canvas.classList.add('ready');
  };
  const tick = now => { draw(Math.min((now - last) / 1000, .05)); last = now; id = requestAnimationFrame(tick); };
  const play = () => { cancelAnimationFrame(id); last = performance.now(); if (visible && !document.hidden) id = requestAnimationFrame(tick); };
  new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; play(); }).observe(canvas);
  document.addEventListener('visibilitychange', play);
  new ResizeObserver(() => { const ratio = Math.min(devicePixelRatio, 2), w = canvas.clientWidth * ratio, h = canvas.clientHeight * ratio, fit = Math.min(1, 1920 / Math.max(w, h)); Object.assign(canvas, { width: w * fit, height: h * fit }); c.imageSmoothingQuality = 'high'; drawn = ''; draw(0); }).observe(canvas);
  return { tall, draw };
}

/** 좌우로 끌기. 세로 스크롤은 그대로 두고 방향키로도 움직인다. */
export function onDrag(element, move) {
  let x = 0, held = false;
  element.addEventListener('pointerdown', e => { held = true; x = e.clientX; element.setPointerCapture(e.pointerId); element.classList.add('held'); });
  element.addEventListener('pointermove', e => { if (held) { move(e.clientX - x); x = e.clientX; } });
  for (const type of ['pointerup', 'pointercancel']) element.addEventListener(type, () => { held = false; element.classList.remove('held'); });
  element.addEventListener('keydown', e => { const step = { ArrowLeft: -40, ArrowRight: 40 }[e.key]; if (step) { e.preventDefault(); move(step); } });
}

/** 스크롤 구간에 맞춰 글을 나타내고 감춘다. */
export function captions(fade = .04) {
  const lines = [...document.querySelectorAll('.line')].map(el => ({ el, from: +el.dataset.from, to: +el.dataset.to }));
  return p => { for (const { el, from, to } of lines) { const on = smooth(p, from - fade, from) * (1 - smooth(p, to, to + fade)); el.style.setProperty('--on', on.toFixed(3)); el.style.setProperty('--vis', on > .02 ? 'visible' : 'hidden'); } };
}

/** 스크롤 필름: 두 장을 섞어 부드럽게 넘기고, 끝에서는 고른 그림으로 바뀐다. */
export function scrollFilm({ section, canvas, frames, hold, stills, picked, onProgress }) {
  let set, p = progressOf(section); const amount = {}, images = {}, ends = Object.keys(stills);
  const reel = createReel(canvas, dt => {
    const goal = progressOf(section); p = reduced || !dt ? goal : ease(p, goal, 8, dt); onProgress(p, goal);
    const t = clamp(p / hold), at = t * (frames - 1), low = Math.floor(at / step) * step, levels = t > .985 ? picked() : {};
    for (const key of ends) amount[key] = dt ? ease(amount[key] ?? 0, levels[key] ?? 0, 9, dt) : levels[key] ?? 0;
    return [[set?.at(low), 1], [set?.at(Math.min(frames - 1, low + step)), (at - low) / step], ...ends.map(key => [images[key], amount[key]])];
  });
  const step = reel.tall ? 2 : 1, tail = reel.tall ? '-tall' : '', redraw = () => reel.draw(0);
  set = loadSet('a/film' + tail, frames, step, redraw);
  for (const key of ends) { const image = new Image(); image.src = `a/${stills[key]}${tail}.webp`; image.decode().then(() => { images[key] = image; redraw(); }, () => {}); }
}
