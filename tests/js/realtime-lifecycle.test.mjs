import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const script = readFileSync('public/js/bk-realtime.js', 'utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));

function setup({ inbox = false, unit = false, form = '', list = true, rendered = '' } = {}) {
    const config = { notifUrl: '/notifs', units: unit ? [{ id: 7, url: '/unit/7' }] : [], variant: 'admin', inbox };
    const html = `<!doctype html><body><script id="bk-realtime-config" type="application/json">${JSON.stringify(config)}</script>
        <span data-live-notif-count hidden></span><div ${list ? 'data-live-notif-list' : ''}>${rendered}</div><div data-live-notif-empty>Belum ada</div>
        ${unit ? `<div data-live-progress-steps="7">Tahap lama</div><div data-live-progress-history="7">Riwayat lama</div><div data-live-progress-steps="8">Unit lain</div><div data-live-unit="7" data-live-key="old"><div data-live-journey>Perjalanan lama</div><div data-live-nextstep>${form}</div></div>` : ''}</body>`;
    const dom = new JSDOM(html, { url: 'https://example.test/', runScripts: 'outside-only', pretendToBeVisual: true });
    const { window } = dom;
    const requests = [], intervals = [], timers = new Map();
    let timerId = 0;
    window.matchMedia = () => ({ matches: true });
    window.setInterval = fn => { intervals.push(fn); return intervals.length; };
    window.clearInterval = () => {};
    window.setTimeout = (fn, delay) => { const id = ++timerId; timers.set(id, { fn, delay }); return id; };
    window.clearTimeout = id => timers.delete(id);
    window.fetch = url => new Promise((resolve, reject) => requests.push({ url, resolve, reject }));
    window.eval(script);
    function reply(url, payload) {
        const i = requests.findIndex(request => request.url === url);
        assert.notEqual(i, -1, `permintaan ${url} tidak ada`);
        requests.splice(i, 1)[0].resolve({ ok: true, json: () => Promise.resolve(payload) });
    }
    async function poll(url, payload) {
        window.dispatchEvent(new window.Event('focus'));
        reply(url, payload);
        await flush();
    }
    function runTimer(delay) {
        const entry = [...timers.entries()].find(([, timer]) => timer.delay === delay);
        assert.ok(entry, `timer ${delay}`);
        timers.delete(entry[0]); entry[1].fn();
    }
    return { dom, window, document: window.document, requests, reply, poll, runTimer };
}
const item = (id, iso = '2026-12-07T12:00:00+07:00') => ({ id, iso, title: `Judul ${id}`, message: '', url: '/open', html: `<a href="/open">Isi ${id}</a>` });
const version = (value, extra = {}) => ({ version: value, journey: `<div>Perjalanan ${value}</div>`, journey_key: 'old', ...extra });

test('UUID acak terdeteksi, daftar tetap terbaru di atas dan tidak menggandakan entri lama', async () => {
    const old = item('f0000000-aaaa-4aaa-8aaa-000000000001');
    const t = setup({ inbox: true, rendered: `<a data-notif-id="${old.id}">Lama</a>` });
    t.reply('/notifs', { unread: 1, items: [old] }); await flush();
    const a = item('00000000-bbbb-4bbb-8bbb-000000000002');
    const b = item('00000000-cccc-4ccc-8ccc-000000000003');
    await t.poll('/notifs', { unread: 3, items: [a, b, old] });
    assert.deepEqual([...t.document.querySelectorAll('[data-notif-id]')].map(n => n.getAttribute('data-notif-id')), [a.id, b.id, old.id]);
    assert.equal(t.document.querySelector('[data-live-notif-empty]'), null);
    assert.equal(t.document.querySelector('[data-live-notif-count]').textContent, '3');
    assert.equal(t.document.querySelector('.bk-live-toast'), null);
    await t.poll('/notifs', { unread: 3, items: [a, b, old] });
    assert.equal(t.document.querySelectorAll('[data-notif-id]').length, 3);
    t.dom.window.close();
});

test('notifikasi hanya satu permintaan aktif meski focus dan online beruntun', async () => {
    const t = setup();
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.window.dispatchEvent(new t.window.Event('online'));
    assert.equal(t.requests.filter(r => r.url === '/notifs').length, 1);
    t.reply('/notifs', { unread: 0, items: [] }); await flush();
    await t.poll('/notifs', { unread: 1, items: [item('a0000000-0000-4000-8000-000000000001')] });
    assert.match(t.document.querySelector('.bk-live-toast').textContent, /Judul a000/);
    t.dom.window.close();
});

test('notifikasi lama yang muncul lagi setelah penghapusan tidak dianggap baru', async () => {
    const t = setup();
    t.reply('/notifs', { unread: 1, items: [item('new', '2026-12-07T12:00:02+07:00')] }); await flush();
    await t.poll('/notifs', { unread: 1, items: [item('older', '2026-12-07T11:59:00+07:00')] });
    assert.equal(t.document.querySelector('.bk-live-toast'), null);
    t.dom.window.close();
});

test('panel kosong yang tertunda mempertahankan isian, menandai pembaruan, lalu diterapkan setelah isian dikembalikan', async () => {
    const t = setup({ unit: true, form: '<form><input id="reason" value=""><button>OK</button></form>' });
    t.reply('/notifs', { unread: 0, items: [] });
    t.reply('/unit/7', version('a', { next_step: '<button>Awal</button>' })); await flush();
    const input = t.document.querySelector('#reason');
    input.value = 'Alasan yang sedang ditulis'; input.focus();
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.reply('/unit/7', version('b', { next_step: '' }));
    t.reply('/notifs', { unread: 0, items: [] }); await flush();
    const box = t.document.querySelector('[data-live-nextstep]');
    assert.equal(input.value, 'Alasan yang sedang ditulis');
    assert.equal(box.hasAttribute('data-live-pending'), true);
    assert.ok(t.document.querySelector('.bk-live-strip'));
    input.blur(); t.runTimer(400);
    assert.equal(box.hasAttribute('data-live-pending'), true);
    assert.equal(input.isConnected, true);
    input.value = ''; input.focus(); input.blur(); t.runTimer(400);
    assert.equal(box.textContent, '');
    assert.equal(box.hasAttribute('data-live-pending'), false);
    t.dom.window.close();
});

test('select yang belum diubah tidak menghalangi panel baru', async () => {
    const t = setup({ unit: true, form: '<select><option value="a">A</option><option value="b">B</option></select>' });
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('a')); await flush();
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('b', { next_step: '<strong>Baru</strong>' })); await flush();
    assert.equal(t.document.querySelector('[data-live-nextstep]').textContent, 'Baru');
    t.dom.window.close();
});

