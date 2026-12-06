(() => {
    'use strict';
    const form = document.getElementById('opening-draft-edit'); if (!form) return;
    const counted = document.querySelector('[data-progressive-opening] [data-progressive-counted]');
    if (counted && !counted.value) counted.value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    form.addEventListener('submit',async event => {
        event.preventDefault(); if (form.dataset.busy) return;
        form.querySelectorAll('[data-draft-item]').forEach((row, index) => { row.querySelector('[data-draft-quantity]').dataset.validationField = `rows.${index}.quantity`; row.querySelector('[data-draft-cost]').dataset.validationField = `rows.${index}.cost`; });
        const data = { version: Number(form.dataset.version), opening_date: form.querySelector('[data-draft-date]').value, rows: [...form.querySelectorAll('[data-draft-item]')].map(row => ({
            id: Number(row.dataset.draftItem), quantity: row.querySelector('[data-draft-quantity]').value, cost: row.querySelector('[data-draft-cost]').value,
        })) };
        form.dataset.busy = '1'; form.querySelector('fieldset').disabled = true; SalesUI.error(form,'');
        try { const result = await SalesUI.request(form.dataset.url,{ validationScope: form, method: 'PUT',data }); location.assign(result.url); }
        catch (failure) { SalesUI.error(form,failure); delete form.dataset.busy; form.querySelector('fieldset').disabled = false; }
    });
})();
