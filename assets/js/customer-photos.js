/* 시술 전후 사진: 휴대폰에서 줄여 올리기(위치정보도 함께 빠진다)와 비교 막대 */
(() => {
  const form = document.getElementById('photoForm');
  const picker = form.querySelector('[type=file]');
  const status = document.getElementById('photoStatus');

  const shrink = async file => {
    const url = URL.createObjectURL(file);
    try {
      const image = new Image();
      image.src = url;
      await image.decode();
      const scale = Math.min(1, PHOTO_MAX_SIDE / Math.max(image.naturalWidth, image.naturalHeight));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(image.naturalWidth * scale);
      canvas.height = Math.round(image.naturalHeight * scale);
      const context = canvas.getContext('2d');
      context.fillStyle = '#fff';
      context.fillRect(0, 0, canvas.width, canvas.height);
      context.drawImage(image, 0, 0, canvas.width, canvas.height);
      return await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.84));
    } catch {
      throw new Error('열 수 없는 사진입니다. JPG나 PNG로 올려 주세요.');
    } finally {
      URL.revokeObjectURL(url);
    }
  };

  const upload = async file => {
    const body = new FormData(form);
    body.append('photo', await shrink(file), 'photo.jpg');
    const response = await fetch(location.href, { method: 'POST', body });
    const { error } = await response.json().catch(() => ({ error: '올리지 못했습니다. 연결을 확인하고 다시 시도해 주세요.' }));
    if (error) throw new Error(error);
  };

  form.addEventListener('submit', event => event.preventDefault());
  picker.addEventListener('change', async () => {
    if (!form.reportValidity()) { picker.value = ''; return; }
    const files = [...picker.files];
    if (!files.length) return;
    form.classList.add('is-busy');
    let done = 0;
    try {
      for (const file of files) {
        status.textContent = `${files.length}장 중 ${done + 1}장 올리는 중…`;
        await upload(file);
        done++;
      }
      location.reload();
    } catch (error) {
      status.textContent = (done ? `${done}장은 올렸습니다. ` : '') + (error instanceof TypeError ? '연결이 끊겼습니다. 다시 시도해 주세요.' : error.message);
      form.classList.remove('is-busy');
      picker.value = '';
    }
  });

  const stage = document.querySelector('.ph-stage');
  if (!stage) return;
  const range = stage.querySelector('input');
  const move = () => stage.style.setProperty('--at', range.value + '%');
  range.addEventListener('input', move);
  move();
  document.addEventListener('click', event => {
    const thumb = event.target.closest('[data-src]');
    if (!thumb) return;
    document.getElementById(thumb.dataset.kind === 'before' ? 'cmpBefore' : 'cmpAfter').src = thumb.dataset.src;
    stage.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  });
})();
