import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const login = readFileSync('resources/views/auth/login.blade.php', 'utf8');
const guard = login.match(/<script>\s*(\/\* Tampilkan splash[\s\S]*?)<\/script>/)?.[1];
const splashJs = readFileSync('public/js/berkah-login-splash.js', 'utf8');
const motionJs = readFileSync('public/js/berkah-motion.js', 'utf8');

function splashSetup({ gsap = false } = {}) {
    const dom = new JSDOM(`<!doctype html><body><div id="bk-splash" hidden><div class="bk-splash__logo"></div><button class="bk-splash__skip">Lewati</button></div><a id="btn-back" href="/">Kembali</a><div id="page"><input id="login" tabindex="2"></div></body>`, { url: 'https://example.test/login', runScripts: 'outside-only' });
    const { window } = dom;
    let timers = [];
    window.setTimeout = (fn, delay) => { timers.push({ fn, delay }); return timers.length; };
    window.matchMedia = () => ({ matches: false });
    if (gsap) {
        const timeline = { from() { return this; }, to() { return this; }, kill() {} };
        window.gsap = { timeline: () => timeline, killTweensOf() {} };
    }
    assert.ok(guard);
    window.eval(guard);
    return { dom, window, run: delay => { const t = timers.find(t => t.delay === delay); assert.ok(t, `timer ${delay}`); t.fn(); } };
}

test('splash gagal dimuat tidak menutupi formulir selamanya', () => {
    const { dom, window, run } = splashSetup();
    const splash = window.document.querySelector('#bk-splash');
    assert.equal(splash.hidden, false);
    run(5000);
    assert.equal(splash.hidden, true);
    window.eval(splashJs); // skrip yang datang terlambat tidak membuka ulang
    assert.equal(splash.hidden, true);
    dom.window.close();
});

test('splash tetap tersembunyi untuk pilihan reduced motion atau splash=0', () => {
    for (const mode of ['reduced', 'query', 'error']) {
        const dom = new JSDOM('<!doctype html><body><div id="bk-splash" hidden></div></body>', {
            url: `https://example.test/login${mode === 'query' ? '?splash=0' : ''}`, runScripts: 'outside-only',
        });
        const { window } = dom;
        window.matchMedia = () => ({ matches: mode === 'reduced' });
        if (mode === 'error') window.document.body.setAttribute('data-no-splash', '1');
        window.eval(guard);
        assert.equal(window.document.querySelector('#bk-splash').hidden, true);
        dom.window.close();
    }
});

test('splash yang animasinya macet dilepas watchdog beserta inert dan tabindex', () => {
    const { dom, window, run } = splashSetup({ gsap: true });
    window.eval(splashJs);
    const splash = window.document.querySelector('#bk-splash');
    const input = window.document.querySelector('#login');
    assert.equal(input.getAttribute('tabindex'), '-1');
    run(5000);
    assert.ok(splash.classList.contains('is-leaving'));
    assert.equal(input.getAttribute('tabindex'), '2');
    assert.equal(window.document.querySelector('#page').hasAttribute('aria-hidden'), false);
    run(480);
    assert.equal(window.document.querySelector('#bk-splash'), null);
    dom.window.close();
});

test('splash pulih bila inisialisasi GSAP melempar kesalahan setelah inert', () => {
    const { dom, window, run } = splashSetup({ gsap: true });
    window.gsap.timeline = () => { throw new Error('GSAP gagal'); };
    assert.throws(() => window.eval(splashJs), /GSAP gagal/);
    assert.equal(window.document.querySelector('#login').getAttribute('tabindex'), '-1');
    run(5000);
    assert.equal(window.document.querySelector('#login').getAttribute('tabindex'), '2');
    assert.equal(window.document.querySelector('#bk-splash').classList.contains('is-leaving'), true);
    dom.window.close();
});

test('lewati tidak menunggu callback animasi dan Escape saat IME tidak menutup splash', () => {
    const { dom, window } = splashSetup({ gsap: true });
    window.eval(splashJs);
    const splash = window.document.querySelector('#bk-splash');
    window.document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', isComposing: true, bubbles: true }));
    assert.equal(splash.classList.contains('is-leaving'), false);
    splash.querySelector('button').click();
    assert.equal(splash.classList.contains('is-leaving'), true);
    assert.equal(window.document.querySelector('#login').getAttribute('tabindex'), '2');
    dom.window.close();
});

