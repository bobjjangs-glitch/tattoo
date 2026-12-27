/* 소개 페이지: 업종 바꾸기, 내 서명을 기록 예시에 보여주기, 전후 비교 */
(() => {
  /* 화면에 들어오면 한 번 재생한다. 이 클래스가 없으면 처음부터 완성된 모습이다 */
  document.documentElement.classList.add('js-motion');
  const seen = new IntersectionObserver(entries => entries.forEach(entry => {
    if (!entry.isIntersecting) return;
    entry.target.classList.add('is-in');
    seen.unobserve(entry.target);
  }), { threshold: .3 });
  document.querySelectorAll('[data-play]').forEach(el => seen.observe(el));

  const $ = selector => document.querySelector(selector);

  document.addEventListener('previewsigned', e => {
    const image = Object.assign(new Image(), { src: e.detail, alt: '방금 쓴 내 서명' });
    $('[data-doc-sign]').replaceChildren(image);
    $('[data-doc-title]').textContent = $('.ld-demo h1').textContent;
    $('[data-doc-time]').textContent = new Date().toLocaleString('ko-KR', { dateStyle: 'long', timeStyle: 'short' });
    $('[data-doc-note]').textContent = '방금 쓴 서명입니다. 이 화면에만 보이고 저장되지 않습니다.';
    const smooth = !matchMedia('(prefers-reduced-motion: reduce)').matches;
    $('.ld-doc').scrollIntoView({ block: 'center', behavior: smooth ? 'smooth' : 'auto' });
  });

  /* 새로고침 없이 동의서만 바꾼다. 실패하면 원래 링크로 이동한다 */
  $('.ld-types').addEventListener('click', async e => {
    const link = e.target.closest('a');
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    try {
      const page = new DOMParser().parseFromString(await (await fetch(link.href)).text(), 'text/html');
      const form = document.adoptNode(page.querySelector('.ld-demo'));
      form.classList.add('is-new');
      $('.ld-demo').replaceWith(form);
      $('.ld-types [aria-current]').removeAttribute('aria-current');
      link.setAttribute('aria-current', 'true');
      document.body.append(Object.assign(document.createElement('script'), { src: $('script[src*="consent-form.js"]').src }));
    } catch {
      location.href = link.href;
    }
  });

  const compare = $('.ld-compare');
  $('.ld-compare input').addEventListener('input', e => {
    compare.style.animation = 'none';
    compare.style.setProperty('--at', e.target.value + '%');
  });
})();
