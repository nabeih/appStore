(() => {
    'use strict';
    const config = JSON.parse(document.getElementById('adjustment-config').textContent), ui = SalesUI, el = id => document.getElementById(id), form = el('adjustment-form');
    const exchange = config.mode === 'exchange', clientUuid = ui.uuid(), rows = [];
    let customerId = config.customerId, timer, request, version = 0, reviewed = false, busy = false, dirty = false, searchTimer, searchRequest, customerTimer, customerRequest, minimumWarning, roundingMode = 'none', roundingTarget = null, roundingExact = null;
    function payment(container, initial = {}) {
        if (container.children.length >= 10) return;
        const row = ui.paymentRow(config.accounts,initial); row.addEventListener('removed',invalidate); container.append(row);
    }
    function refundMode() {
        const credit = el('adjustment-refund-mode').value === 'credit';
        el('adjustment-refunds').hidden = credit; el('adjustment-add-refund').hidden = credit; invalidate();
    }
    function rounding(force = false) {
        if (exchange || roundingMode === 'none') return undefined;
        const confirmed = !!el('adjustment-rounding-confirmed')?.checked;
        if (!force && !confirmed) return undefined;
        return { mode: roundingMode, confirmed, customer_confirmed: confirmed };
    }
    function resetRounding(clearExact = true) {
        roundingMode = 'none'; roundingTarget = null;
        if (clearExact) roundingExact = null;
        const confirmation = el('adjustment-rounding-confirmed');
        if (confirmation) confirmation.checked = false;
    }
    function syncManualRounding() {
        const input = el('adjustment-refunds')?.querySelector('[data-payment-amount]');
        if (!input || roundingExact === null) { resetRounding(false); return; }
        const cents = Math.round(Number(input.value.replace(',', '.')) * 100);
        const exact = Math.round(roundingExact * 100);
        const lower = Math.floor(exact / 100) * 100, upper = Math.ceil(exact / 100) * 100;
        if (cents === exact) { resetRounding(false); return; }
        if (cents === lower && lower !== exact) { roundingMode = 'down'; roundingTarget = (lower / 100).toFixed(2); return; }
        if (cents === upper && upper !== exact) { roundingMode = 'up'; roundingTarget = (upper / 100).toFixed(2); return; }
        resetRounding(false);
    }
    function setRefundAmount(amount) {
        const row = el('adjustment-refunds')?.querySelector('[data-payment-row]');
        const input = row?.querySelector('[data-payment-amount]');
        if (input && !input.value.trim()) input.value = amount;
    }
    function syncReturnItem(item) {
        const selected = item.querySelector('[data-return-selected]')?.checked === true;
        const details = item.querySelector('[data-return-details]');
        const split = item.querySelector('[data-return-split]')?.checked === true;
        const condition = item.querySelector('[data-return-condition]')?.value || 'resellable';
        const simpleQuantity = item.querySelector('[data-return-simple-quantity]');
        item.classList.toggle('is-selected', selected);
        item.querySelector('[data-return-badge]')?.toggleAttribute('hidden', !selected);
        if (details) details.hidden = !selected;
        item.querySelectorAll('[data-return-condition],[data-return-simple-quantity],[data-return-split],[data-return-condition-quantity],[data-return-damage-reason],[data-return-condition-notes],[data-return-recoverable]').forEach(field => { field.disabled = !selected || (field.matches('[data-return-simple-quantity]') && split) || (field.matches('[data-return-condition-quantity]') && !split); });
        item.querySelector('[data-return-split-fields]')?.toggleAttribute('hidden', !split);
        const needsDetails = selected && (split ? [...item.querySelectorAll('[data-return-condition-quantity]')].some(field => field.dataset.condition !== 'resellable' && Number(field.value) > 0) : condition !== 'resellable');
        item.querySelectorAll('[data-return-damage-fields]').forEach(field => { field.hidden = !needsDetails; field.querySelector('input,textarea')?.toggleAttribute('disabled', !needsDetails); });
        const needsRecoverable = needsDetails && (split ? Number(item.querySelector('[data-return-condition-quantity][data-condition="damaged"]')?.value || 0) > 0 : condition === 'damaged');
        const recoverable = item.querySelector('[data-return-recoverable-field]');
        if (recoverable) { recoverable.hidden = !needsRecoverable; recoverable.querySelector('input')?.toggleAttribute('disabled', !needsRecoverable); }
        if (selected && !split && simpleQuantity && Number(simpleQuantity.value) < 1) simpleQuantity.value = '1';
        updateReturnSelectionSummary();
    }
    function updateReturnSelectionSummary() {
        const selected = [...form.querySelectorAll('[data-return-selected]:checked')];
        const summary = el('return-selection-summary');
        if (summary) summary.textContent = selected.length ? `تم تحديد ${selected.length} بند${selected.length === 1 ? '' : 'ود'} للمرتجع.` : 'لم تُحدد قطع بعد.';
    }
    function setupReturnItems() {
        const items = [...form.querySelectorAll('[data-return-item]')];
        items.forEach(item => {
            item.querySelector('[data-return-selected]')?.addEventListener('change', () => { resetRounding(); syncReturnItem(item); invalidate(); });
            item.querySelector('[data-return-condition]')?.addEventListener('change', () => { resetRounding(); syncReturnItem(item); invalidate(); });
            item.querySelector('[data-return-split]')?.addEventListener('change', () => {
                const split = item.querySelector('[data-return-split]').checked;
                if (split) {
                    const simple = item.querySelector('[data-return-simple-quantity]');
                    const good = item.querySelector('[data-return-condition-quantity][data-condition="resellable"]');
                    if (good && Number(good.value) === 0) good.value = simple?.value || '1';
                }
                resetRounding(); syncReturnItem(item); invalidate();
            });
            syncReturnItem(item);
        });
        el('return-select-all')?.addEventListener('click', () => {
            items.forEach(item => {
                const checkbox = item.querySelector('[data-return-selected]');
                if (checkbox && !checkbox.disabled) { checkbox.checked = true; syncReturnItem(item); }
            });
            resetRounding(); invalidate();
        });
    }
    function renderRounding(result) {
        const box = el('adjustment-rounding'); if (!box || exchange) return;
        const refundMode = el('adjustment-refund-mode').value === 'refund';
        const cash = el('adjustment-refunds')?.querySelector('[data-payment-account]')?.selectedOptions[0]?.dataset.type === 'cash';
        const exact = Number(result.refund_entitlement || 0);
        roundingExact = exact;
        box.hidden = !refundMode || !cash || exact <= 0;
        if (box.hidden) { resetRounding(); return; }
        const cents = Math.round(exact * 100), lower = Math.floor(cents / 100) * 100, upper = Math.ceil(cents / 100) * 100;
        box.querySelectorAll('[data-rounding]').forEach(button => { button.disabled = button.dataset.rounding !== 'none' && cents % 100 === 0; button.classList.toggle('btn-success', button.dataset.rounding === roundingMode); });
        const target = roundingMode === 'up' ? upper : roundingMode === 'down' ? lower : cents;
        if (target === cents && roundingMode !== 'none') resetRounding();
        roundingTarget = (target / 100).toFixed(2);
        el('adjustment-rounding-note').textContent = roundingMode === 'none' ? `المبلغ الدقيق المستحق: ${exact} ₪.` : `سيُرد ${roundingTarget} ₪ بدل ${exact} ₪، والفرق ${(Math.abs(target - cents) / 100).toFixed(2)} ₪ يُثبت منفصلًا.`;
        el('adjustment-rounding-confirmation').hidden = roundingMode === 'none' || target === cents;
        setRefundAmount(roundingMode === 'none' ? exact.toFixed(2) : roundingTarget);
    }
    el('exchange-minimum-confirm')?.addEventListener('change', () => { reviewed = false; version++; clearTimeout(timer); request?.abort(); el('adjustment-submit').disabled = true; preview(); });
    function payload(options = {}) {
        let returnIndex = 0, returns = [];
        form.querySelectorAll('[data-return-item]').forEach(row => {
            if (!row.querySelector('[data-return-selected]')?.checked) return;
            const reason = row.querySelector('[data-return-damage-reason]')?.value.trim() || null;
            const notes = row.querySelector('[data-return-condition-notes]')?.value.trim() || null;
            const recoverable = row.querySelector('[data-return-recoverable]')?.value.trim() || null;
            const split = row.querySelector('[data-return-split]')?.checked === true;
            const quantities = split ? [...row.querySelectorAll('[data-return-condition-quantity]')] : [{ value: row.querySelector('[data-return-simple-quantity]')?.value || '0', dataset: { condition: row.querySelector('[data-return-condition]')?.value || 'resellable' } }];
            quantities.forEach(quantity => {
                delete quantity.dataset.validationField;
                if (!(Number(quantity.value) > 0)) return;
                quantity.dataset.validationField = `${exchange ? 'return_rows' : 'rows'}.${returnIndex}.quantity`;
                const recoverableInput = row.querySelector('[data-return-recoverable]');
                if (recoverableInput) recoverableInput.dataset.validationField = `${exchange ? 'return_rows' : 'rows'}.${returnIndex}.recoverable_value`;
                returns.push({ sale_item_id: Number(row.dataset.returnItem), quantity: Number(quantity.value), condition: quantity.dataset.condition,
                    damage_reason: quantity.dataset.condition === 'resellable' ? null : reason,
                    condition_notes: quantity.dataset.condition === 'resellable' ? null : notes,
                    recoverable_value: quantity.dataset.condition === 'damaged' ? recoverable : null });
                returnIndex++;
            });
        });
        const common = { client_uuid: clientUuid, customer_id: customerId, reason: el('adjustment-reason').value.trim(), refund_payments: el('adjustment-refund-mode').value === 'refund' ? ui.payments(el('adjustment-refunds')) : [] };
        const roundingData = rounding(options.forceRounding === true);
        if (!exchange && roundingData) common.rounding = roundingData;
        if (!exchange) return { ...common, rows: returns };
        let payments = ui.payments(el('exchange-payments'));
        if (el('exchange-settlement-mode').value === 'credit') payments = payments.filter(part => part.amount !== null);
        return { ...common, return_rows: returns, rows: rows.map(row => ({ product_variant_id: row.product_variant_id, quantity: row.quantity,
            unit_price: row.unit_price, discount: { type: 'amount', value: row.discount || '0' } })), settlement_mode: el('exchange-settlement-mode').value, payments, below_minimum_confirmed: !!el('exchange-minimum-confirm')?.checked,
            below_minimum_confirmation: el('exchange-minimum-confirm')?.checked ? minimumWarning?.token : null };
    }
    function invalidate() {
        if (el('exchange-minimum-confirm')) el('exchange-minimum-confirm').checked = false;
        minimumWarning = null; reviewed = false; dirty = true; version++; clearTimeout(timer); request?.abort(); el('adjustment-submit').disabled = busy;
        el('adjustment-summary').replaceChildren(); el('adjustment-preview-status').textContent = 'جارٍ مراجعة التسوية...';
        if (!busy) timer = setTimeout(preview,400);
    }
    async function preview() {
        const current = version, controller = new AbortController(); request = controller;
        const labels = { total: 'قيمة المرتجع', debt_reduction: 'تخفيض الدين', credit_created: 'مبلغ لصالح العميل', refund: 'رد الأموال',
            credit_remaining: 'الرصيد الدائن المتبقي', due_after: 'المستحق بعد المرتجع', return_total: 'قيمة القطع القديمة', old_debt_after_return: 'الدين السابق بعد المرتجع',
            new_sale_total: 'صافي البدائل', credit_applied: 'رصيد خُصص للبدائل', full_due_before_payment: 'المركز الكامل قبل القبض',
            received: 'المقبوض للفاتورتين', change: 'الباقي النقدي للعميل', remaining_due: 'المستحق بعد التسوية', refunded: 'رد الأموال', remaining_credit: 'رصيد متبقٍ للعميل', gross_profit_change: 'التغير في مجمل الربح' };
        try {
            const result = await ui.request(config.previewUrl,{ validationScope: form, method: 'POST', data: payload(), signal: controller.signal }); if (current !== version) return;
            const container = el('adjustment-summary'); container.replaceChildren();
            Object.entries(result).forEach(([key,value]) => { if (!labels[key]) return; const cell = ui.element('div','',labels[key]); cell.append(ui.element('strong','',value+' ₪')); container.append(cell); });
            const discountImpact = el('adjustment-discount-impact');
            if (discountImpact) {
                discountImpact.hidden = !result.discount_condition_lost;
                discountImpact.textContent = result.discount_condition_lost
                    ? `بعد هذا المرتجع ستصبح البضاعة المتبقية أقل من شرط العرض. أثر إلغاء الخصم ${result.discount_impact} ₪، وقيمة الاسترداد الفعلية ${result.total ?? result.return_total} ₪، والمبلغ المستحق بعد العملية ${result.due_after ?? result.old_debt_after_return} ₪.`
                    : '';
            }
            renderRounding(result);
            minimumWarning = result.minimum_warning;
            if (minimumWarning) {
                const warning = ui.element('p', 'sale-muted', 'بعض الأصناف أقل من الحد الأدنى. أكد التجاوز بعد مراجعة الأصناف:');
                minimumWarning.items.forEach(item => warning.append(ui.element('span', '', ` ${item.name} — ${item.color} / ${item.size} — صافي القطعة ${item.effective_unit}، الحد ${item.minimum_unit}.`)));
                container.append(warning);
            }
            reviewed = true; el('adjustment-submit').disabled = busy || (!!minimumWarning && !el('exchange-minimum-confirm')?.checked); el('adjustment-preview-status').textContent = 'راجع التسوية ثم أكد استلام القطع وتسليم البدائل عند وجودها.';
        } catch (failure) { if (failure.name !== 'AbortError' && current === version) { el('adjustment-submit').disabled = busy; el('adjustment-preview-status').textContent = `لا يمكن الاعتماد الآن: ${failure.message}`; } }
    }
    el('adjustment-add-refund').addEventListener('click',() => { resetRounding(); payment(el('adjustment-refunds')); invalidate(); });
    el('adjustment-refund-mode').addEventListener('change',() => { resetRounding(); refundMode(); });
    el('adjustment-rounding')?.querySelectorAll('[data-rounding]').forEach(button => button.addEventListener('click', () => {
        roundingMode = button.dataset.rounding;
        const amount = el('adjustment-refunds')?.querySelector('[data-payment-amount]');
        if (amount) amount.value = '';
        el('adjustment-rounding-confirmed').checked = false;
        invalidate();
    }));
    el('adjustment-rounding-confirmed')?.addEventListener('change', invalidate);
    setupReturnItems();
    payment(el('adjustment-refunds')); el('adjustment-refunds').hidden = el('adjustment-refund-mode').value === 'credit';
    el('adjustment-add-refund').hidden = el('adjustment-refund-mode').value === 'credit';
    form.addEventListener('input',event => { if (!['exchange-product-search','adjustment-customer-search','exchange-minimum-confirm'].includes(event.target.id)) { if (event.target.matches('[data-payment-amount]')) syncManualRounding(); else if (event.target.matches('[data-payment-account]')) resetRounding(); invalidate(); } });
    form.addEventListener('change',event => { if(event.target.id !== 'exchange-minimum-confirm') { if (event.target.matches('[data-payment-amount]')) syncManualRounding(); else if (event.target.matches('[data-payment-account]')) resetRounding(); invalidate(); } });
    if (el('adjustment-customer-search')) {
        el('adjustment-customer-search').addEventListener('input',() => {
            customerId = null; invalidate(); clearTimeout(customerTimer); customerRequest?.abort(); const q = el('adjustment-customer-search').value.trim();
            el('adjustment-customer-results').hidden = true; el('adjustment-customer-note').textContent = 'اختر العميل من النتائج.'; if (!q) return;
            customerTimer = setTimeout(async () => {
                const controller = new AbortController(); customerRequest = controller;
                try {
                    const result = await ui.request(config.customersUrl+'?'+new URLSearchParams({ q }),{ signal: controller.signal });
                    if (el('adjustment-customer-search').value.trim() !== q) return;
                    const container = el('adjustment-customer-results'); container.replaceChildren();
                    result.data.forEach(person => { const button = ui.element('button','',person.name+' — '+(person.phone || '')); button.type = 'button';
                        button.addEventListener('click',() => { customerId = person.id; el('adjustment-customer-search').value = person.name; el('adjustment-customer-note').textContent = 'العميل المختار: '+person.name; container.hidden = true; invalidate(); }); container.append(button); }); container.hidden = false;
                } catch (failure) { if (failure.name !== 'AbortError') ui.error(form,failure); }
            },250);
        });
    }
    function renderRows() {
        const container = el('exchange-lines'); container.replaceChildren();
        rows.forEach((row,index) => {
            const card = ui.element('article','cashier-line'), header = ui.element('header'); header.append(ui.element('strong','',row.name+' — '+row.color+' / '+row.size));
            const remove = ui.element('button','','×'); remove.type = 'button'; remove.dataset.removeLine = ''; remove.addEventListener('click',() => { rows.splice(index,1); renderRows(); invalidate(); }); header.append(remove); card.append(header);
            const grid = ui.element('div','sale-grid');
            const field = (text,input) => { const label = ui.element('label','',text); label.append(input); grid.append(label); };
            const quantity = ui.element('input'); quantity.dataset.validationField = `rows.${index}.quantity`; quantity.type = 'number'; quantity.min = '1'; quantity.max = '1000000'; quantity.step = '1'; quantity.value = row.quantity;
            quantity.addEventListener('input',() => row.quantity = quantity.value); field('الكمية',quantity);
            const price = ui.element('input'); price.dataset.validationField = `rows.${index}.unit_price`; price.type = 'text'; price.inputMode = 'decimal'; price.value = row.unit_price; price.readOnly = !config.canChangePrice; price.addEventListener('input',() => row.unit_price = price.value); field('سعر الوحدة ₪',price);
            const discount = ui.element('input'); discount.dataset.validationField = `rows.${index}.discount.value`; discount.type = 'text'; discount.inputMode = 'decimal'; discount.value = row.discount || '0'; discount.addEventListener('input',() => row.discount = discount.value); field('خصم السطر بمبلغ ₪',discount);
            card.append(grid); container.append(card);
        });
    }
    if (exchange) {
        payment(el('exchange-payments'));
        el('exchange-add-payment').addEventListener('click',() => { payment(el('exchange-payments')); invalidate(); });
        el('exchange-product-search').addEventListener('input',() => {
            clearTimeout(searchTimer); searchRequest?.abort(); const q = el('exchange-product-search').value.trim(); const container = el('exchange-product-results'); container.hidden = true; if (!q) return;
            searchTimer = setTimeout(async () => {
                const controller = new AbortController(); searchRequest = controller;
                try {
                    const result = await ui.request(config.catalogUrl+'?'+new URLSearchParams({ branch_id: config.branchId,q }),{ signal: controller.signal });
                    if (el('exchange-product-search').value.trim() !== q) return; container.replaceChildren();
                    result.data.forEach(product => product.variants.forEach(variant => {
                        const button = ui.element('button','',product.name+' — '+variant.color+' / '+variant.size+' — متاح '+variant.available+' — '+variant.unit_price+' ₪');
                        button.type = 'button'; button.disabled = variant.available <= 0;
                        button.addEventListener('click',() => {
                            const existing = rows.find(row => row.product_variant_id === variant.product_variant_id);
                            if (existing) existing.quantity = Number(existing.quantity)+1; else rows.push({ ...variant,name: product.name,quantity: 1,discount: '0' });
                            container.hidden = true; el('exchange-product-search').value = ''; renderRows(); invalidate();
                        }); container.append(button);
                    })); container.hidden = false;
                } catch (failure) { if (failure.name !== 'AbortError') ui.error(form,failure); }
            },250);
        });
        el('exchange-product-search').addEventListener('keydown',event => { if (event.key === 'Enter') event.preventDefault(); });
    }
    form.addEventListener('submit',async event => {
        event.preventDefault(); if (busy) return; if (!reviewed) { el('adjustment-preview-status').textContent = 'راجع أسباب المنع الظاهرة ثم أعد المحاولة.'; preview(); return; } busy = true; clearTimeout(timer); request?.abort(); ui.error(form,''); el('adjustment-fields').disabled = true;
        try { const result = await ui.request(config.storeUrl,{ validationScope: form, method: 'POST',data: payload({ forceRounding: true }) }); dirty = false; busy = false; location.assign(result.url); }
        catch (failure) { ui.error(form,failure); busy = false; el('adjustment-fields').disabled = false; invalidate(); }
    });
    window.addEventListener('beforeunload',event => { if (dirty || busy) { event.preventDefault(); event.returnValue = ''; } });
})();
