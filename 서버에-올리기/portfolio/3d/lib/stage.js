import * as T from './three.js';

export const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
export const clamp = (v, min = 0, max = 1) => Math.min(max, Math.max(min, v));
export const mix = (a, b, t) => a + (b - a) * t;
export const smooth = (v, from = 0, to = 1) => { const t = clamp((v - from) / (to - from)); return t * t * (3 - 2 * t); };
/** 프레임 속도와 무관하게 목표값으로 부드럽게 따라간다. */
export const ease = (now, goal, speed, dt) => goal + (now - goal) * Math.exp(-speed * dt);

/** 렌더러·조명·크기 조절·재생 관리를 묶은 무대. 화면에 보일 때만 그린다. */
export function createStage(canvas, { fov = 28, exposure = 1, env = .55, sun = 2.4, sunAt = [-4, 8, 6], area = 7, maxRatio = 2 } = {}) {
  let renderer;
  try { renderer = new T.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' }); }
  catch { document.documentElement.classList.add('no-3d'); return null; }
  renderer.toneMapping = T.NeutralToneMapping;
  renderer.toneMappingExposure = exposure;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = T.PCFShadowMap;

  const scene = new T.Scene();
  const camera = new T.PerspectiveCamera(fov, 1, .1, 200);
  const pmrem = new T.PMREMGenerator(renderer);
  scene.environment = pmrem.fromScene(new T.RoomEnvironment(), .03).texture;
  scene.environmentIntensity = env;

  const light = new T.DirectionalLight('#fff4e2', sun);
  light.position.set(...sunAt);
  light.castShadow = true;
  light.shadow.mapSize.set(2048, 2048);
  light.shadow.radius = 7;
  light.shadow.bias = -.0004;
  light.shadow.normalBias = .02;
  Object.assign(light.shadow.camera, { left: -area, right: area, top: area, bottom: -area, near: .5, far: 60 });
  scene.add(light, light.target);

  const stage = { renderer, scene, camera, light, onFrame: null, onResize: null, aspect: 1, time: 0 };
  let ratio = Math.min(devicePixelRatio, maxRatio), last = 0, slow = 0, visible = false;

  function resize() {
    const { clientWidth: w, clientHeight: h } = canvas;
    if (!w || !h) return;
    renderer.setPixelRatio(ratio);
    renderer.setSize(w, h, false);
    camera.aspect = stage.aspect = w / h;
    stage.onResize?.(w, h);
    camera.updateProjectionMatrix();
    stage.render(0);
  }
  stage.render = dt => { stage.time += dt; stage.onFrame?.(dt, stage.time); renderer.render(scene, camera); };
  function tick(now) {
    const dt = Math.min((now - last) / 1000, .05);
    slow = last && now - last > 30 ? slow + 1 : Math.max(0, slow - 1);
    last = now;
    if (slow > 40 && ratio > 1) { ratio = Math.max(1, ratio - .5); slow = 0; resize(); } // 느린 기기에서는 해상도를 낮춘다
    stage.render(dt);
  }
  const play = () => { last = 0; renderer.setAnimationLoop(visible && !document.hidden ? tick : null); };
  new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; play(); }).observe(canvas);
  document.addEventListener('visibilitychange', play);
  new ResizeObserver(resize).observe(canvas);
  stage.start = () => { resize(); canvas.classList.add('ready'); };
  return stage;
}

/** 좌우로 끌어 돌리기. 세로 스크롤은 그대로 둔다. 방향키로도 움직인다. */
export function onDrag(element, move, end) {
  let x = 0, y = 0, held = false;
  element.addEventListener('pointerdown', e => { held = true; ({ clientX: x, clientY: y } = e); element.setPointerCapture(e.pointerId); element.classList.add('held'); });
  element.addEventListener('pointermove', e => { if (!held) return; move(e.clientX - x, e.clientY - y, e); ({ clientX: x, clientY: y } = e); });
  const stop = () => { if (!held) return; held = false; element.classList.remove('held'); end?.(); };
  element.addEventListener('pointerup', stop);
  element.addEventListener('pointercancel', stop);
  element.addEventListener('keydown', e => { const step = { ArrowLeft: -40, ArrowRight: 40 }[e.key]; if (step) { e.preventDefault(); move(step, 0, e); end?.(); } });
}

/** 화면을 고정한 구간이 얼마나 지나갔는지 0~1로 돌려준다. */
export function progressOf(section) {
  const { top, height } = section.getBoundingClientRect();
  return clamp(-top / (height - innerHeight));
}

/** 캔버스에 글자를 그리기 전에 필요한 글꼴을 받아 둔다. */
export const loadFonts = (...fonts) => Promise.race([
  Promise.all(fonts.map(([font, text]) => document.fonts.load(font, text).catch(() => {}))),
  new Promise(done => setTimeout(done, 2500)),
]);
export const won = value => value.toLocaleString('ko-KR') + '원';
