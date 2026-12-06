(() => {
    'use strict';
    const root = document.querySelector('[data-store-gallery]');
    const productSelect = document.querySelector('[data-store-product]');
    if (!root || !productSelect) return;

    const template = root.dataset.routeTemplate;
    const uploadTemplate = root.dataset.uploadTemplate;
    const controls = root.querySelector('[data-store-gallery-controls]');
    const original = root.querySelector('[data-store-gallery-original]');
    const empty = root.querySelector('[data-store-gallery-empty]');
    const color = root.querySelector('[data-store-gallery-color]');
    const colorButtons = root.querySelector('[data-store-gallery-colors]');
    const input = root.querySelector('[data-store-gallery-files]');
    const dropzone = root.querySelector('[data-store-gallery-dropzone]');
    const preview = root.querySelector('[data-store-gallery-preview]');
    const list = root.querySelector('[data-store-gallery-list]');
    const feedback = root.querySelector('[data-store-gallery-feedback]');
    const uploadButton = root.querySelector('[data-store-gallery-upload]');
    const progress = root.querySelector('[data-store-gallery-progress]');
    const progressLabel = root.querySelector('[data-store-gallery-progress-label]');
    const viewer = root.querySelector('[data-store-gallery-viewer]');
    const viewerImage = root.querySelector('[data-store-gallery-viewer-image]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const labels = {
        primary: 'تعيين صورة رئيسية', up: 'تقديم الصورة', down: 'تأخير الصورة',
        replace: 'استبدال الصورة', zoom: 'تكبير الصورة', delete: 'حذف الصورة',
    };
    const icons = {
        primary: '<path d="m12 3 2.7 5.5 6 .9-4.3 4.2 1 6-5.4-2.9-5.4 2.9 1-6L3.3 9.4l6-.9L12 3Z"/>',
        up: '<path d="m5 14 7-7 7 7M12 7v14"/>',
        down: '<path d="m5 10 7 7 7-7M12 17V3"/>',
        replace: '<path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.6 9A7 7 0 0 1 18 6l2 2M4 16l2 2a7 7 0 0 0 12.4-3"/>',
        zoom: '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        delete: '<path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/>',
    };
    const node = (tag, text) => {
        const element = document.createElement(tag);
        if (text !== undefined) element.textContent = text;
        return element;
    };
    let selectedProduct = '';
    let images = [];
    let colors = [];
    let previewUrls = [];

    function urlFor(value, id = '') {
        return value.replace('__PRODUCT__', encodeURIComponent(selectedProduct)) + (id ? `/${id}` : '');
    }

    function resetPreview() {
        previewUrls.forEach(URL.revokeObjectURL);
        previewUrls = [];
        preview.replaceChildren();
        uploadButton.disabled = true;
    }

    function displayProgress(value, message = '') {
        progress.hidden = false;
        progress.value = value;
        progressLabel.textContent = message || `${Math.round(value)}٪`;
    }

    function finishProgress() {
        progress.hidden = true;
        progress.value = 0;
        progressLabel.textContent = '';
    }

    function showPreview() {
        resetPreview();
        [...input.files].forEach(file => {
            if (!file.type.startsWith('image/')) return;
            const imageUrl = URL.createObjectURL(file);
            previewUrls.push(imageUrl);
            const figure = node('figure');
            const image = node('img');
            image.src = imageUrl;
            image.alt = file.name;
            figure.append(image, node('figcaption', file.name));
            preview.append(figure);
        });
        uploadButton.disabled = !input.files.length || !color.value;
    }

    async function request(url, options = {}) {
        const response = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.headers || {}) } });
        const body = await response.json();
        if (!response.ok) throw new Error(Object.values(body.errors || {}).flat().join(' ') || body.message || 'تعذر تحديث صور الموقع.');
        return body;
    }

    function upload(url, data, onProgress) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            xhr.upload.addEventListener('progress', event => {
                if (event.lengthComputable) onProgress((event.loaded / event.total) * 100);
            });
            xhr.addEventListener('load', () => {
                let body = {};
                try { body = JSON.parse(xhr.responseText); } catch { reject(new Error('تعذر قراءة نتيجة رفع الصور.')); return; }
                if (xhr.status < 200 || xhr.status >= 300) {
                    reject(new Error(Object.values(body.errors || {}).flat().join(' ') || body.message || 'تعذر رفع الصور.'));
                    return;
                }
                resolve(body);
            });
            xhr.addEventListener('error', () => reject(new Error('انقطع الاتصال أثناء رفع الصور.')));
            xhr.addEventListener('abort', () => reject(new Error('تم إلغاء رفع الصور.')));
            xhr.send(data);
        });
    }

    function iconButton(action, handler, disabled = false) {
        const button = node('button');
        button.type = 'button';
        button.className = `store-gallery-icon-button${action === 'delete' ? ' is-danger' : ''}`;
        button.title = labels[action];
        button.setAttribute('aria-label', labels[action]);
        button.disabled = disabled;
        button.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icons[action]}</svg>`;
        button.addEventListener('click', handler);
        return button;
    }

    function renderColors() {
        colorButtons.replaceChildren();
        colors.forEach(item => {
            const button = node('button');
            button.type = 'button';
            button.className = 'store-gallery-color-chip';
            button.setAttribute('aria-pressed', String(String(color.value) === String(item.id)));
            button.setAttribute('aria-label', `صور اللون ${item.name}`);
            const swatch = node('span');
            swatch.className = 'store-gallery-color-dot';
            swatch.style.backgroundColor = item.hex || '#94a3b8';
            swatch.setAttribute('aria-hidden', 'true');
            button.append(swatch, node('span', item.name || 'لون المنتج'));
            button.addEventListener('click', () => {
                color.value = item.id;
                renderColors();
                resetPreview();
                input.value = '';
                render();
            });
            colorButtons.append(button);
        });
    }

    function render() {
        list.replaceChildren();
        const group = images.filter(image => Number(image.color_id) === Number(color.value))
            .sort((first, second) => Number(first.sort_order) - Number(second.sort_order));
        group.forEach((image, index) => {
            const article = node('article');
            article.className = `product-gallery-item${image.is_primary ? ' is-primary' : ''}`;
            const photoButton = node('button');
            photoButton.type = 'button';
            photoButton.className = 'store-gallery-photo-button';
            photoButton.setAttribute('aria-label', `${labels.zoom}: ${colors.find(item => Number(item.id) === Number(image.color_id))?.name || ''}`);
            const photo = node('img');
            photo.src = image.thumbnail_url;
            photo.alt = root.dataset.imageLabel;
            photo.loading = 'lazy';
            photoButton.append(photo);
            photoButton.addEventListener('click', () => {
                viewerImage.src = image.optimized_url || image.url || image.thumbnail_url;
                if (typeof viewer.showModal === 'function') viewer.showModal();
                else viewer.setAttribute('open', '');
            });
            const heading = node('div');
            heading.className = 'store-gallery-card-heading';
            heading.append(node('strong', image.is_primary ? 'الصورة الرئيسية' : `صورة ${index + 1}`));
            if (image.is_primary) heading.append(node('span', 'رئيسية'));
            const actions = node('div');
            actions.className = 'product-gallery-actions';
            actions.append(iconButton('primary', () => update(image.id, 'primary'), Boolean(image.is_primary)));
            actions.append(iconButton('up', () => update(image.id, 'up'), index === 0));
            actions.append(iconButton('down', () => update(image.id, 'down'), index === group.length - 1));
            actions.append(iconButton('zoom', () => {
                viewerImage.src = image.optimized_url || image.url || image.thumbnail_url;
                if (typeof viewer.showModal === 'function') viewer.showModal();
                else viewer.setAttribute('open', '');
            }));
            const replacement = node('input');
            replacement.type = 'file';
            replacement.accept = 'image/jpeg,image/png,image/webp';
            replacement.className = 'store-gallery-replacement-input';
            replacement.setAttribute('aria-label', `${labels.replace} ${index + 1}`);
            replacement.addEventListener('change', async () => {
                if (!replacement.files[0]) return;
                const data = new FormData();
                data.set('action', 'replace');
                data.set('image', replacement.files[0]);
                try {
                    displayProgress(0, 'جارٍ استبدال الصورة…');
                    const body = await upload(urlFor(template, image.id), data, value => displayProgress(value));
                    images = body.data || [];
                    render();
                    feedback.textContent = 'تم استبدال الصورة مع بقاء الصورة الأصلية للمخزون كما هي.';
                } catch (error) {
                    feedback.textContent = error.message;
                } finally {
                    finishProgress();
                }
            });
            const replaceLabel = node('label');
            replaceLabel.className = 'store-gallery-replace-label';
            replaceLabel.title = labels.replace;
            replaceLabel.setAttribute('aria-label', labels.replace);
            replaceLabel.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icons.replace}</svg>`;
            replaceLabel.append(replacement);
            const deleteButton = iconButton('delete', () => {
                if (window.confirm('حذف هذه الصورة من عرض المتجر فقط؟')) update(image.id, 'delete');
            });
            article.append(photoButton, heading, actions, replaceLabel, deleteButton);
            list.append(article);
        });
        if (group.length === 0 && color.value) {
            const message = node('p', 'لا توجد صور إضافية لهذا اللون بعد. أضف الصور من المنطقة أعلاه.');
            message.className = 'commerce-muted store-gallery-empty-color';
            list.append(message);
        }
    }

    async function loadProduct(productId) {
        selectedProduct = productId;
        feedback.textContent = '';
        images = [];
        colors = [];
        list.replaceChildren();
        colorButtons.replaceChildren();
        color.replaceChildren();
        resetPreview();
        input.value = '';
        if (!productId) {
            controls.hidden = true;
            empty.hidden = false;
            original.replaceChildren(node('p', 'اختر منتجًا لعرض صورته الأصلية وألوانه.'));
            return;
        }
        try {
            const body = await request(urlFor(template), { method: 'GET' });
            const product = body.product || {};
            if (product.image_url) {
                const figure = node('figure');
                const image = node('img');
                image.src = product.image_url;
                image.alt = 'الصورة الأصلية للمنتج';
                figure.append(image, node('figcaption', 'الصورة الأصلية للمنتج — لا تتغير من هنا'));
                original.replaceChildren(figure);
            } else {
                original.replaceChildren(node('p', 'لا توجد صورة أصلية محفوظة لهذا المنتج.'));
            }
            colors = product.colors || [];
            colors.forEach(item => {
                const option = node('option', item.name || 'لون المنتج');
                option.value = item.id;
                color.append(option);
            });
            if (colors.length) color.value = colors[0].id;
            images = body.data || [];
            controls.hidden = false;
            empty.hidden = true;
            renderColors();
            render();
        } catch (error) {
            feedback.textContent = error.message;
        }
    }

    async function update(id, action, data = null) {
        feedback.textContent = '';
        try {
            const body = await request(urlFor(template, id), action === 'delete'
                ? { method: 'DELETE' }
                : { method: 'POST', body: data || new URLSearchParams({ action }) });
            images = body.data || [];
            render();
            feedback.textContent = 'تم تحديث صور الموقع.';
        } catch (error) {
            feedback.textContent = error.message;
        }
    }

    input.addEventListener('change', showPreview);
    ['dragenter', 'dragover'].forEach(eventName => dropzone.addEventListener(eventName, event => {
        event.preventDefault();
        dropzone.classList.add('is-dragging');
    }));
    ['dragleave', 'drop'].forEach(eventName => dropzone.addEventListener(eventName, event => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
    }));
    dropzone.addEventListener('drop', event => {
        if (!event.dataTransfer?.files?.length) return;
        input.files = event.dataTransfer.files;
        showPreview();
    });
    uploadButton.addEventListener('click', async () => {
        if (!input.files.length || !color.value) return;
        const data = new FormData();
        [...input.files].forEach((file, index) => {
            data.set(`images[${index}][color_id]`, color.value);
            data.set(`images[${index}][image]`, file);
        });
        uploadButton.disabled = true;
        feedback.textContent = '';
        try {
            displayProgress(0, 'جارٍ رفع الصور…');
            const body = await upload(urlFor(uploadTemplate), data, value => displayProgress(value));
            images = body.data || [];
            input.value = '';
            resetPreview();
            render();
            feedback.textContent = 'تم رفع الصور وتحسينها؛ صورك السابقة ما زالت محفوظة.';
        } catch (error) {
            feedback.textContent = error.message;
        } finally {
            finishProgress();
            uploadButton.disabled = !input.files.length;
        }
    });
    root.querySelector('[data-store-gallery-viewer-close]').addEventListener('click', () => viewer.close());
    viewer.addEventListener('click', event => { if (event.target === viewer) viewer.close(); });
    productSelect.addEventListener('change', () => loadProduct(productSelect.value));
    loadProduct(productSelect.value);
})();
