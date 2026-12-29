import * as T from './three.js';

/** 같은 그림이 항상 똑같이 나오도록 씨앗값을 쓰는 난수 */
export function random(seed) {
  return () => { seed = (seed + 0x6d2b79f5) | 0; let t = Math.imul(seed ^ (seed >>> 15), 1 | seed); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
}
export function canvasTexture(width, height, draw, { color = true } = {}) {
  const canvas = Object.assign(document.createElement('canvas'), { width, height });
  draw(canvas.getContext('2d'), width, height);
  const texture = new T.CanvasTexture(canvas);
  if (color) texture.colorSpace = T.SRGBColorSpace;
  texture.anisotropy = 8;
  return texture;
}

/** 탄산 캔 라벨: 거품이 아래에서 위로 올라오며 글자를 지나간다. */
export const canLabel = flavor => canvasTexture(2048, 960, (c, w, h) => {
  const rnd = random(flavor.seed);
  c.fillStyle = flavor.can; c.fillRect(0, 0, w, h);
  for (let side = 0; side < 2; side++) {
    const x = side * w / 2, mid = x + w / 4;
    c.fillStyle = flavor.accent;
    c.beginPath(); c.arc(mid, h * .6, h * .37, 0, 7); c.fill();
    for (let i = 0; i < 46; i++) {
      const t = rnd(), r = 5 + rnd() * rnd() * 46 * (1 - t * .6);
      c.fillStyle = rnd() > .35 ? flavor.pale : flavor.can;
      c.beginPath(); c.arc(x + 30 + rnd() * (w / 2 - 60), h * (1 - t * .98), r, 0, 7); c.fill();
    }
    c.textAlign = 'center'; c.lineJoin = 'round';
    c.font = '400 330px "Bagel Fat One"';
    c.lineWidth = 34; c.strokeStyle = flavor.can; c.fillStyle = flavor.ink;
    [['톡', .43], ['탄', .77]].forEach(([word, y]) => { c.strokeText(word, mid, h * y); c.fillText(word, mid, h * y); });
    c.font = '700 44px "Pretendard Variable", Pretendard, sans-serif';
    c.lineWidth = 16;
    [[flavor.name + ' 탄산수', .9], ['355ml', .955]].forEach(([word, y]) => { c.strokeText(word, mid, h * y); c.fillText(word, mid, h * y); });
  }
});

export const citrusFace = () => canvasTexture(512, 512, c => {
  const rnd = random(4);
  c.translate(256, 256);
  [['#f5a800', 256], ['#fff3c9', 236]].forEach(([color, r]) => { c.fillStyle = color; c.beginPath(); c.arc(0, 0, r, 0, 7); c.fill(); });
  for (let i = 0; i < 10; i++) {
    c.save(); c.rotate(i * Math.PI / 5);
    const g = c.createRadialGradient(0, -20, 10, 0, 0, 225); g.addColorStop(0, '#ffd85a'); g.addColorStop(1, '#ffae12');
    c.fillStyle = g; c.beginPath(); c.moveTo(0, -22); c.quadraticCurveTo(-74, -196, -48, -210); c.quadraticCurveTo(0, -232, 48, -210); c.quadraticCurveTo(74, -196, 0, -22); c.fill(); c.clip();
    c.strokeStyle = 'rgba(255,246,196,.5)'; c.lineWidth = 3;
    for (let k = 0; k < 16; k++) { const a = (rnd() - .5) * .6; c.beginPath(); c.moveTo(Math.sin(a) * 60, -60 - rnd() * 60); c.lineTo(Math.sin(a) * 200, -150 - rnd() * 60); c.stroke(); }
    c.restore();
  }
});

/** 커피 표면. art가 있으면 우유로 잎 무늬를 올린다. */
export const coffeeTop = ({ dark, light, art }) => canvasTexture(1024, 1024, (c, w) => {
  const rnd = random(12), m = w / 2;
  const g = c.createRadialGradient(m, m, 60, m, m, m); g.addColorStop(0, light); g.addColorStop(.72, light); g.addColorStop(.93, dark); g.addColorStop(1, dark);
  c.fillStyle = g; c.fillRect(0, 0, w, w);
  c.lineCap = 'round';
  for (let i = 0; i < 900; i++) { // 크레마의 소용돌이 결
    const r = Math.pow(rnd(), .6) * m * .97, a = rnd() * 7, sweep = .08 + rnd() * .35;
    c.globalAlpha = .05 + rnd() * .1; c.strokeStyle = rnd() > .5 ? dark : '#f2c27c'; c.lineWidth = 1 + rnd() * 9;
    c.beginPath(); c.ellipse(m, m, r, r * (.93 + rnd() * .07), .3, a, a + sweep); c.stroke();
  }
  for (let i = 0; i < 260; i++) { const a = rnd() * 7, r = m * (.72 + rnd() * .26); c.globalAlpha = .35; c.fillStyle = '#e9bd80'; c.beginPath(); c.arc(m + Math.cos(a) * r, m + Math.sin(a) * r, 1 + rnd() * 4, 0, 7); c.fill(); }
  c.globalAlpha = 1;
  if (!art) return;
  c.save(); c.translate(m, m * 1.02); c.filter = 'blur(2px)';
  const leaf = (y, s) => { c.beginPath(); c.moveTo(0, y + 60 * s); c.bezierCurveTo(-250 * s, y - 10 * s, -250 * s, y - 180 * s, -120 * s, y - 175 * s); c.bezierCurveTo(-50 * s, y - 172 * s, -12 * s, y - 130 * s, 0, y - 90 * s); c.bezierCurveTo(12 * s, y - 130 * s, 50 * s, y - 172 * s, 120 * s, y - 175 * s); c.bezierCurveTo(250 * s, y - 180 * s, 250 * s, y - 10 * s, 0, y + 60 * s); c.fill(); };
  [[330, 1.45], [205, 1.32], [92, 1.14], [-6, .95], [-90, .74], [-160, .54]].forEach(([y, s], i) => { c.fillStyle = '#fbf1df'; leaf(y - 40, s); c.fillStyle = light; leaf(y - 58, s * .86); });
  c.fillStyle = '#fbf1df'; leaf(-232, .52); c.restore();
});

export const softDot = (inner = 'rgba(255,255,255,1)') => canvasTexture(128, 128, c => {
  const g = c.createRadialGradient(64, 64, 0, 64, 64, 64); g.addColorStop(0, inner); g.addColorStop(1, 'rgba(255,255,255,0)'); c.fillStyle = g; c.fillRect(0, 0, 128, 128);
});

/* 제주 바다와 감귤을 과슈로 그린 듯한 그림: 짧은 붓 자국을 겹쳐 칠한다. */
function dab(c, x, y, length, width, angle, color, alpha = .85) {
  c.save(); c.translate(x, y); c.rotate(angle); c.globalAlpha = alpha; c.fillStyle = color;
  c.beginPath(); c.ellipse(0, 0, length / 2, width / 2, 0, 0, 7); c.fill(); c.restore();
}
function tangerine(c, x, y, r, rnd) {
  dab(c, x, y, r * 2.06, r * 1.92, 0, '#d9620d', 1);
  for (let i = 0; i < 60; i++) { const a = rnd() * 7, d = Math.sqrt(rnd()) * r * .82, lit = (Math.cos(a + 2.3) * d) / r; dab(c, x + Math.cos(a) * d, y + Math.sin(a) * d * .93, r * .5, r * .2, a + 1.57, lit > .25 ? '#ffb43a' : lit > -.2 ? '#f98a1b' : '#e06a10', .5); }
  dab(c, x - r * .35, y - r * .4, r * .4, r * .22, -.6, '#ffe0a0', .8); dab(c, x, y - r * .82, r * .22, r * .16, 0, '#4b6b2a', 1);
}
function leaf(c, x, y, size, angle, tone) {
  const color = ['#2f5a34', '#47763d', '#6f9a4c', '#24472f'][tone];
  c.save(); c.translate(x, y); c.rotate(angle); c.fillStyle = color; c.beginPath(); c.moveTo(0, 0); c.quadraticCurveTo(size * .5, -size * .36, size, 0); c.quadraticCurveTo(size * .5, size * .36, 0, 0); c.fill();
  c.strokeStyle = 'rgba(230,240,190,.55)'; c.lineWidth = size * .025; c.beginPath(); c.moveTo(size * .06, 0); c.lineTo(size * .92, 0); c.stroke(); c.restore();
}
export function branch(c, x, y, scale, seed, turn = 0) {
  const rnd = random(seed);
  c.save(); c.translate(x, y); c.rotate(turn); c.scale(scale, scale);
  for (let i = 0; i < 26; i++) leaf(c, (rnd() - .5) * 230, (rnd() - .5) * 170, 80 + rnd() * 75, rnd() * 7, Math.floor(rnd() * 4));
  [[-62, 24, 52], [44, -14, 60], [30, 82, 44]].forEach(([a, b, r]) => tangerine(c, a, b, r, rnd));
  for (let i = 0; i < 7; i++) leaf(c, (rnd() - .5) * 220, (rnd() - .5) * 150, 58 + rnd() * 50, rnd() * 7, 1 + Math.floor(rnd() * 2));
  for (let k = 0; k < 4; k++) { const fx = (rnd() - .5) * 250, fy = (rnd() - .5) * 190; for (let p = 0; p < 5; p++) dab(c, fx + Math.cos(p * 1.257) * 13, fy + Math.sin(p * 1.257) * 13, 24, 15, p * 1.257, '#fffaf0', 1); dab(c, fx, fy, 11, 11, 0, '#f2c04a', 1); }
  c.restore();
}
export function seascape(c, w, h, seed = 7) {
  const rnd = random(seed), horizon = h * .36;
  const wash = (y0, y1, colors, count, length, flat) => { for (let i = 0; i < count; i++) { const t = rnd(), y = y0 + (y1 - y0) * t, k = Math.min(colors.length - 1, Math.floor(clampIndex(t * colors.length + (rnd() - .5) * 1.1, colors.length))); dab(c, rnd() * w, y, length * (.6 + rnd()), length * flat * (.6 + rnd() * .8), (rnd() - .5) * .12, colors[k], .8); } };
  c.fillStyle = '#f7d9bd'; c.fillRect(0, 0, w, h);
  wash(0, horizon, ['#9cc3da', '#bdd6de', '#e8dccb', '#f9cfa8', '#fbb98a'], 900, w * .12, .16);
  c.fillStyle = '#2f7fa6'; c.fillRect(0, horizon, w, h - horizon);
  wash(horizon, h, ['#3b8fb2', '#2a7ba4', '#1f6a97', '#2389a5', '#36a7b0'], 1500, w * .1, .11);
  c.fillStyle = '#4a6b6d'; c.beginPath(); c.moveTo(w * .5, horizon + 6); c.quadraticCurveTo(w * .66, h * .2, w * .74, h * .205); c.quadraticCurveTo(w * .8, h * .2, w, horizon + 6); c.fill(); // 산방산을 닮은 능선
  for (let i = 0; i < 240; i++) { const x = w * (.54 + rnd() * .44), t = Math.abs(x / w - .75) / .25, top = h * (.21 + t * .15); dab(c, x, top + rnd() * (horizon - top), w * .035, h * .012, -.5 + rnd(), ['#5d8276', '#3f6266', '#7a9a80', '#8fa58a'][Math.floor(rnd() * 4)], .7); }
  for (let i = 0; i < 90; i++) dab(c, rnd() * w, horizon + 10 + rnd() * (h - horizon), w * (.02 + rnd() * .05), 3 + rnd() * 4, 0, '#e9f6f3', .55);
  [[.2, .47, 1], [.36, .42, .6]].forEach(([x, y, s]) => { c.fillStyle = '#fffdf6'; c.beginPath(); c.moveTo(w * x, h * y); c.lineTo(w * x, h * (y - .09 * s)); c.lineTo(w * (x + .045 * s), h * y); c.fill(); c.fillStyle = '#b5482e'; c.fillRect(w * (x - .02 * s), h * y, w * .07 * s, h * .012 * s); });
}
const clampIndex = (v, n) => Math.max(0, Math.min(n - 1, v));