test('perubahan select tertunda hingga pengguna mengembalikan nilai awal', async () => {
    const t = setup({ unit: true, form: '<select id="pick"><option value="a">A</option><option value="b">B</option></select>' });
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('a')); await flush();
    const select = t.document.querySelector('#pick'); select.value = 'b';
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('b', { next_step: '<strong>Baru</strong>' })); await flush();
    assert.equal(select.value, 'b');
    assert.equal(select.closest('[data-live-pending]') !== null, true);
    select.value = 'a'; select.focus(); select.blur(); t.runTimer(400);
    assert.equal(t.document.querySelector('[data-live-nextstep]').textContent, 'Baru');
    t.dom.window.close();
});

test('permintaan menggantung melepas kunci setelah batas waktu dan respons lama diabaikan', async () => {
    const t = setup();
    assert.equal(t.requests.length, 1);
    t.runTimer(12000); await flush();
    t.window.dispatchEvent(new t.window.Event('focus'));
    assert.equal(t.requests.length, 2);
    t.reply('/notifs', { unread: 88, items: [] }); await flush();
    assert.equal(t.document.querySelector('[data-live-notif-count]').hidden, true);
    t.reply('/notifs', { unread: 2, items: [] }); await flush();
    assert.equal(t.document.querySelector('[data-live-notif-count]').textContent, '2');
    t.dom.window.close();
});

test('bila panel berubah lebih dari sekali selama isian aktif, hanya pembaruan terakhir diterapkan', async () => {
    const t = setup({ unit: true, form: '<input id="reason">' });
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('a')); await flush();
    const input = t.document.querySelector('#reason'); input.focus();
    for (const v of ['b', 'c']) {
        t.window.dispatchEvent(new t.window.Event('focus'));
        t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version(v, { next_step: `<strong>${v}</strong>` })); await flush();
    }
    input.blur(); t.runTimer(400);
    assert.equal(t.document.querySelector('[data-live-nextstep]').textContent, 'c');
    t.dom.window.close();
});

test('kotak masuk kosong menangkap kabar yang datang sebelum polling pertama', async () => {
    const t = setup({ inbox: true });
    t.reply('/notifs', { unread: 1, items: [item('fresh')] }); await flush();
    assert.equal(t.document.querySelector('[data-notif-id]').getAttribute('data-notif-id'), 'fresh');
    assert.equal(t.document.querySelector('[data-live-notif-empty]'), null);
    t.dom.window.close();
});

test('daftar tanpa penanda realtime tidak dicampuri kabar baru', async () => {
    const t = setup({ inbox: true, list: false });
    t.reply('/notifs', { unread: 0, items: [] }); await flush();
    await t.poll('/notifs', { unread: 1, items: [item('fresh')] });
    assert.equal(t.document.querySelector('[data-notif-id]'), null);
    assert.ok(t.document.querySelector('.bk-live-toast'));
    assert.ok(t.document.querySelector('[data-live-notif-empty]'));
    t.dom.window.close();
});

test('perubahan tahap sebelum respons pertama tetap tampil bila kunci awal tersedia', async () => {
    const t = setup({ unit: true });
    t.reply('/notifs', { unread: 0, items: [] });
    t.reply('/unit/7', version('a', { journey_key: 'new', journey_label: 'Tahap baru' }));
    await flush();
    assert.equal(t.document.querySelector('[data-live-journey]').textContent, 'Perjalanan a');
    assert.ok(t.document.querySelector('.bk-live-strip'));
    t.dom.window.close();
});

