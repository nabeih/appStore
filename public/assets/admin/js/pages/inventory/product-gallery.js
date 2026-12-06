(() => {
    'use strict';
    const manager = document.querySelector('[data-gallery-manager]');
    if (!manager) return;
    const form = manager.querySelector('[data-gallery-upload]');
    const files = form.elements.images;
    const color = form.elements.color_id;
    const preview = manager.querySelector('[data-gallery-preview]');
    const list = manager.querySelector('[data-gallery-list]');
    const feedback = manager.querySelector('[data-gallery-feedback]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const node = (tag, text) => { const item = document.createElement(tag); if (text !== undefined) item.textContent = text; return item; };
    let previewUrls = [];
    let images = [];
    function showPreview() {
        previewUrls.forEach(URL.revokeObjectURL); previewUrls = [];
        preview.replaceChildren();
        [...files.files].forEach(file => {
            const url = URL.createObjectURL(file); previewUrls.push(url);
            const figure = node('figure'); const image = node('img'); image.src = url; image.alt = file.name;
            const caption = node('figcaption', file.name); figure.append(image, caption); preview.append(figure);
        });
    }
    files.addEventListener('change', showPreview);
    async function send(url, data, method = 'POST') {
        const response = await fetch(url, { method, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: data });
        const body = await response.json();
        if (!response.ok) throw new Error(Object.values(body.errors || {}).flat().join(' ') || body.message || 'تعذر حفظ الصور.');
        images = body.data; render();
    }
    function render() {
        list.replaceChildren();
        const names = new Map([...color.options].map(option => [Number(option.value), option.textContent]));
        const groups = new Map();
        images.forEach(image => { if (!groups.has(image.color_id)) groups.set(image.color_id, []); groups.get(image.color_id).push(image); });
        groups.forEach((group, colorId) => {
            const section = node('section'); section.append(node('h3', names.get(colorId) || 'لون المنتج'));
            const grid = node('div'); grid.className = 'product-gallery-grid';
            group.forEach(image => {
                const item = node('article'); item.className = 'product-gallery-item';
                const photo = node('img'); photo.src = image.thumbnail_url; photo.alt = names.get(colorId) || 'صورة المنتج'; photo.loading = 'lazy';
                const status = node('strong', image.is_primary ? 'الصورة الرئيسية' : 'صورة إضافية');
                const actions = node('div'); actions.className = 'product-gallery-actions';
                [['primary', 'اجعلها رئيسية'], ['up', 'تقديم'], ['down', 'تأخير']].forEach(([action, label]) => {
                    const button = node('button', label); button.type = 'button'; button.className = 'btn btn-outline btn-sm';
                    button.disabled = (action === 'primary' && image.is_primary) || (action === 'up' && group[0] === image) || (action === 'down' && group[group.length - 1] === image);
                    button.addEventListener('click', () => update(image.id, action)); actions.append(button);
                });
                const replacement = node('input'); replacement.type = 'file'; replacement.accept = 'image/jpeg,image/png,image/webp'; replacement.setAttribute('aria-label', 'اختر صورة بديلة للمعاينة');
                let replacementUrl = null;
                const confirmReplacement = node('button', 'تأكيد الاستبدال'); confirmReplacement.type = 'button'; confirmReplacement.className = 'btn btn-outline btn-sm'; confirmReplacement.hidden = true;
                replacement.addEventListener('change', () => {
                    if (replacementUrl) URL.revokeObjectURL(replacementUrl);
                    replacementUrl = replacement.files[0] ? URL.createObjectURL(replacement.files[0]) : null;
                    photo.src = replacementUrl || image.thumbnail_url;
                    confirmReplacement.hidden = !replacementUrl;
                });
                confirmReplacement.addEventListener('click', () => {
                    if (replacement.files[0]) update(image.id, 'replace', replacement.files[0]);
                    if (replacementUrl) URL.revokeObjectURL(replacementUrl);
                });
                const remove = node('button', 'حذف الصورة'); remove.type = 'button'; remove.className = 'btn btn-outline btn-sm';
                remove.addEventListener('click', () => { if (window.confirm('هل تريد حذف هذه الصورة؟')) update(image.id, 'delete'); });
                item.append(photo, status, actions, replacement, confirmReplacement, remove); grid.append(item);
            });
            section.append(grid); list.append(section);
        });
    }
    async function update(id, action, file = null) {
        feedback.textContent = '';
        const data = new FormData(); data.set('action', action); if (file) data.set('image', file);
        try { await send(manager.dataset.imageBase + '/' + id, action === 'delete' ? null : data, action === 'delete' ? 'DELETE' : 'POST'); feedback.textContent = 'تم تحديث الصور.'; }
        catch (error) { feedback.textContent = error.message; }
    }
    form.addEventListener('submit', async event => {
        event.preventDefault(); feedback.textContent = '';
        if (!files.files.length) return;
        const data = new FormData();
        [...files.files].forEach((file, index) => { data.set(`images[${index}][color_id]`, color.value); data.set(`images[${index}][image]`, file); });
        try { await send(manager.dataset.uploadUrl, data); form.reset(); showPreview(); feedback.textContent = 'تم رفع الصور وتحسينها.'; }
        catch (error) { feedback.textContent = error.message; }
    });
    send(manager.dataset.listUrl, null, 'GET').catch(error => { feedback.textContent = error.message; });
})();
