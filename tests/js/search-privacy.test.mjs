import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const sources = {
    admin: readFileSync('public/js/berkah-admin.js', 'utf8'),
    customer: readFileSync('public/js/berkah-search.js', 'utf8'),
};

function setup(kind, scope = 'pesanan') {
    const admin = kind === 'admin';
    const rootAttrs = admin
        ? 'data-adm-suggest data-adm-suggest-key="admin" data-adm-suggest-url="/cari/saran?scope=admin"'
        : `data-bk-search data-bk-search-scope="${scope}" data-bk-search-key="${scope}" data-bk-search-url="/cari/saran"`;
    const prefix = admin ? 'adm-suggest' : 'bk-search';
    const dom = new JSDOM(`<form><div ${rootAttrs}><input type="search" data-${prefix}-input><div id="hasil" data-${prefix}-panel hidden></div></div></form>`, {
        url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true,
    });
    const { window } = dom;
    const tasks = new Map();
    let nextTimer = 1;
    window.setTimeout = (fn, ms) => { const id = nextTimer++; tasks.set(id, { fn, ms }); return id; };
    window.clearTimeout = id => tasks.delete(id);
    const requests = [];
    window.fetch = url => new Promise(resolve => requests.push({ url, resolve }));
    window.localStorage.setItem('bk-search-recent:admin', JSON.stringify(['nomor admin lama']));
    window.localStorage.setItem('bk-search-recent:pesanan', JSON.stringify(['pesanan pelanggan lama']));
    window.localStorage.setItem('bk-search-recent:katalog', JSON.stringify(['bunga']));
    window.eval(sources[kind]);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    const input = window.document.querySelector('input');
    const panel = window.document.getElementById('hasil');
    const form = window.document.querySelector('form');
    function runTimers(ms) {
        for (const [id, task] of [...tasks]) {
            if (task.ms === ms) { tasks.delete(id); task.fn(); }
        }
    }
    function type(value) {
        input.value = value;
        input.dispatchEvent(new window.Event('input', { bubbles: true }));
    }
    return { dom, window, input, panel, form, requests, runTimers, type };
}

async function respond(request, label) {
    request.resolve({ ok: true, json: () => Promise.resolve({ saran: [{ label, keterangan: '<img src=x>', url: '/pesanan/1' }] }) });
    await new Promise(resolve => setImmediate(resolve));
}

for (const kind of ['customer', 'admin']) {
    test(`${kind}: riwayat privat lama dibersihkan dan pencarian baru tidak disimpan`, () => {
        const t = setup(kind);
        assert.equal(t.window.localStorage.getItem('bk-search-recent:admin'), null);
        assert.equal(t.window.localStorage.getItem('bk-search-recent:pesanan'), null);
        t.input.focus();
        assert.equal(t.panel.hidden, true);
        t.type('08123456');
        t.form.dispatchEvent(new t.window.Event('submit', { bubbles: true, cancelable: true }));
        assert.equal(t.window.localStorage.getItem(`bk-search-recent:${kind === 'admin' ? 'admin' : 'pesanan'}`), null);
        assert.equal(t.window.localStorage.getItem('bk-search-recent:katalog'), '["bunga"]');
        t.dom.window.close();
    });

    test(`${kind}: respons lama tidak muncul setelah isian diubah atau dihapus`, async () => {
        const t = setup(kind);
        t.input.focus(); t.type('bunga'); t.runTimers(220);
        assert.equal(t.requests.length, 1);
        t.type('papan');
        await respond(t.requests[0], 'bunga lama');
        assert.equal(t.panel.hidden, true);
        t.runTimers(220);
        assert.equal(t.requests.length, 2);
        await respond(t.requests[1], 'papan baru');
        assert.equal(t.panel.hidden, false);
        assert.match(t.panel.textContent, /papan baru/);
        assert.equal(t.panel.querySelector('img'), null);
        t.type('');
        assert.equal(t.panel.hidden, true);
        t.type('lain'); t.runTimers(220);
        t.type('');
        await respond(t.requests[2], 'hasil terhapus');
        assert.equal(t.panel.hidden, true);
        t.dom.window.close();
    });

    test(`${kind}: Escape dan blur membatalkan respons serta timer yang tertunda`, async () => {
        const t = setup(kind);
        t.input.focus(); t.type('bunga'); t.runTimers(220);
        t.input.dispatchEvent(new t.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await respond(t.requests[0], 'hasil lama');
        assert.equal(t.panel.hidden, true);
        t.type('kirim');
        t.input.blur(); t.runTimers(220);
        assert.equal(t.requests.length, 1);
        t.input.focus(); t.type('baru'); t.runTimers(220);
        await respond(t.requests[1], 'hasil baru');
        t.runTimers(150);
        assert.equal(t.panel.hidden, false, 'blur lama tidak menutup panel setelah fokus kembali');
        assert.match(t.panel.textContent, /hasil baru/);
        t.dom.window.close();
    });
}

test('riwayat katalog tetap tersedia hingga tiga pencarian dan tidak bercampur dengan pesanan', () => {
    const t = setup('customer', 'katalog');
    t.input.focus();
    assert.match(t.panel.textContent, /bunga/);
    for (const value of ['ucapan', 'duka', 'wisuda', 'selamat']) {
        t.type(value);
        t.form.dispatchEvent(new t.window.Event('submit', { bubbles: true, cancelable: true }));
    }
    assert.deepEqual(JSON.parse(t.window.localStorage.getItem('bk-search-recent:katalog')), ['selamat', 'wisuda', 'duka']);
    t.dom.window.close();
});
