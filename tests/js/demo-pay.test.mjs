import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-demo-pay.js', 'utf8');

function setup({ withQr = true, initialAmount = '' } = {}) {
    const dom = new JSDOM(`<!doctype html>
        <div data-demo-pay data-demo-base="https://demo.example.test/" data-demo-reference="BK-261221-001" data-demo-unit="77" data-demo-payable="90000" data-demo-dp="27000" data-demo-remaining="90000">
            <p class="bk-demo-pay__actions">
                <button type="button" data-demo-amount="27000" aria-pressed="false">DP minimum</button>
                <button type="button" data-demo-amount="90000" aria-pressed="true">Pelunasan sisa</button>
            </p>
            <a data-demo-direct href="https://demo.example.test/pembayaran-demo/BK-261221-001?nominal=90000&amp;unit=77">Buka konfirmasi demo di perangkat ini</a>
            <div data-demo-qr><img alt="cadangan statis"></div>
            <p>Nominal demo: <strong data-demo-amount-label>Rp 90.000</strong></p>
        </div>
        <input id="payment-amount" type="number" value="${initialAmount}">`, {
        url: 'https://example.test/unit', runScripts: 'outside-only',
    });
    const { window } = dom;
    const renders = [];
    if (withQr) {
        window.QRCode = class FakeQRCode {
            constructor(element, options) {
                renders.push(options);
                element.dataset.qrText = options.text;
                element.innerHTML = '<canvas></canvas>';
            }
        };
        window.QRCode.CorrectLevel = { M: 'M' };
    }
    window.eval(source);
    return { dom, window, renders };
}

test('isi QR demo menyebut referensi pesanan dan nominal berformat rupiah', () => {
    const { window } = setup();
    const api = window.BerkahDemoPay;
    const text = api.buildText({ reference: 'BK-261221-002', amount: 27000 });

    assert.match(text, /SIBERKAH DEMO - BUKAN PEMBAYARAN SUNGGUHAN/);
    assert.match(text, /Referensi pesanan demo: BK-261221-002/);
    assert.match(text, /Nominal demo: Rp 27\.000/);
    assert.equal(api.formatRupiah(1000000), '1.000.000');
});

test('isi QR demo kini tautan halaman pembayaran demo dengan nominal terpilih', () => {
    const { window } = setup();
    const api = window.BerkahDemoPay;
    const url = api.buildUrl({
        base: 'https://demo.example.test/',
        reference: 'BK-261221-002', unit: 78, amount: 27000, payable: 90000, dp: 27000, remaining: 90000,
    });

    assert.equal(url, 'https://demo.example.test/pembayaran-demo/BK-261221-002?nominal=27000&tagihan=90000&dp=27000&sisa=90000&unit=78');
});

test('QR awal mengikuti sisa tagihan, lalu berubah mengikuti DP dan nominal ketikan', () => {
    const { dom, window, renders } = setup();
    const qrBox = window.document.querySelector('[data-demo-qr]');
    const input = window.document.getElementById('payment-amount');

    assert.equal(qrBox.dataset.qrText, 'https://demo.example.test/pembayaran-demo/BK-261221-001?nominal=90000&tagihan=90000&dp=27000&sisa=90000&unit=77');
    assert.equal(renders.length, 1);
    const direct = window.document.querySelector('[data-demo-direct]');
    assert.equal(direct.href, qrBox.dataset.qrText);

    window.document.querySelector('[data-demo-amount="27000"]').dispatchEvent(
        new window.MouseEvent('click', { bubbles: true }),
    );
    assert.equal(input.value, '27000');
    assert.match(qrBox.dataset.qrText, /nominal=27000/);
    assert.equal(direct.href, qrBox.dataset.qrText);
    assert.equal(window.document.querySelector('[data-demo-amount-label]').textContent, 'Rp 27.000');

    input.value = '50000';
    input.dispatchEvent(new window.Event('input', { bubbles: true }));
    assert.match(qrBox.dataset.qrText, /nominal=50000/);
    assert.equal(direct.href, qrBox.dataset.qrText);

    // Nominal kosong tidak menggambar QR baru; QR terakhir tetap utuh.
    const before = renders.length;
    input.value = '';
    input.dispatchEvent(new window.Event('input', { bubbles: true }));
    assert.equal(renders.length, before);
    assert.match(qrBox.dataset.qrText, /nominal=50000/);

    dom.window.close();
});

test('URL QR lama tanpa unit tetap terbentuk, QR baru membedakan dua unit dalam satu pesanan', () => {
    const { dom, window } = setup();
    const data = { base: 'https://demo.example.test', reference: 'BK-satu', amount: 30000 };
    const old = window.BerkahDemoPay.buildUrl(data);
    assert.equal(old, 'https://demo.example.test/pembayaran-demo/BK-satu?nominal=30000');
    const first = new URL(window.BerkahDemoPay.buildUrl({ ...data, unit: 1 }));
    const second = new URL(window.BerkahDemoPay.buildUrl({ ...data, unit: 2 }));
    assert.equal(first.searchParams.get('unit'), '1');
    assert.equal(second.searchParams.get('unit'), '2');
    assert.notEqual(first.href, second.href);
    dom.window.close();
});

