import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const radial = readFileSync('public/js/berkah-radial.js', 'utf8');
const controls = readFileSync('public/js/berkah-controls.js', 'utf8');

function radialSetup({ reduce = true } = {}) {
    const menu = id => `<details id="${id}" data-customer-radial><summary>Buka</summary><div class="customer-radial__panel"><a class="customer-radial__item" href="#x">Tujuan</a></div></details>`;
    const dom = new JSDOM(`<!doctype html><body>${menu('a')}${menu('b')}<div id="x"></div></body>`, { url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    window.matchMedia = query => ({ matches: query.includes('prefers-reduced-motion') ? reduce : true, addEventListener() {} });
    const lenis = { stopped: false, start() { this.stopped = false; }, stop() { this.stopped = true; } };
    window.BkMotion = { lenis };
    if (!reduce) window.gsap = { timeline() { return { to() { return this; }, kill() {} }; } };
    window.eval(radial);
    return { dom, window, lenis, a: window.document.querySelector('#a'), b: window.document.querySelector('#b') };
}

function toggle(window, menu, value) {
    menu.open = value;
    menu.dispatchEvent(new window.Event('toggle'));
}

test('toggle tutup busur pertama tidak membuka kunci busur lain yang aktif', async () => {
    const t = radialSetup();
    toggle(t.window, t.a, true);
    assert.equal(t.lenis.stopped, true);
    toggle(t.window, t.b, true);
    assert.equal(t.a.open, false);
    assert.equal(t.b.open, true);
    // Browser dapat mengirim event toggle penutupan lama setelah menu lain buka.
    t.a.dispatchEvent(new t.window.Event('toggle'));
    assert.equal(t.window.document.documentElement.classList.contains('bk-scroll-frozen'), true);
    assert.equal(t.lenis.stopped, true);
    toggle(t.window, t.b, false);
    assert.equal(t.lenis.stopped, false);
    assert.equal(t.window.document.documentElement.classList.contains('bk-scroll-frozen'), false);
    await new Promise(resolve => setTimeout(resolve, 15));
    t.dom.window.close();
});

test('menutup busur tidak menyalakan Lenis bila sheet lain masih mengunci scroll', async () => {
    const t = radialSetup();
    toggle(t.window, t.a, true);
    t.window.document.body.classList.add('fc-scroll-lock');
    toggle(t.window, t.a, false);
    assert.equal(t.lenis.stopped, true);
    assert.equal(t.window.document.documentElement.classList.contains('bk-scroll-frozen'), false);
    await new Promise(resolve => setTimeout(resolve, 15));
    t.dom.window.close();
});

test('membatalkan animasi tutup busur mengunci kembali scroll', async () => {
    const t = radialSetup({ reduce: false });
    toggle(t.window, t.a, true);
    const summary = t.a.querySelector('summary');
    summary.dispatchEvent(new t.window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
    assert.equal(t.lenis.stopped, false);
    summary.dispatchEvent(new t.window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));
    assert.equal(t.a.open, true);
    assert.equal(t.lenis.stopped, true);
    assert.equal(t.window.document.documentElement.classList.contains('bk-scroll-frozen'), true);
    await new Promise(resolve => setTimeout(resolve, 15));
    t.dom.window.close();
});

test('menutup sheet tidak menyalakan Lenis saat busur radial masih terkunci', () => {
    const dom = new JSDOM('<!doctype html><body><button id="anchor">Pilih</button></body>', { url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    window.matchMedia = query => ({ matches: query.includes('max-width') || query.includes('prefers-reduced-motion'), addEventListener() {} });
    const lenis = { isStopped: true, starts: 0, start() { this.starts++; this.isStopped = false; }, scrollTo() {} };
    window.BkMotion = { lenis };
    window.scrollTo = () => {};
    window.eval(controls);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    window.fcPick({ anchor: window.document.querySelector('#anchor'), options: [{ value: 'x', label: 'X' }] });
    assert.equal(window.document.body.classList.contains('fc-scroll-lock'), true);
    window.document.documentElement.classList.add('bk-scroll-frozen');
    window.document.querySelector('.fc-layer__close').click();
    assert.equal(window.document.body.classList.contains('fc-scroll-lock'), false);
    assert.equal(lenis.starts, 0);
    assert.equal(lenis.isStopped, true);
    dom.window.close();
});

test('frame pemulihan sheet lama tidak menimpa posisi sheet yang dibuka sesudahnya', () => {
    const dom = new JSDOM('<!doctype html><body><button id="anchor">Pilih</button></body>', { url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    window.matchMedia = query => ({ matches: query.includes('max-width') || query.includes('prefers-reduced-motion'), addEventListener() {} });
    let y = 100;
    Object.defineProperty(window, 'pageYOffset', { get: () => y });
    const calls = [], frames = [];
    window.requestAnimationFrame = fn => { frames.push(fn); return frames.length; };
    window.scrollTo = (x, value) => { calls.push(value); y = value; };
    window.eval(controls);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    const open = () => window.fcPick({ anchor: window.document.querySelector('#anchor'), options: [{ value: 'x', label: 'X' }] });
    const close = () => window.document.querySelector('.fc-layer__close').click();
    open(); close();
    y = 250;
    open(); close();
    y = 0; // paksa callback mencoba pemulihan jika tidak ada penjagaan
    frames.shift()(0);
    assert.deepEqual(calls, [100, 250]);
    frames.shift()(0);
    assert.deepEqual(calls, [100, 250, 250]);
    dom.window.close();
});
