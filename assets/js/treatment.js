// 문신행위 기록지 작성 화면
(() => {
    const form = document.getElementById('treatmentForm');
    const products = document.getElementById('products');
    const submit = form.querySelector('[type="submit"]');
    const canMove = !matchMedia('(prefers-reduced-motion: reduce)').matches;
    let nextIndex = products.children.length;
    let dirty = form.querySelector('[aria-invalid="true"]') !== null;

    const updateProgress = () => {
        const required = [...form.querySelectorAll('[required]')];
        const done = required.filter(input => input.validity.valid).length;
        form.querySelector('.record-progress-fill').style.transform = `scaleX(${done / required.length})`;
        form.querySelector('.record-progress-text').textContent =
            done === required.length ? '필수 항목을 모두 입력했습니다' : `필수 항목 ${done} / ${required.length}`;
        healthChip.disabled = form.elements.health.value.trim() !== ''; // 적어 둔 내용을 덮어쓰지 않는다
        form.querySelectorAll('.record-card').forEach(card =>
            card.classList.toggle('is-complete', [...card.querySelectorAll('[required]')].every(input => input.validity.valid)));
    };
    const healthChip = form.querySelector('[data-health]');
    const changed = () => { dirty = true; updateProgress(); };
    const field = (row, key) => row.querySelector(`[name$="[${key}]"]`);

    const addProduct = () => {
        products.insertAdjacentHTML('beforeend',
            document.getElementById('productTemplate').innerHTML.replaceAll('__INDEX__', nextIndex++));
        const row = products.lastElementChild;
        if (canMove) row.animate([{ opacity: 0, transform: 'translateY(12px)' }, {}], { duration: 250, easing: 'cubic-bezier(.2,0,0,1)' });
        changed();
        return row;
    };

    // 빠진 자리를 아래 행이 부드럽게 채우게 한다 (FLIP)
    const removeProduct = row => {
        const below = [...products.children].slice([...products.children].indexOf(row) + 1);
        const before = below.map(item => item.getBoundingClientRect().top);
        const focusTarget = row.nextElementSibling ?? row.previousElementSibling;
        row.remove();
        if (canMove) below.forEach((item, i) => item.animate(
            [{ transform: `translateY(${before[i] - item.getBoundingClientRect().top}px)` }, {}],
            { duration: 200, easing: 'cubic-bezier(.2,0,0,1)' }));
        field(focusTarget, 'name').focus({ preventScroll: true });
        changed();
    };

    form.addEventListener('input', changed);
    form.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.matches('.record-remove')) removeProduct(button.closest('.record-product'));
        if (button.id === 'addProduct') field(addProduct(), 'name').focus();
        if (button.dataset.health) {
            form.elements.health.value = button.dataset.health;
            form.elements.health.focus();
            changed();
        }
        if (button.dataset.product) {
            const product = JSON.parse(button.dataset.product);
            const empty = [...products.children].find(row => [...row.querySelectorAll('input')].every(input => !input.value));
            const row = empty ?? addProduct();
            Object.entries(product).forEach(([key, value]) => { field(row, key).value = value; });
            field(row, 'amount').focus();
            changed();
        }
    });
    form.addEventListener('submit', event => {
        if (submit.getAttribute('aria-busy') === 'true') return event.preventDefault();
        dirty = false;
        submit.setAttribute('aria-busy', 'true');
    });
    addEventListener('pageshow', () => submit.removeAttribute('aria-busy'));
    addEventListener('beforeunload', event => { if (dirty) event.preventDefault(); });

    updateProgress();
    form.querySelector('[aria-invalid="true"]')?.focus();
})();