function motionSetup({ failObserver = false } = {}) {
    const dom = new JSDOM(`<!doctype html><a class="bk-skip-link" href="#main-content">Lewati</a><a id="anchor" href="#target">Ke bagian</a><main id="main-content"><div id="target"></div><button data-bk-press id="press">Tekan</button></main>`, { url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    const instances = [], tweens = [], listeners = [];
    const reduced = { matches: false, addEventListener(type, fn) { if (type === 'change') listeners.push(fn); } };
    window.matchMedia = query => query.includes('prefers-reduced-motion') ? reduced : { matches: false, addEventListener() {} };
    window.ScrollTrigger = { update() {}, refresh() {} };
    window.gsap = { registerPlugin() {}, defaults() {}, from() {}, to(el, opts) { tweens.push({ el, opts }); }, set(el, opts) { tweens.push({ el, opts }); }, ticker: { add() {}, remove() {}, lagSmoothing() {} } };
    window.Lenis = class {
        constructor(options) { this.options = options; this.calls = []; this.destroyed = false; instances.push(this); }
        on() {} raf() {} start() {} stop() {} destroy() { this.destroyed = true; }
        scrollTo(el) { this.calls.push(el.id); }
    };
    if (failObserver) window.MutationObserver = class { constructor() { throw new Error('observer gagal'); } };
    window.eval(motionJs);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    return { dom, window, instances, tweens, reduced, listeners };
}

function click(window, target) {
    const event = new window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    target.dispatchEvent(event);
    return event.defaultPrevented;
}

test('restorasi bfcache melepas listener Lenis lama dan mempertahankan skip link native', () => {
    const { dom, window, instances } = motionSetup();
    assert.equal(instances.length, 1);
    for (let i = 0; i < 2; i++) {
        window.dispatchEvent(new window.PageTransitionEvent('pagehide', { persisted: true }));
        window.dispatchEvent(new window.PageTransitionEvent('pageshow', { persisted: true }));
    }
    assert.equal(instances.length, 3);
    assert.equal(instances[0].destroyed, true);
    assert.equal(instances[1].destroyed, true);
    assert.equal(click(window, window.document.querySelector('#anchor')), true);
    assert.deepEqual(instances.map(i => i.calls.length), [0, 0, 1]);
    // Hentikan navigasi default di jsdom setelah mengamati status listener mesin.
    let prevented;
    window.document.addEventListener('click', e => { prevented = e.defaultPrevented; e.preventDefault(); });
    click(window, window.document.querySelector('.bk-skip-link'));
    assert.equal(prevented, false);
    dom.window.close();
});

test('inisialisasi Lenis yang gagal menghancurkan instance parsial', () => {
    const { dom, window, instances } = motionSetup({ failObserver: true });
    assert.equal(instances[0].destroyed, true);
    assert.equal(window.document.documentElement.classList.contains('bk-lenis'), false);
    assert.equal(window.BkMotion.lenis, null);
    dom.window.close();
});

test('reduced motion yang diaktifkan melepas Lenis dan handler jangkarnya', () => {
    const { dom, window, instances, reduced, listeners } = motionSetup();
    reduced.matches = true;
    listeners.forEach(fn => fn({ matches: true }));
    assert.equal(instances[0].destroyed, true);
    assert.equal(window.BkMotion.lenis, null);
    let prevented;
    window.document.addEventListener('click', e => { prevented = e.defaultPrevented; e.preventDefault(); });
    click(window, window.document.querySelector('#anchor'));
    assert.equal(prevented, false);
    dom.window.close();
});

test('tombol kembali normal jika pointer dilepas di luar, tanpa listener ganda setelah bfcache', () => {
    const { dom, window, tweens } = motionSetup();
    window.dispatchEvent(new window.PageTransitionEvent('pagehide', { persisted: true }));
    window.dispatchEvent(new window.PageTransitionEvent('pageshow', { persisted: true }));
    const button = window.document.querySelector('#press');
    function pointer(type, target, id) {
        const event = new window.Event(type, { bubbles: true });
        Object.defineProperty(event, 'pointerId', { value: id });
        target.dispatchEvent(event);
    }
    pointer('pointerdown', button, 1);
    pointer('pointerup', window.document.body, 1);
    assert.deepEqual(tweens.filter(t => t.el === button).map(t => t.opts.scale), [0.965, 1]);
    dom.window.close();
});

test('fallback splash memulihkan aria dan tabindex awal termasuk tombol kembali', () => {
    const { dom, window } = splashSetup();
    const doc = window.document;
    const page = doc.querySelector('#page');
    const back = doc.querySelector('#btn-back');
    page.setAttribute('aria-hidden', 'false');
    back.setAttribute('aria-hidden', 'true');
    back.setAttribute('tabindex', '');
    window.eval(splashJs);
    assert.equal(back.getAttribute('tabindex'), '-1');
    doc.querySelector('.bk-splash__skip').click();
    assert.equal(page.getAttribute('aria-hidden'), 'false');
    assert.equal(back.getAttribute('aria-hidden'), 'true');
    assert.equal(back.getAttribute('tabindex'), '');
    assert.equal(doc.activeElement, page);
    assert.equal(page.hasAttribute('tabindex'), false);
    dom.window.close();
});

test('splash mempertahankan inert asli dan tidak mencuri fokus yang sudah berpindah', () => {
    const { dom, window } = splashSetup();
    Object.defineProperty(window.HTMLElement.prototype, 'inert', {
        configurable: true,
        get() { return this.hasAttribute('inert'); },
        set(value) { this.toggleAttribute('inert', value); },
    });
    const doc = window.document;
    const back = doc.querySelector('#btn-back');
    const page = doc.querySelector('#page');
    back.inert = true;
    const other = doc.createElement('button');
    doc.body.appendChild(other);
    window.eval(splashJs);
    other.focus();
    window.__bkCloseLoginSplash();
    assert.equal(back.inert, true);
    assert.equal(page.inert, false);
    assert.equal(doc.activeElement, other);
    dom.window.close();
});

test('sentuhan tetap native, panel bersarang diizinkan, dan listener pemulih pasif tidak membatalkan gestur', () => {
    const { dom, window, instances } = motionSetup();
    const options = instances[0].options;
    assert.equal(options.syncTouch, false);
    assert.equal(options.smoothWheel, true);
    const panel = window.document.createElement('div');
    panel.className = 'adm-drawer__body';
    panel.innerHTML = '<span>Isi</span>';
    window.document.body.append(panel);
    assert.equal(options.prevent(panel.querySelector('span')), true);
    assert.equal(options.prevent(window.document.querySelector('#target')), false);
    const event = new window.Event('touchstart', { bubbles: true, cancelable: true });
    panel.dispatchEvent(event);
    assert.equal(event.defaultPrevented, false);
    dom.window.close();
});