test('toast tidak hilang ketika tombol difokuskan atau pointer masih di atasnya', async () => {
    const t = setup();
    t.reply('/notifs', { unread: 0, items: [] }); await flush();
    await t.poll('/notifs', { unread: 1, items: [item('fresh')] });
    const node = t.document.querySelector('.bk-live-toast');
    const button = node.querySelector('button');
    button.focus();
    node.dispatchEvent(new t.window.Event('mouseenter'));
    button.blur();
    assert.ok(node.isConnected);
    assert.throws(() => t.runTimer(3000), /timer 3000/);
    node.dispatchEvent(new t.window.Event('mouseleave'));
    t.runTimer(3000); t.runTimer(0);
    assert.equal(node.isConnected, false);
    t.dom.window.close();
});

test('submit menghentikan polling juga ketika focus/online datang selama jeda', async () => {
    const t = setup({ unit: true, form: '<form id="send"><input></form>' });
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('a')); await flush();
    t.document.querySelector('#send').dispatchEvent(new t.window.Event('submit', { bubbles: true, cancelable: true }));
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.window.dispatchEvent(new t.window.Event('online'));
    assert.equal(t.requests.length, 0);
    t.runTimer(8000);
    t.window.dispatchEvent(new t.window.Event('focus'));
    assert.equal(t.requests.length, 2);
    t.dom.window.close();
});

test('perjalanan yang sedang difokuskan tidak diganti sampai fokus keluar', async () => {
    const t = setup({ unit: true });
    const box = t.document.querySelector('[data-live-journey]');
    box.innerHTML = '<a href="#detail">Periksa</a>';
    const link = box.querySelector('a');
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('a')); await flush();
    link.focus();
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.reply('/notifs', { unread: 0, items: [] });
    t.reply('/unit/7', version('b', { journey: '<div>Terbaru</div>' })); await flush();
    assert.equal(t.document.activeElement, link);
    assert.equal(link.isConnected, true);
    assert.equal(box.getAttribute('data-live-pending'), '1');
    assert.ok(t.document.querySelector('.bk-live-strip'));
    link.blur(); t.runTimer(400);
    assert.equal(box.textContent, 'Terbaru');
    assert.equal(box.hasAttribute('data-live-pending'), false);
    t.dom.window.close();
});

test('perjalanan yang tertunda menggunakan respons terakhir ketika beberapa perubahan tiba', async () => {
    const t = setup({ unit: true });
    const box = t.document.querySelector('[data-live-journey]');
    box.innerHTML = '<a href="#detail">Periksa</a>';
    const link = box.querySelector('a');
    t.reply('/notifs', { unread: 0, items: [] }); t.reply('/unit/7', version('a')); await flush();
    link.focus();
    for (const v of ['b', 'c']) {
        t.window.dispatchEvent(new t.window.Event('focus'));
        t.reply('/notifs', { unread: 0, items: [] });
        t.reply('/unit/7', version(v)); await flush();
    }
    link.blur(); t.runTimer(400);
    assert.equal(box.textContent, 'Perjalanan c');
    t.dom.window.close();
});

test('stepper dan riwayat pelanggan disinkronkan sejak respons pertama meski kunci tahap tetap', async () => {
    const t = setup({ unit: true, form: '<input id="draft">' });
    const draft = t.document.querySelector('#draft');
    draft.value = 'isian belum selesai';
    draft.focus();
    t.reply('/notifs', { unread: 0, items: [] });
    t.reply('/unit/7', version('a', { progress_steps: '<p>Dalam pengerjaan</p>', progress_history: '<p>Mulai dirakit</p>' }));
    await flush();
    assert.equal(t.document.querySelector('[data-live-progress-steps="7"]').textContent, 'Dalam pengerjaan');
    assert.equal(t.document.querySelector('[data-live-progress-history="7"]').textContent, 'Mulai dirakit');
    assert.equal(t.document.querySelector('[data-live-progress-steps="8"]').textContent, 'Unit lain');
    t.window.dispatchEvent(new t.window.Event('focus'));
    t.reply('/notifs', { unread: 0, items: [] });
    t.reply('/unit/7', version('b', { progress_steps: '<p>Siap diserahkan</p>', progress_history: '<p>Siap</p>' }));
    await flush();
    assert.equal(t.document.querySelector('[data-live-progress-steps="7"]').textContent, 'Siap diserahkan');
    assert.equal(t.document.querySelector('[data-live-progress-history="7"]').textContent, 'Siap');
    assert.equal(draft.value, 'isian belum selesai');
    assert.ok(draft.isConnected);
    assert.ok(t.document.querySelector('.bk-live-strip'), 'bagian lain yang tidak otomatis diperbarui diberi petunjuk');
    t.dom.window.close();
});
