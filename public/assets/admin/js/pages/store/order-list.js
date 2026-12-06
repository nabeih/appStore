document.querySelectorAll('[data-order-quick]').forEach(button => {
    const dialog = document.getElementById(button.dataset.orderQuick);
    const frame = dialog.querySelector('iframe');
    button.addEventListener('click', () => {
        if (!frame.src) frame.src = button.dataset.src;
        dialog.showModal();
    });
    dialog.querySelector('[data-order-quick-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { if (frame.src) window.location.reload(); });
});
