const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { openChrome } = require('./ChromeSession.cjs');

async function main() {
    const root = path.resolve(__dirname, '../..');
    const script = await fs.readFile(path.join(root, 'public/assets/admin/js/pages/store/order-payment.js'), 'utf8');
    const completeScript = await fs.readFile(path.join(root, 'public/assets/admin/js/pages/store/order-complete.js'), 'utf8');
    const listScript = await fs.readFile(path.join(root, 'public/assets/admin/js/pages/store/order-list.js'), 'utf8');
    const css = await fs.readFile(path.join(root, 'public/assets/admin/css/pages/store/commerce.css'), 'utf8');
    const html = `<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><style>${css}</style><body class="commerce-page">
        <form class="commerce-form" data-order-transition>
            <fieldset class="store-order-action-choices"><label><input type="radio" name="action" value="dispatch" data-transition-action>إخراج</label><label><input type="radio" name="action" value="deliver" data-transition-action>تسليم</label></fieldset>
            <label data-transition-courier-wrap>المزوّد<input name="courier_name" data-transition-courier></label>
            <label data-transition-minimum-wrap>تأكيد<input type="checkbox" name="below_minimum_confirmed"></label>
        </form>
        <form class="commerce-form" data-order-payment>
            <select name="kind" data-payment-kind><option value="collect">قبض</option><option value="remit">توريد</option></select>
            <label data-received-by-wrap><select name="received_by" data-received-by><option value="store">المحل</option><option value="courier">المزوّد</option></select></label>
            <label data-payment-method-wrap><select name="method" data-payment-method><option value="cash">نقد</option><option value="bank">بنك</option><option value="wallet">محفظة</option></select></label>
            <label data-payment-account-wrap><select name="account_id" data-payment-account><option value=""></option><option value="1" data-type="cash">صندوق تجريبي</option><option value="2" data-type="bank">بنك تجريبي</option></select></label>
            <label data-payment-reference-wrap><input name="reference"></label>
            <label data-payment-confirm-wrap><input name="confirmed" type="checkbox"></label>
            <p data-payment-feedback hidden></p><button data-payment-submit>حفظ</button>
        </form>
        <form data-order-complete data-total-minor="5500" data-fee-minor="1200">
            <input name="amount" data-complete-amount value="55.00"><p data-complete-preview></p>
            <select name="received_by" data-complete-receiver><option value="store">المحل</option><option value="courier">المندوب</option></select>
            <label data-complete-method-wrap><select name="method" data-complete-method><option value="cash">نقد</option><option value="bank">بنك</option></select></label>
            <label data-complete-account-wrap><select name="account_id" data-complete-account><option value=""></option><option value="1" data-type="cash">صندوق</option><option value="2" data-type="bank">بنك</option></select></label>
            <label data-complete-reference-wrap><input name="reference"></label>
            <label data-complete-offset-wrap><input name="provider_offset" type="checkbox" value="1"></label>
            <label data-complete-remitted-wrap><input name="remitted_amount" value="0.00"></label>
            <label data-complete-remit-account-wrap><select name="remit_account_id"><option value=""></option><option value="1" data-type="cash">صندوق</option></select></label>
            <label data-complete-remit-method-wrap><select name="remit_method"><option value="cash">نقد</option></select></label>
            <label data-complete-confirm-wrap><input name="confirmed" type="checkbox" value="1"></label>
        </form><button data-order-quick="quick-order-1" data-src="about:blank">إجراء الطلب</button>
        <dialog id="quick-order-1" class="store-order-quick-dialog"><header><button data-order-quick-close>إغلاق</button></header><iframe></iframe></dialog>
        <script>${script}</script><script>${completeScript}</script><script>${listScript}</script></body></html>`;
    const chrome = await openChrome('store-order-controls');
    try {
        await chrome.navigate('data:text/html;charset=utf-8,' + encodeURIComponent(html));
        const evaluate = expression => chrome.evaluate(expression);
        const change = (selector, value) => evaluate(`(() => { const field = document.querySelector(${JSON.stringify(selector)}); if (field.type === 'radio') field.checked = true; else field.value = ${JSON.stringify(value)}; field.dispatchEvent(new Event('change', { bubbles: true })); return true; })()`);

        assert.equal(await evaluate('getComputedStyle(document.querySelector("[data-transition-courier-wrap]")).display'), 'none');
        await change('[data-transition-action][value="dispatch"]', 'dispatch');
        assert.equal(await evaluate('document.querySelector("[data-transition-courier]").required'), true);
        await change('[data-transition-action][value="deliver"]', 'deliver');
        assert.equal(await evaluate('document.querySelector("[data-transition-courier]").disabled'), true);
        assert.notEqual(await evaluate('getComputedStyle(document.querySelector("[data-transition-minimum-wrap]")).display'), 'none');

        await change('[data-received-by]', 'courier');
        assert.equal(await evaluate('document.querySelector("[data-payment-account]").disabled'), true);
        assert.equal(await evaluate('document.querySelector("[data-payment-method]").value'), 'cash');
        assert.equal(await evaluate('new FormData(document.querySelector("[data-order-payment]")).get("account_id")'), null);
        await change('[data-payment-kind]', 'remit');
        assert.equal(await evaluate('new FormData(document.querySelector("[data-order-payment]")).get("received_by")'), 'store');
        await change('[data-payment-method]', 'bank');
        assert.equal(await evaluate('document.querySelector("[data-payment-confirm-wrap]").hidden'), false);
        assert.equal(await evaluate('document.querySelector("[data-payment-reference-wrap] input").disabled'), false);
        assert.equal(await evaluate('document.querySelector("[data-payment-account] option[value=" + JSON.stringify("2") + "]").disabled'), false);
        await change('[data-payment-method]', 'wallet');
        assert.equal(await evaluate('document.querySelector("[data-payment-submit]").disabled'), true);
        assert.equal(await evaluate('document.querySelector("[data-payment-feedback]").hidden'), false);
        await change('[data-payment-method]', 'cash');
        assert.equal(await evaluate('document.querySelector("[data-payment-submit]").disabled'), false);

        assert.equal(await evaluate('document.querySelector("[data-complete-offset-wrap]").hidden'), true);
        await change('[data-complete-receiver]', 'courier');
        assert.equal(await evaluate('document.querySelector("[data-complete-account]").disabled'), true);
        assert.equal(await evaluate('document.querySelector("[data-complete-offset-wrap]").hidden'), false);
        await evaluate('document.querySelector("[name=provider_offset]").click()');
        assert.equal(await evaluate('document.querySelector("[data-complete-preview]").textContent.includes("43.00")'), true);
        await change('[name=remitted_amount]', '43.00');
        assert.equal(await evaluate('document.querySelector("[data-complete-preview]").textContent.includes("0.00")'), true);
        await change('[data-complete-receiver]', 'store');
        assert.equal(await evaluate('new FormData(document.querySelector("[data-order-complete]")).get("provider_offset")'), null);
        assert.equal(await evaluate('new FormData(document.querySelector("[data-order-complete]")).get("remitted_amount")'), null);
        await evaluate('document.querySelector("[data-order-quick]").click()');
        assert.equal(await evaluate('document.querySelector(".store-order-quick-dialog").open'), true);

        for (const width of [1440, 390]) {
            await chrome.viewport(width);
            assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true);
        }
        assert.deepEqual(chrome.errors, []);
        process.stdout.write('Store order controls passed in Chrome (desktop and mobile).\n');
    } finally {
        chrome.close();
    }
}

main().catch(error => { process.stderr.write(String(error.stack || error) + '\n'); process.exitCode = 1; });
