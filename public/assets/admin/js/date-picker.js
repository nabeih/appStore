(() => {
    'use strict';

    const isoPattern = /^(\d{4})-(\d{2})-(\d{2})$/;
    const displayPattern = /^(\d{2})\/(\d{2})\/(\d{4})$/;
    const valid = (year, month, day) => {
        const date = new Date(Date.UTC(year, month - 1, day));
        return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
    };
    const toDisplay = value => {
        const matches = String(value || '').match(isoPattern);
        return matches && valid(Number(matches[1]), Number(matches[2]), Number(matches[3])) ? `${matches[3]}/${matches[2]}/${matches[1]}` : '';
    };
    const toIso = value => {
        const matches = String(value || '').trim().match(displayPattern);
        if (!matches || !valid(Number(matches[3]), Number(matches[2]), Number(matches[1]))) return null;
        return `${matches[3]}-${matches[2]}-${matches[1]}`;
    };
    const sync = source => {
        const display = source._appDateDisplay;
        if (!display) return;
        display.value = toDisplay(source.value);
        display.disabled = source.disabled;
        display.required = source.dataset.appDateRequired === 'true';
    };
    const validate = source => {
        const display = source._appDateDisplay;
        if (!display || !display.value.trim()) {
            source.value = '';
            display?.setCustomValidity(display?.required ? 'أدخل تاريخًا بصيغة يوم/شهر/سنة.' : '');
            return;
        }
        const iso = toIso(display.value);
        if (!iso) {
            source.value = '';
            display.setCustomValidity('أدخل تاريخًا صحيحًا بصيغة يوم/شهر/سنة، مثل 30/10/2026.');
            return;
        }
        if ((source.min && iso < source.min) || (source.max && iso > source.max)) {
            source.value = '';
            display.setCustomValidity('التاريخ خارج النطاق المسموح به لهذا الإجراء.');
            return;
        }
        source.value = iso;
        display.setCustomValidity('');
    };
    const mount = source => {
        if (source.dataset.appDatePickerMounted || source.type !== 'date') return;
        source.dataset.appDatePickerMounted = 'true';
        const wrapper = document.createElement('span');
        wrapper.className = 'app-date-picker';
        const display = document.createElement('input');
        display.type = 'text';
        display.inputMode = 'numeric';
        display.autocomplete = 'off';
        display.placeholder = 'يوم/شهر/سنة';
        display.className = 'app-date-picker-display';
        display.setAttribute('aria-label', source.getAttribute('aria-label') || source.labels?.[0]?.textContent?.trim() || 'التاريخ');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'app-date-picker-button';
        button.setAttribute('aria-label', 'اختيار تاريخ من التقويم');
        button.textContent = '📅';
        source.parentNode.insertBefore(wrapper, source);
        wrapper.append(display, button, source);
        source.classList.add('app-date-picker-native');
        source.tabIndex = -1;
        source.setAttribute('aria-hidden', 'true');
        source.dataset.appDateRequired = source.required ? 'true' : 'false';
        source.required = false;
        source._appDateDisplay = display;
        sync(source);
        display.addEventListener('input', () => validate(source));
        display.addEventListener('blur', () => { validate(source); if (source.value) sync(source); });
        source.addEventListener('input', () => sync(source));
        source.addEventListener('change', () => sync(source));
        button.addEventListener('click', () => {
            if (source.disabled) return;
            try { source.showPicker(); } catch (_) { source.focus(); source.click(); }
        });
        source.form?.addEventListener('reset', () => setTimeout(() => sync(source), 0));
        new MutationObserver(() => sync(source)).observe(source, { attributes: true, attributeFilter: ['disabled', 'min', 'max'] });
    };
    const mountAll = root => root.querySelectorAll?.('input[type="date"]:not([data-app-date-picker-mounted])').forEach(mount);
    const formatVisibleDates = root => {
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: node => node.parentElement && !node.parentElement.closest('script,style,textarea,option,[data-app-date-picker]') && /\b\d{4}(?:-|\/)\d{2}(?:(?:-|\/)\d{2})?\b/.test(node.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT,
        });
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(node => {
            node.nodeValue = node.nodeValue.replace(/\b(\d{4})(?:-|\/)(\d{2})(?:(?:-|\/)(\d{2}))?\b/g, (value, year, month, day) => {
                if (!day) return Number(month) >= 1 && Number(month) <= 12 ? `${month}/${year}` : value;
                return valid(Number(year), Number(month), Number(day)) ? `${day}/${month}/${year}` : value;
            });
        });
    };
    const start = () => {
        mountAll(document);
        formatVisibleDates(document.body);
        new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
            if (node.nodeType !== Node.ELEMENT_NODE) return;
            if (node.matches?.('input[type="date"]')) mount(node);
            mountAll(node);
            formatVisibleDates(node);
        }))).observe(document.body, { childList: true, subtree: true });
    };
    window.AppStoreDate = { toDisplay, toIso, mount };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
