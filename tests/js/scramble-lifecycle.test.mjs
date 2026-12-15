import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-scramble.js', 'utf8');

function setup(live = 'polite') {
    const dom = new JSDOM(`<!doctype html><span id="amount" ${live === null ? '' : `aria-live="${live}"`}>Rp 10.000</span>`, { url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    const frames = new Map();
    const allFrames = new Map();
    let next = 1, handler;
    const motion = { matches: false, addEventListener(type, fn) { if (type === 'change') handler = fn; } };
    window.matchMedia = () => motion;
    window.requestAnimationFrame = fn => { const id = next++; frames.set(id, fn); allFrames.set(id, fn); return id; };
    window.cancelAnimationFrame = id => frames.delete(id);
    window.Math.random = () => 0;
    window.eval(source);
    return { dom, window, node: window.document.querySelector('#amount'), frames, allFrames, motion, change: () => handler(), tick(now) { const pending = [...frames.values()]; frames.clear(); pending.forEach(fn => fn(now)); } };
}

test('pembaruan angka berturut-turut mengembalikan aria-live asli dan hanya nilai terbaru', () => {
    const t = setup();
    t.window.bkScramble(t.node, 'Rp 20.000');
    assert.equal(t.node.getAttribute('aria-live'), 'off');
    const obsolete = [...t.allFrames.values()][0];
    t.window.bkScramble(t.node, 'Rp 30.000');
    obsolete(1000); // callback usang, seandainya masih datang setelah cancel
    t.tick(0); t.tick(500);
    assert.equal(t.node.textContent, 'Rp 30.000');
    assert.equal(t.node.getAttribute('aria-live'), 'polite');
    assert.equal(t.frames.size, 0);
    assert.equal(t.node.classList.contains('is-scrambling'), false);
    t.dom.window.close();
});

test('nilai yang kebetulan sudah sama saat animasi mengembalikan aria-live', () => {
    const t = setup();
    t.window.bkScramble(t.node, 'Rp 20.000');
    assert.equal(t.node.textContent, 'Rp 00.000');
    t.window.bkScramble(t.node, 'Rp 00.000');
    assert.equal(t.node.getAttribute('aria-live'), 'polite');
    assert.equal(t.node.classList.contains('is-scrambling'), false);
    assert.equal(t.frames.size, 0);
    t.dom.window.close();
});

test('preferensi gerak berubah saat animasi: nilai akhir dan aria-live dipulihkan', () => {
    const t = setup('assertive');
    t.window.bkScramble(t.node, 'Rp 55.000');
    t.motion.matches = true; t.change();
    assert.equal(t.node.textContent, 'Rp 55.000');
    assert.equal(t.node.getAttribute('aria-live'), 'assertive');
    assert.equal(t.frames.size, 0);
    t.window.bkScramble(t.node, 'Rp 60.000');
    assert.equal(t.node.textContent, 'Rp 60.000');
    assert.equal(t.frames.size, 0);
    t.dom.window.close();
});

test('pagehide menyelesaikan nilai terbaru tanpa mengubah aria-live yang memang off', () => {
    const t = setup('off');
    t.window.bkScramble(t.node, 'Rp 98.000');
    t.window.dispatchEvent(new t.window.PageTransitionEvent('pagehide', { persisted: true }));
    assert.equal(t.node.textContent, 'Rp 98.000');
    assert.equal(t.node.getAttribute('aria-live'), 'off');
    assert.equal(t.frames.size, 0);
    t.dom.window.close();
});

test('durasi invalid tidak menyebabkan animasi tanpa akhir', () => {
    for (const duration of [-1, Infinity, 'keliru']) {
        const t = setup(null);
        t.window.bkScramble(t.node, 'Rp 42.000', { duration });
        t.tick(0); t.tick(500);
        assert.equal(t.node.textContent, 'Rp 42.000');
        assert.equal(t.node.hasAttribute('aria-live'), false);
        assert.equal(t.frames.size, 0);
        t.dom.window.close();
    }
});

test('halaman tersembunyi segera menyelesaikan animasi dan nilai baru tanpa frame', () => {
    const t = setup();
    t.window.bkScramble(t.node, 'Rp 45.000');
    Object.defineProperty(t.window.document, 'hidden', { configurable: true, value: true });
    t.window.document.dispatchEvent(new t.window.Event('visibilitychange'));
    assert.equal(t.node.textContent, 'Rp 45.000');
    assert.equal(t.node.getAttribute('aria-live'), 'polite');
    t.window.bkScramble(t.node, 'Rp 50.000');
    assert.equal(t.node.textContent, 'Rp 50.000');
    assert.equal(t.frames.size, 0);
    t.dom.window.close();
});

test('perubahan aria-live oleh komponen lain tidak ditimpa saat animasi selesai', () => {
    const t = setup();
    t.window.bkScramble(t.node, 'Rp 45.000');
    t.node.setAttribute('aria-live', 'assertive');
    t.tick(0); t.tick(500);
    assert.equal(t.node.getAttribute('aria-live'), 'assertive');
    t.dom.window.close();
});
