(() => {
    'use strict';
    const transitionForm = document.querySelector('[data-order-transition]');
    if (transitionForm) {
        const actionFields = [...transitionForm.querySelectorAll('[data-transition-action]')];
        const courierWrap = transitionForm.querySelector('[data-transition-courier-wrap]');
        const courier = transitionForm.querySelector('[data-transition-courier]');
        const minimumWrap = transitionForm.querySelector('[data-transition-minimum-wrap]');
        const updateTransition = () => {
            const selectedAction = actionFields.find(field => field.matches('select') || field.checked)?.value || '';
            if (courierWrap) courierWrap.hidden = selectedAction !== 'dispatch';
            if (courier) {
                courier.disabled = selectedAction !== 'dispatch';
                courier.required = selectedAction === 'dispatch';
            }
            if (minimumWrap) {
                minimumWrap.hidden = selectedAction !== 'deliver';
                minimumWrap.querySelector('input').disabled = selectedAction !== 'deliver';
            }
        };
        actionFields.forEach(field => field.addEventListener('change', updateTransition));
        updateTransition();
    }
    const form = document.querySelector('[data-order-payment]');
    if (!form) return;
    const kind = form.querySelector('[data-payment-kind]');
    const receivedBy = form.querySelector('[data-received-by]');
    const receivedWrap = form.querySelector('[data-received-by-wrap]');
    const method = form.querySelector('[data-payment-method]');
    const methodWrap = form.querySelector('[data-payment-method-wrap]');
    const accountWrap = form.querySelector('[data-payment-account-wrap]');
    const account = form.querySelector('[data-payment-account]');
    const referenceWrap = form.querySelector('[data-payment-reference-wrap]');
    const confirmWrap = form.querySelector('[data-payment-confirm-wrap]');
    const confirmation = confirmWrap.querySelector('input');
    const confirmText = confirmWrap.querySelector('[data-payment-confirm-text]');
    const feedback = form.querySelector('[data-payment-feedback]');
    const submit = form.querySelector('[data-payment-submit]');

    function update() {
        const isCustomerCollection = kind.value === 'collect';
        const isOffset = kind.value === 'provider_offset';
        const collectedByCourier = isCustomerCollection && receivedBy.value === 'courier';
        if (!isCustomerCollection) receivedBy.value = isOffset ? 'courier' : 'store';
        receivedWrap.hidden = !isCustomerCollection;
        methodWrap.hidden = collectedByCourier || isOffset;
        if (collectedByCourier) method.value = 'cash';
        if (isOffset) method.value = 'offset';
        if (!isOffset && method.value === 'offset') method.value = 'cash';
        accountWrap.hidden = collectedByCourier || isOffset;
        account.disabled = collectedByCourier || isOffset;
        account.required = !collectedByCourier && !isOffset;
        [...account.options].forEach(option => {
            if (!option.value) return;
            option.hidden = option.dataset.type !== method.value;
            option.disabled = option.hidden;
            if (option.selected && option.hidden) account.value = '';
        });
        referenceWrap.hidden = method.value === 'cash' || isOffset;
        referenceWrap.querySelector('input').disabled = method.value === 'cash' || isOffset;
        const needsConfirmation = isOffset || (method.value !== 'cash' && !collectedByCourier);
        confirmWrap.hidden = !needsConfirmation;
        if (confirmText) confirmText.textContent = isOffset ? 'أؤكد أن المزوّد احتفظ فعليًا بهذا المبلغ من عهدته مقابل أجرته' : 'أؤكد حصول التحويل أو التسليم فعليًا';
        confirmation.disabled = !needsConfirmation;
        confirmation.required = needsConfirmation;
        if (!needsConfirmation) confirmation.checked = false;
        const hasMatchingAccount = collectedByCourier || isOffset || [...account.options].some(option => option.value && !option.disabled);
        feedback.hidden = hasMatchingAccount;
        feedback.textContent = hasMatchingAccount ? '' : 'لا يوجد حساب نشط لهذه الطريقة في فرع الطلب. راجع الحسابات المالية قبل تسجيل العملية.';
        submit.disabled = !hasMatchingAccount;
    }

    kind.addEventListener('change', update);
    receivedBy.addEventListener('change', update);
    method.addEventListener('change', update);
    update();
})();
