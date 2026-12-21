import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// Pemeriksaan konfigurasi statis; ini bukan pengganti tes middleware Laravel.
const routes = readFileSync('routes/web.php', 'utf8');
function throttle(method, path) {
    const start = routes.indexOf(`Route::${method}('${path}'`);
    assert.notEqual(start, -1, `${method} ${path} tidak ditemukan`);
    const end = routes.indexOf(';', start);
    assert.notEqual(end, -1);
    const statement = routes.slice(start, end);
    const match = statement.match(/throttle:(\d+),(\d+),([^'"\]]+)/);
    assert.ok(match, `Throttle dengan prefix tidak ditemukan untuk ${method} ${path}`);
    return { max: Number(match[1]), minutes: Number(match[2]), prefix: match[3] };
}

test('setiap throttle numerik pada rute menggunakan prefix yang eksplisit', () => {
    const matches = [...routes.matchAll(/throttle:(\d+),(\d+)([^'"\]]*)/g)];
    assert.ok(matches.length >= 30);
    for (const match of matches) assert.match(match[3], /^,bk-[a-z-]+:$/, match[0]);
});

test('fitur independen tidak berbagi kuota tetapi setiap fitur tetap dibatasi', () => {
    const cases = [
        ['get', '/cari/saran', 60], ['get', '/katalog/{product}/ketersediaan', 60],
        ['get', '/apresiasi/{token}', 60], ['post', '/apresiasi/{token}/suka', 20],
        ['post', '/login', 5], ['post', '/auth/google/konfirmasi', 5],
        ['post', '/register', 3], ['post', '/forgot-password', 3],
        ['post', '/reset-password', 5], ['get', '/verify-email/{id}/{hash}', 6],
        ['post', '/email/verification-notification', 6], ['get', '/notifikasi/terkini', 120],
        ['post', '/katalog/{product}/suka', 30], ['post', '/sewa/{order}/unit/{unit}/rating', 10],
        ['post', '/sewa/{order}/rating', 10], ['post', '/sewa/{order}/bagikan-suka', 10],
        ['post', '/sewa/unit/{unit}/jadwal', 10], ['post', '/sewa/unit/{unit}/pembayaran', 10],
        ['post', '/checkout', 6], ['post', '/voucher-sewa/cek', 20],
        ['get', '/pembayaran-demo/{reference}', 60],
        ['post', '/pembayaran-demo/{reference}/konfirmasi', 10],
    ];
    const prefixes = new Set();
    for (const [method, path, max] of cases) {
        const config = throttle(method, path);
        assert.equal(config.max, max, path);
        assert.equal(config.minutes, 1, path);
        assert.ok(!prefixes.has(config.prefix), `prefix dipakai fitur lain: ${path}`);
        prefixes.add(config.prefix);
    }
});

test('semua rute keranjang berbagi batas; tiga pemeriksaan kata sandi berbagi batas tersendiri', () => {
    const cart = [
        ['post', '/keranjang/{product}'], ['post', '/keranjang/unit/{item}/tambah'],
        ['post', '/keranjang/unit/{item}/kurangi'], ['post', '/keranjang/unit/{item}/hapus-semua'],
        ['delete', '/keranjang/{item}'],
    ].map(([method, path]) => throttle(method, path));
    for (const config of cart) assert.deepEqual(config, { max: 30, minutes: 1, prefix: 'bk-cart:' });
    const password = [
        ['post', '/confirm-password'], ['put', '/password'], ['delete', '/profile'],
    ].map(([method, path]) => throttle(method, path));
    for (const config of password) assert.deepEqual(config, { max: 5, minutes: 1, prefix: 'bk-password-check:' });
});

test('polling unit admin dan pelanggan mempunyai prefix yang berbeda dari notifikasi dan checkout', () => {
    const matches = [...routes.matchAll(/throttle:120,1,(bk-realtime-[a-z-]+:)/g)].map(match => match[1]);
    assert.deepEqual(new Set(matches), new Set(['bk-realtime-notification:', 'bk-realtime-unit:', 'bk-realtime-admin-unit:']));
    assert.notEqual(throttle('post', '/checkout').prefix, matches[0]);
});
