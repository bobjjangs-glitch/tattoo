/* 동의서 작성 화면: 필수 확인, 부위 표시, 서명 */
(() => {
  const form = document.querySelector('.cf-form');
  if (!form) return;
  const $ = (selector, root = form) => root.querySelector(selector);
  const $$ = (selector, root = form) => [...root.querySelectorAll(selector)];

  /* 부위 표시 */
  const diagram = $('[data-diagram]');
  if (diagram) {
    const input = $('[name=markers]', diagram), list = $('.cf-marks', diagram), max = 6;
    const marks = [];
    const save = () => { input.value = JSON.stringify(marks); };
    const draw = () => {
      $$('.cf-dot', diagram).forEach(dot => dot.remove());
      list.replaceChildren(...marks.map((mark, i) => {
        const dot = Object.assign(document.createElement('span'), { className: 'cf-dot', textContent: i + 1 });
        dot.style.left = mark.x + '%';
        dot.style.top = mark.y + '%';
        $(`[data-panel="${mark.p}"]`, diagram).append(dot);

        const row = document.createElement('li');
        const memo = Object.assign(document.createElement('input'), { value: mark.t, maxLength: 40, placeholder: '예) 5cm 크기, 이 부위는 피해 주세요' });
        memo.setAttribute('aria-label', `${i + 1}번 부위 메모`);
        memo.addEventListener('input', () => { mark.t = memo.value; save(); });
        memo.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        const remove = Object.assign(document.createElement('button'), { type: 'button', textContent: '지우기' });
        remove.setAttribute('aria-label', `${i + 1}번 표시 지우기`);
        remove.addEventListener('click', () => { marks.splice(i, 1); draw(); });
        row.append(Object.assign(document.createElement('b'), { textContent: i + 1 }), memo, remove);
        return row;
      }));
      save();
    };
    $$('.cf-figure', diagram).forEach(figure => figure.addEventListener('click', e => {
      if (marks.length >= max) return say(`부위는 최대 ${max}곳까지 표시할 수 있어요.`);
      const box = figure.getBoundingClientRect();
      const percent = (value, size) => (value / size * 100).toFixed(2);
      marks.push({ p: figure.dataset.panel, x: percent(e.clientX - box.left, box.width), y: percent(e.clientY - box.top, box.height), t: '' });
      draw();
    }));
  }

  /* 서명: 획을 기억해 두었다가 화면 크기가 바뀌면 다시 그린다 */
  const pad = $('.cf-pad'), canvas = $('canvas', pad), clear = $('button', pad), ctx = canvas.getContext('2d');
  let strokes = [], stroke = null;
  const paint = () => {
    const ratio = Math.max(2, devicePixelRatio || 1), { width, height } = canvas.getBoundingClientRect();
    canvas.width = width * ratio;
    canvas.height = height * ratio;
    ctx.scale(ratio, ratio);
    Object.assign(ctx, { lineWidth: 2.6, lineCap: 'round', lineJoin: 'round', strokeStyle: '#1d1c19' });
    const fit = Math.min(1, ...strokes.flat().map(p => width / p.w));
    strokes.forEach(points => {
      ctx.beginPath();
      points.forEach((p, i) => i ? ctx.lineTo(p.x * fit, p.y * fit) : ctx.moveTo(p.x * fit, p.y * fit));
      ctx.stroke();
    });
  };
  const point = e => {
    const box = canvas.getBoundingClientRect();
    return { x: e.clientX - box.left, y: e.clientY - box.top, w: box.width };
  };
  const length = () => strokes.flat().reduce((sum, p, i, all) => i ? sum + Math.hypot(p.x - all[i - 1].x, p.y - all[i - 1].y) : 0, 0);
  const signed = () => length() > 40;
  const refresh = () => {
    pad.classList.toggle('is-signed', strokes.length > 0);
    clear.hidden = !strokes.length;
    check();
  };
  canvas.addEventListener('pointerdown', e => {
    if (e.button) return;
    canvas.setPointerCapture(e.pointerId);
    strokes.push(stroke = [point(e)]);
    refresh();
  });
  canvas.addEventListener('pointermove', e => {
    if (!stroke) return;
    stroke.push(point(e));
    paint();
  });
  ['pointerup', 'pointercancel'].forEach(name => canvas.addEventListener(name, () => { stroke = null; check(); }));
  clear.addEventListener('click', () => { strokes = []; paint(); refresh(); });
  addEventListener('resize', paint);

  /* 필수 확인 */
  const message = $('.cf-submit p'), button = $('.cf-submit button');
  const say = text => { message.textContent = text; };
  const rules = {
    pick: s => $$('input:checked', s).length > 0,
    notice: s => $$('input:checked', s).length > 0,
    agree: s => $$('input[type=checkbox]', s).every(i => i.checked),
  };
  const isMissing = section => {
    if (section.matches('[data-sign]')) return !signed() || !($('[name=final_agree]')?.checked ?? true);
    const boxes = $$('input[type=checkbox]', section).length;
    return boxes > 0 && rules[section.dataset.mode] ? !rules[section.dataset.mode](section) : false;
  };
  const missing = () => $$('[data-mode], [data-sign]').filter(isMissing);
  function check() {
    const left = missing();
    $$('.cf-missing').forEach(s => left.includes(s) || s.classList.remove('cf-missing'));
    say(left.length ? `확인할 곳이 ${left.length}개 남았어요` : '모두 확인했어요');
  }

  form.addEventListener('change', e => {
    const section = e.target.closest('[data-mode=notice]');
    if (section && e.target.type === 'checkbox') {
      const none = $('.cf-none input', section);
      if (e.target === none && none.checked) $$('.cf-check:not(.cf-none) input', section).forEach(i => { i.checked = false; });
      else if (e.target !== none && e.target.checked) none.checked = false;
      const detail = $('.cf-detail', section);
      detail.hidden = !$$('.cf-check:not(.cf-none) input:checked', section).length;
    }
    check();
  });

  form.addEventListener('submit', e => {
    const left = missing();
    if (left.length) {
      e.preventDefault();
      left.forEach(s => s.classList.add('cf-missing'));
      left[0].scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      return say(`'${left[0].dataset.title}'을(를) 확인해 주세요`);
    }
    if (form.dataset.preview !== undefined) {
      e.preventDefault();
      form.dispatchEvent(new CustomEvent('previewsigned', { bubbles: true, detail: canvas.toDataURL('image/png') }));
      return say('미리보기라서 저장되지 않아요');
    }
    $('[name=signature_data]').value = canvas.toDataURL('image/png');
    button.disabled = true;
    say('저장하고 있어요');
  });
  addEventListener('pageshow', e => { if (e.persisted) button.disabled = false; });

  paint();
  form.dispatchEvent(new Event('change'));
})();
