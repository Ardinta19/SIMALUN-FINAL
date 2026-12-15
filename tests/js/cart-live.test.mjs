import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-cart-live.js', 'utf8');

function setup(fetch) {
    const dom = new JSDOM(`<!doctype html>
      <div data-cart-error hidden><span data-cart-error-message></span><a href="/keranjang">Segarkan keranjang</a></div>
      <strong data-cart-total-count>2 unit</strong><span data-cart-summary-count>2 unit</span>
      <div class="cart-shell"><strong data-cart-total>Rp 200.000</strong>
        <article data-cart-group="1|2||" data-cart-stock="2"><span data-cart-count>2</span><span data-cart-subtotal>Rp 200.000</span>
          <form method="post" action="/keranjang/unit/first/kurangi" data-cart-live><button>−</button></form>
          <form method="post" action="/keranjang/unit/first/tambah" data-cart-live><button data-cart-add disabled>+</button></form>
        </article><a data-cart-whatsapp href="https://wa.me/123">WhatsApp</a>
      </div><div data-cart-empty hidden>Keranjangmu masih kosong</div>`,
    { url: 'https://example.test/keranjang', runScripts: 'outside-only' });
    dom.window.fetch = fetch;
    dom.window.eval(source);
    return dom;
}

function send(window) {
    const form = window.document.querySelector('form[data-cart-live]');
    assert.equal(form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true })), false);
}

const settle = () => new Promise(resolve => setImmediate(resolve));
const response = body => Promise.resolve({ ok: true, json: () => Promise.resolve(body) });

test('minus berulang memperbarui jumlah dan menampilkan keranjang kosong tanpa muat ulang', async () => {
    const calls = [];
    const replies = [
        { ok: true, target: '1|2||', count: 1, total: 100000, groups: [{ key: '1|2||', count: 1, subtotal: 100000 }] },
        { ok: true, target: '1|2||', count: 0, total: 0, groups: [] },
    ];
    const dom = setup(url => { calls.push(url); return response(replies.shift()); });
    const { window } = dom;
    send(window); await settle();
    assert.equal(window.document.querySelector('[data-cart-count]').textContent, '1');
    assert.equal(window.document.querySelector('[data-cart-summary-count]').textContent, '1 unit');
    assert.equal(window.document.querySelector('[data-cart-add]').disabled, false);
    assert.equal(window.document.querySelector('[data-cart-whatsapp]').hidden, true);
    send(window); await settle();
    assert.deepEqual(calls, ['https://example.test/keranjang/unit/first/kurangi', 'https://example.test/keranjang/unit/first/kurangi']);
    assert.equal(window.document.querySelector('[data-cart-group]'), null);
    assert.equal(window.document.querySelector('.cart-shell').hidden, true);
    assert.equal(window.document.querySelector('[data-cart-empty]').hidden, false);
    assert.equal(window.document.querySelector('[data-cart-total-count]').textContent, '0 unit');
    dom.window.close();
});

test('kegagalan jaringan menampilkan pilihan segarkan manual dan menahan kiriman ulang', async () => {
    let calls = 0;
    const dom = setup(() => { calls++; return Promise.reject(new Error('offline')); });
    const { window } = dom;
    send(window); await settle();
    const notice = window.document.querySelector('[data-cart-error]');
    assert.equal(notice.hidden, false);
    assert.match(notice.textContent, /belum dapat dipastikan/);
    assert.equal(notice.querySelector('a').getAttribute('href'), '/keranjang');
    assert.equal(window.document.querySelector('form button').disabled, true);
    send(window); await settle();
    assert.equal(calls, 1);
    dom.window.close();
});

test('respons rusak tidak mengosongkan keranjang atau memuat ulang', async () => {
    const dom = setup(() => response({ count: 0 }));
    const { window } = dom;
    send(window); await settle();
    assert.equal(window.document.querySelector('[data-cart-error]').hidden, false);
    assert.equal(window.document.querySelector('[data-cart-empty]').hidden, true);
    assert.notEqual(window.document.querySelector('[data-cart-group]'), null);
    dom.window.close();
});

test('kelompok baru dari tab lain tidak ditampilkan secara parsial', async () => {
    const dom = setup(() => response({ ok: true, target: '1|2||', count: 2, total: 200000, groups: [
        { key: '1|2||', count: 1, subtotal: 100000 },
        { key: '3|0||', count: 1, subtotal: 100000 },
    ] }));
    const { window } = dom;
    send(window); await settle();
    assert.equal(window.document.querySelector('[data-cart-error]').hidden, false);
    assert.equal(window.document.querySelector('[data-cart-count]').textContent, '2');
    dom.window.close();
});

test('permintaan kedua tidak dikirim saat permintaan pertama masih berjalan', async () => {
    let finish;
    let calls = 0;
    const dom = setup(() => { calls++; return new Promise(resolve => { finish = resolve; }); });
    const { window } = dom;
    send(window); send(window);
    assert.equal(calls, 1);
    finish({ ok: true, json: () => Promise.resolve({ ok: true, target: '1|2||', count: 1, total: 100000, groups: [{ key: '1|2||', count: 1, subtotal: 100000 }] }) });
    await settle();
    assert.equal(window.document.querySelector('form').hasAttribute('aria-busy'), false);
    dom.window.close();
});
