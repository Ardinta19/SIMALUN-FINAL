import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-ribbon.js', 'utf8');

function setup({ groupWidth = 200, viewportWidth = 300 } = {}) {
    const dom = new JSDOM('<!doctype html><body><div data-bk-ribbon><div data-bk-ribbon-viewport><div data-bk-ribbon-track><div data-bk-ribbon-group><a id="social" href="/kontak">Kontak</a></div></div></div></div></body>', { url: 'https://example.test/', runScripts: 'outside-only' });
    const { window } = dom;
    const doc = window.document;
    const bar = doc.querySelector('[data-bk-ribbon]');
    const track = doc.querySelector('[data-bk-ribbon-track]');
    const viewport = doc.querySelector('[data-bk-ribbon-viewport]');
    Object.defineProperty(track, 'scrollWidth', { get: () => track.children.length * groupWidth });
    Object.defineProperty(viewport, 'clientWidth', { get: () => viewportWidth });
    Object.defineProperty(doc, 'hidden', { value: false, writable: true, configurable: true });
    window.matchMedia = () => ({ matches: false });
    let next = 1, observer;
    const timers = new Map();
    window.setTimeout = (fn, delay) => { const id = next++; timers.set(id, { fn, delay }); return id; };
    window.clearTimeout = id => timers.delete(id);
    window.IntersectionObserver = class { constructor(fn) { this.fn = fn; observer = this; } observe() {} };
    window.eval(source);
    doc.dispatchEvent(new window.Event('DOMContentLoaded'));
    return { dom, window, doc, bar, track, timers, observer };
}

test('jarak animasi sama dengan satu grup termasuk grup asli', () => {
    const t = setup();
    assert.equal(t.track.children.length, 3);
    assert.equal(t.track.style.getPropertyValue('--bk-ribbon-shift'), '-33.3333%');
    assert.equal(t.bar.classList.contains('is-running'), true);
    const clones = [...t.track.children].slice(1);
    assert.equal(clones.every(node => node.getAttribute('aria-hidden') === 'true'), true);
    assert.equal(clones.every(node => node.querySelector('a').getAttribute('tabindex') === '-1'), true);
    assert.equal(clones.every(node => !node.querySelector('[id]')), true);
    t.dom.window.close();
});

test('ketukan sentuh dilanjutkan setelah click dan jeda, bukan berhenti selamanya', () => {
    const t = setup();
    const pointer = new t.window.Event('pointerup', { bubbles: true });
    Object.defineProperty(pointer, 'pointerType', { value: 'touch' });
    t.bar.dispatchEvent(new t.window.Event('pointerdown', { bubbles: true }));
    t.bar.dispatchEvent(pointer);
    t.bar.dispatchEvent(new t.window.MouseEvent('click', { bubbles: true }));
    assert.equal(t.bar.classList.contains('is-paused'), true);
    const resume = [...t.timers.values()].find(timer => timer.delay === 2000);
    assert.ok(resume);
    resume.fn();
    assert.equal(t.bar.classList.contains('is-paused'), false);
    t.dom.window.close();
});

test('tab kembali terlihat tidak melanjutkan animasi saat strip tetap di luar viewport', () => {
    const t = setup();
    t.observer.fn([{ target: t.bar, isIntersecting: false }]);
    assert.equal(t.bar.classList.contains('is-offscreen'), true);
    t.doc.hidden = true; t.doc.dispatchEvent(new t.window.Event('visibilitychange'));
    t.doc.hidden = false; t.doc.dispatchEvent(new t.window.Event('visibilitychange'));
    assert.equal(t.bar.classList.contains('is-offscreen'), true);
    t.observer.fn([{ target: t.bar, isIntersecting: true }]);
    assert.equal(t.bar.classList.contains('is-offscreen'), false);
    t.dom.window.close();
});

test('layar terlalu lebar untuk batas salinan menggunakan tampilan statis', () => {
    const t = setup({ groupWidth: 100, viewportWidth: 2000 });
    assert.equal(t.track.children.length, 7);
    assert.equal(t.bar.classList.contains('is-static'), true);
    assert.equal(t.bar.classList.contains('is-running'), false);
    t.dom.window.close();
});
