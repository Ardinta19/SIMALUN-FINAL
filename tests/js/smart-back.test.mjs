import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-smart-back.js', 'utf8');

function setup(referrer = 'https://example.test/pesanan', href = '/pesanan') {
    const dom = new JSDOM(`<!doctype html><a data-smart-back href="${href}">Kembali</a><button type="button">Lain</button>`, {
        url: 'https://example.test/unit', referrer, runScripts: 'outside-only',
    });
    const { window } = dom;
    window.history.pushState({}, '', '/unit');
    let calls = 0;
    window.history.back = () => { calls++; };
    window.eval(source);
    return { dom, window, calls: () => calls };
}

function click(window, element, extra = {}) {
    const event = new window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ...extra });
    element.dispatchEvent(event);
    return event.defaultPrevented;
}

test('klik ganda kembali tidak memanggil riwayat dua kali atau memblokir tombol lain', () => {
    const { dom, window, calls } = setup();
    const back = window.document.querySelector('[data-smart-back]');
    assert.equal(click(window, back), true);
    assert.equal(click(window, back), true);
    assert.equal(calls(), 1);
    assert.equal(click(window, window.document.querySelector('button')), false);
    dom.window.close();
});

test('halaman yang dipulihkan dari back-forward cache bisa memakai kembali lagi', () => {
    const { dom, window, calls } = setup();
    const back = window.document.querySelector('[data-smart-back]');
    assert.equal(click(window, back), true);
    window.dispatchEvent(new window.PageTransitionEvent('pageshow', { persisted: true }));
    assert.equal(click(window, back), true);
    assert.equal(calls(), 2);
    dom.window.close();
});

test('referrer luar atau tujuan berbeda tidak memakai riwayat', () => {
    for (const [referrer, href] of [
        ['https://outside.test/pesanan', '/pesanan'],
        ['https://example.test/lain', '/pesanan'],
        ['https://example.test/pesanan', 'https://outside.test/pesanan'],
    ]) {
        const { dom, window, calls } = setup(referrer, href);
        // Cegah navigasi sungguhan oleh jsdom setelah pemeriksaan listener.
        const link = window.document.querySelector('[data-smart-back]');
        let beforeDefault;
        window.document.addEventListener('click', e => { beforeDefault = e.defaultPrevented; e.preventDefault(); });
        click(window, link);
        assert.equal(beforeDefault, false);
        assert.equal(calls(), 0);
        dom.window.close();
    }
});

test('klik dengan tombol pengubah tidak dicegat', () => {
    const { dom, window, calls } = setup();
    let beforeDefault;
    window.document.addEventListener('click', e => { beforeDefault = e.defaultPrevented; e.preventDefault(); });
    click(window, window.document.querySelector('[data-smart-back]'), { ctrlKey: true });
    assert.equal(beforeDefault, false);
    assert.equal(calls(), 0);
    dom.window.close();
});
