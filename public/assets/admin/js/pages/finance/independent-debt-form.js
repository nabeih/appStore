(() => {
    'use strict';

    document.querySelectorAll('[data-independent-debt-form]').forEach(form => {
        const panels = {
            compensation: form.querySelector('[data-independent-debt-section="compensation"]'),
            opening: form.querySelector('[data-independent-debt-section="opening"]'),
        };
        const selectedKind = () => form.querySelector('input[name="kind"]:checked')?.value || 'compensation';
        const update = () => {
            const kind = selectedKind();
            Object.entries(panels).forEach(([panelKind, panel]) => {
                if (!panel) return;
                const active = panelKind === kind;
                panel.hidden = !active;
                panel.querySelectorAll('input, select, textarea').forEach(control => {
                    control.disabled = !active;
                });
            });
        };

        form.querySelectorAll('input[name="kind"]').forEach(control => control.addEventListener('change', update));
        update();
    });
})();
