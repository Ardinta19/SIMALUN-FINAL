import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-secure-demo-pay.js', 'utf8');
const path = '/demo-aman/' + 'a'.repeat(64);
const wait = () => new Promise((resolve) => setImmediate(resolve));

function setup(origin = 'https://tunnel.example.test', fetchImpl = async () => ({ ok: true, redirected: false, json: async () => ({ url: path, expires_in: 600 }) })) {
    const dom = new JSDOM(`<!doctype html><div data-secure-demo>
      <form method="post" action="/sewa/unit/1/izin-demo" data-secure-demo-form>
        <input name="_token" value="csrf-test"><input type="number" name="amount" value="90000" required data-secure-demo-amount>
        <button type="button" data-secure-demo-choice="27000">DP</button><button type="submit" data-secure-demo-submit>Buat</button>
      </form><p data-secure-demo-status></p><div data-secure-demo-result hidden><strong data-secure-demo-label></strong>
        <a data-secure-demo-link></a><div data-secure-demo-qr></div></div></div>`, { url: origin + '/sewa/unit/1', runScripts: 'outside-only' });
    const { window } = dom;
    let timer;
    let rendered;
    window.fetch = fetchImpl;
    window.setTimeout = (fn) => { timer = fn; return 1; };
    window.clearTimeout = () => {};
    window.QRCode = class { constructor(box, opts) { rendered = opts.text; box.innerHTML = '<canvas></canvas>'; } };
    window.QRCode.CorrectLevel = { M: 'M' };
    window.eval(source);
    const form = window.document.querySelector('form');
    const send = () => form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }));
    return { dom, window, form, send, expire: () => timer?.(), rendered: () => rendered };
}

test('tautan dan QR mengikuti origin serta nominal yang diserahkan server', async () => {
    for (const origin of ['https://tunnel.example.test', 'http://127.0.0.1:8000']) {
        let sent;
        const t = setup(origin, async (url, options) => { sent = { url, options }; return { ok: true, redirected: false, json: async () => ({ url: path, expires_in: 600 }) }; });
        t.window.document.querySelector('[data-secure-demo-choice]').click();
        t.send(); await wait();
        assert.equal(new URL(sent.url).origin, origin);
        assert.equal(sent.options.body.get('amount'), '27000');
        assert.equal(sent.options.body.get('_token'), 'csrf-test');
        assert.equal(t.window.document.querySelector('[data-secure-demo-link]').href, origin + path);
        assert.equal(t.rendered(), origin + path);
        assert.match(t.window.document.querySelector('[data-secure-demo-label]').textContent, /27\.000/);
        assert.equal(t.window.document.querySelector('[data-secure-demo-result]').hidden, false);
        t.expire();
        assert.equal(t.window.document.querySelector('[data-secure-demo-result]').hidden, true);
        assert.equal(t.window.document.querySelector('[data-secure-demo-link]').hasAttribute('href'), false);
        t.dom.window.close();
    }
});

test('respons lama tidak ditampilkan bila nominal berubah saat permintaan berjalan', async () => {
    let resolveFetch;
    const t = setup('https://tunnel.example.test', () => new Promise((resolve) => { resolveFetch = resolve; }));
    t.send();
    t.window.document.querySelector('[data-secure-demo-choice]').click();
    resolveFetch({ ok: true, redirected: false, json: async () => ({ url: path, expires_in: 600 }) });
    await wait();
    assert.equal(t.window.document.querySelector('[data-secure-demo-result]').hidden, true);
    assert.match(t.window.document.querySelector('[data-secure-demo-status]').textContent, /Nominal berubah/);
    t.dom.window.close();
});

test('jawaban lintas origin atau malformed tidak ditampilkan', async () => {
    for (const url of ['https://evil.example/demo-aman/' + 'a'.repeat(64), '//evil.example/demo-aman/' + 'a'.repeat(64), path + '?x=1']) {
        const t = setup('https://tunnel.example.test', async () => ({ ok: true, redirected: false, json: async () => ({ url, expires_in: 600 }) }));
        t.send(); await wait();
        assert.equal(t.window.document.querySelector('[data-secure-demo-result]').hidden, true);
        assert.match(t.window.document.querySelector('[data-secure-demo-status]').textContent, /belum dapat dibuat/);
        t.dom.window.close();
    }
});

test('tautan langsung tetap bisa dipakai ketika pustaka QR gagal', async () => {
    const t = setup();
    t.window.QRCode = undefined;
    t.send(); await wait();
    assert.equal(t.window.document.querySelector('[data-secure-demo-result]').hidden, false);
    assert.equal(t.window.document.querySelector('[data-secure-demo-link]').href, 'https://tunnel.example.test' + path);
    assert.match(t.window.document.querySelector('[data-secure-demo-qr]').textContent, /QR tidak tersedia/);
    t.dom.window.close();
});

test('tautan disembunyikan ketika halaman dipulihkan dari riwayat', async () => {
    const t = setup();
    t.send(); await wait();
    t.window.dispatchEvent(new t.window.PageTransitionEvent('pageshow', { persisted: true }));
    assert.equal(t.window.document.querySelector('[data-secure-demo-result]').hidden, true);
    assert.equal(t.window.document.querySelector('[data-secure-demo-link]').hasAttribute('href'), false);
    t.dom.window.close();
});

test('bila fetch tidak tersedia, form tetap dikirim secara normal', () => {
    const t = setup();
    t.window.fetch = undefined;
    assert.equal(t.send(), true);
    t.dom.window.close();
});

test('fallback tanpa JavaScript tidak menjanjikan QR yang tidak dapat digambar', () => {
    const blade = readFileSync('resources/views/rental/unit/_secure_demo_payment.blade.php', 'utf8');
    assert.match(blade, /Tanpa JavaScript[\s\S]*QR memerlukan JavaScript/);
    assert.match(blade, /salin tautan secara pribadi/);
});
