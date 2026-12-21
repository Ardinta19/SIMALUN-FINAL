import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-payment-countdown.js', 'utf8');

function setup(server = '1000', deadline = '1090') {
    const dom = new JSDOM(`<!doctype html><div data-payment-countdowns data-server-time="${server}">
      <strong data-payment-countdown="${deadline}">Tanggal WIB</strong>
      <button>Kirim</button></div>`, { runScripts: 'outside-only' });
    const { window } = dom;
    let elapsed = 0;
    let tick;
    let cleared = false;
    Object.defineProperty(window.performance, 'now', { value: () => elapsed });
    window.setInterval = (callback) => { tick = callback; return 42; };
    window.clearInterval = () => { cleared = true; };
    window.eval(source);
    return { dom, window, advance: (ms) => { elapsed = ms; tick?.(); }, cleared: () => cleared };
}

test('menghitung dari waktu server dan berhenti tanpa mematikan formulir', () => {
    const t = setup();
    const label = t.window.document.querySelector('strong');
    assert.equal(label.textContent, '0 hari 0 jam 1 menit 30 detik');
    t.advance(89999);
    assert.equal(label.textContent, '0 hari 0 jam 0 menit 1 detik');
    t.advance(90000);
    assert.match(label.textContent, /Waktu batas tiba/);
    assert.equal(t.cleared(), true);
    assert.equal(t.window.document.querySelector('button').disabled, false);
    t.dom.window.close();
});

test('waktu yang sudah lewat tidak menjadi hitungan negatif', () => {
    const t = setup('1000', '900');
    assert.match(t.window.document.querySelector('strong').textContent, /Waktu batas tiba/);
    t.dom.window.close();
});

test('input server atau tenggat rusak mempertahankan fallback tanggal', () => {
    for (const pair of [['rusak', '1000'], ['1000', 'rusak'], ['', '1000']]) {
        const t = setup(...pair);
        assert.equal(t.window.document.querySelector('strong').textContent, 'Tanggal WIB');
        t.dom.window.close();
    }
});

test('halaman menyatakan aturan server dan tidak menjanjikan pembayaran otomatis', () => {
    const view = readFileSync('resources/views/rental/unit.blade.php', 'utf8');
    assert.match(view, /data-payment-countdowns/);
    assert.match(view, /Batas akhir toleransi/);
    assert.match(view, /bergantung pada status unit dan pemeriksaan server/);
    assert.match(view, /payment_review_hold/);
    assert.match(view, /berkah-payment-countdown\.js/);
});
