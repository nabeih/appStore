document.querySelectorAll('[data-order-complete]').forEach(form => {
    const receiver = form.querySelector('[data-complete-receiver]');
    const method = form.querySelector('[data-complete-method]');
    const account = form.querySelector('[data-complete-account]');
    const offset = form.querySelector('[name="provider_offset"]');
    const remitted = form.querySelector('[name="remitted_amount"]');
    const amount = form.querySelector('[data-complete-amount]');
    const confirmed = form.querySelector('[name="confirmed"]');
    const remitMethod = form.querySelector('[name="remit_method"]');
    const remitAccount = form.querySelector('[name="remit_account_id"]');
    const preview = form.querySelector('[data-complete-preview]');
    const minor = value => Math.round(Number(value || 0) * 100);
    const money = value => (value / 100).toFixed(2);
    const toggle = (selector, visible) => {
        const wrap = form.querySelector(selector);
        if (!wrap) return;
        wrap.hidden = !visible;
        wrap.querySelectorAll('input,select').forEach(field => { field.disabled = !visible; });
    };
    const update = () => {
        const courier = receiver.value === 'courier' && minor(amount.value) > 0;
        if (courier) method.value = 'cash';
        form.querySelector('[data-complete-method-wrap]').hidden = courier || minor(amount.value) === 0;
        toggle('[data-complete-account-wrap]', !courier && minor(amount.value) > 0);
        account.required = !courier && minor(amount.value) > 0;
        [...account.options].forEach(option => {
            if (!option.value) return;
            option.disabled = option.dataset.type !== method.value;
            option.hidden = option.disabled;
            if (option.selected && option.disabled) account.value = '';
        });
        toggle('[data-complete-reference-wrap]', !courier && method.value !== 'cash' && minor(amount.value) > 0);
        toggle('[data-complete-offset-wrap]', courier);
        toggle('[data-complete-remitted-wrap]', courier);
        if (!courier && offset) offset.checked = false;
        if (!courier) remitted.value = '0.00';
        const hasRemit = courier && minor(remitted.value) > 0;
        toggle('[data-complete-remit-account-wrap]', hasRemit);
        toggle('[data-complete-remit-method-wrap]', hasRemit);
        remitAccount.required = hasRemit;
        [...remitAccount.options].forEach(option => {
            if (!option.value) return;
            option.disabled = option.dataset.type !== remitMethod.value;
            option.hidden = option.disabled;
            if (option.selected && option.disabled) remitAccount.value = '';
        });
        const needsConfirm = (offset?.checked && courier) || hasRemit || (!courier && method.value !== 'cash' && minor(amount.value) > 0);
        toggle('[data-complete-confirm-wrap]', needsConfirm);
        confirmed.required = needsConfirm;
        if (!needsConfirm) confirmed.checked = false;
        const total = Number(form.dataset.totalMinor);
        const fee = offset?.checked && courier ? Number(form.dataset.feeMinor) : 0;
        const held = Math.max(0, minor(amount.value) - fee - minor(remitted.value));
        preview.textContent = `المتبقي على الزبون: ${money(Math.max(0, total - minor(amount.value)))} ₪ · لدى المندوب بعد التوريد والأجرة: ${money(courier ? held : 0)} ₪`;
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
});