const landing = readFileSync('resources/views/rental/demo-payment.blade.php', 'utf8');
const landingScript = [...landing.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(match => match[1]).join('\n');

test('formulir HP mencegah ketukan ganda saat mengirim dan pulih ketika kembali dari riwayat', () => {
    const dom = new JSDOM(`<!doctype html><form data-demo-confirm>
        <input type="hidden" name="amount" value="30000">
        <button type="submit">Kirim konfirmasi demo</button>
    </form>`, { url: 'https://demo.example.test/pembayaran-demo/BK-satu?nominal=30000', runScripts: 'outside-only' });
    const { window } = dom;
    window.eval(landingScript);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    const form = window.document.querySelector('form');
    const button = form.querySelector('button');
    const first = new window.Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(first);
    assert.equal(first.defaultPrevented, false);
    assert.equal(button.disabled, true);
    assert.equal(button.textContent, 'Mengirim konfirmasi…');
    assert.equal(form.elements.amount.value, '30000');

    const second = new window.Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(second);
    assert.equal(second.defaultPrevented, true);

    window.dispatchEvent(new window.Event('pageshow'));
    assert.equal(button.disabled, false);
    assert.equal(button.textContent, 'Kirim konfirmasi demo');
    assert.notEqual(form.dataset.submitting, 'true');
    dom.window.close();
});

test('halaman sukses tanpa formulir tetap bisa menggambar QR dan bukti tidak diwajibkan', () => {
    const dom = new JSDOM('<!doctype html><div data-demo-qr></div>', {
        url: 'https://demo.example.test/pembayaran-demo/BK-satu?nominal=30000&unit=1', runScripts: 'outside-only',
    });
    const { window } = dom;
    let encoded;
    window.QRCode = class { constructor(box, options) { encoded = options.text; } };
    window.QRCode.CorrectLevel = { M: 'M' };
    window.eval(landingScript);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    assert.equal(encoded, window.location.href);
    const fileInput = landing.match(/<input id="demo-proof"[^>]*>/)?.[0];
    assert.ok(fileInput);
    assert.doesNotMatch(fileInput, /\brequired\b/);
    assert.doesNotMatch(landing, /data-demo-copy|clipboard\.writeText/);
    dom.window.close();
});

test('tautan langsung mengikuti nominal meski pustaka QR tidak tersedia dan saat kembali ke halaman', () => {
    const { dom, window, renders } = setup({ withQr: false, initialAmount: '35000' });
    const link = window.document.querySelector('[data-demo-direct]');
    const input = window.document.getElementById('payment-amount');
    assert.equal(new URL(link.href).searchParams.get('nominal'), '35000');
    assert.equal(new URL(link.href).searchParams.get('unit'), '77');
    assert.equal(renders.length, 0);
    window.document.querySelector('[data-demo-amount="27000"]').click();
    assert.equal(new URL(link.href).searchParams.get('nominal'), '27000');
    input.value = '50000';
    window.dispatchEvent(new window.Event('pageshow'));
    assert.equal(new URL(link.href).searchParams.get('nominal'), '50000');
    assert.equal(window.document.querySelector('[data-demo-amount-label]').textContent, 'Rp 50.000');
    dom.window.close();
});

test('tautan server memiliki fallback nominal awal dan petunjuk bila JavaScript mati', () => {
    const view = readFileSync('resources/views/rental/unit.blade.php', 'utf8');
    assert.match(view, /data-demo-direct href="\{\{ route\('rental\.payment\.demo', \['reference' => \$orderReference, 'nominal' => \$qrisSisa, 'unit' => \$unit->id\]\) \}\}"/);
    assert.match(view, /<noscript><p class="notice">Tanpa JavaScript, tautan memakai nominal sisa tagihan awal/);
    assert.match(view, /Buka konfirmasi demo di perangkat ini/);
});

test('tombol kembali berupa tautan aman yang tersedia juga sesudah form diganti pesan sukses', () => {
    const section = landing.match(/<p><a class="demo-back"[\s\S]*?<\/a><\/p>/)?.[0];
    assert.ok(section);
    assert.match(section, /href="\{\{ \$returnUrl \}\}"/);
    assert.match(section, /Kembali ke detail unit/);
    assert.match(section, /Kembali ke daftar pesanan/);
    assert.ok(landing.indexOf(section) > landing.indexOf('</form>'));
    assert.doesNotMatch(section, /javascript:|history\.back|document\.referrer/);
    assert.match(landing, /@guest<p class="demo-note">Untuk melihat pesanan, masuk sebagai pelanggan pemilik pesanan\.<\/p>@endguest/);
});
