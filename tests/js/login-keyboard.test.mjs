import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-login-keyboard.js', 'utf8');
const markup = `<form><div data-identifier-modes role="group" aria-label="Pilih papan ketik untuk masuk" hidden>
    <button type="button" data-identifier-mode="email" aria-pressed="false" aria-controls="identifier">Email</button>
    <button type="button" data-identifier-mode="tel" aria-pressed="false" aria-controls="identifier">Nomor HP</button>
</div><input type="text" id="identifier" name="identifier" inputmode="text" autocomplete="username"></form>`;

function setup(value = '') {
    const dom = new JSDOM(markup, { url: 'https://example.test/login', runScripts: 'outside-only' });
    const { window } = dom;
    const input = window.document.getElementById('identifier');
    input.value = value;
    window.eval(source);
    window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
    return { dom, window, input, group: window.document.querySelector('[data-identifier-modes]') };
}

function press(window, button, detail = 0) {
    button.dispatchEvent(new window.MouseEvent('click', { bubbles: true, detail }));
}

test('tanpa JavaScript, isian campuran tetap dapat menerima email dan nomor HP', () => {
    const dom = new JSDOM(markup);
    const input = dom.window.document.getElementById('identifier');
    assert.equal(dom.window.document.querySelector('[data-identifier-modes]').hidden, true);
    assert.equal(input.type, 'text');
    assert.equal(input.inputMode, 'text');
    input.value = '123nama@example.com';
    assert.equal(input.value, '123nama@example.com');
    input.value = '+6281234567890';
    assert.equal(input.value, '+6281234567890');
    dom.window.close();
});

test('pilihan keyboard tidak mengubah isian, tipe, nama, atau perilaku autocomplete', () => {
    const { dom, window, input, group } = setup('nama@example.com');
    const email = group.querySelector('[data-identifier-mode="email"]');
    const phone = group.querySelector('[data-identifier-mode="tel"]');
    assert.equal(group.hidden, false);
    assert.equal(input.inputMode, 'email');
    assert.equal(email.getAttribute('aria-pressed'), 'true');
    press(window, phone);
    assert.equal(input.inputMode, 'tel');
    assert.equal(phone.getAttribute('aria-pressed'), 'true');
    assert.equal(email.getAttribute('aria-pressed'), 'false');
    assert.equal(input.value, 'nama@example.com');
    assert.equal(input.name, 'identifier');
    assert.equal(input.type, 'text');
    assert.equal(input.autocomplete, 'username');
    press(window, email);
    assert.equal(input.inputMode, 'email');
    dom.window.close();
});

test('nilai lama dan email yang diawali angka tidak ditebak sebagai nomor HP', () => {
    for (const value of ['0812 3456 7890', '+6281234567890', '123', '123nama@example.com', '123@example.com']) {
        const { dom, input } = setup(value);
        assert.equal(input.inputMode, 'email', value);
        assert.equal(input.value, value);
        dom.window.close();
    }
});

test('tidak mengganti keyboard saat mengetik atau menimpa pilihan pengguna ketika halaman dipulihkan', () => {
    const { dom, window, input, group } = setup();
    input.value = '123';
    input.dispatchEvent(new window.Event('input', { bubbles: true }));
    assert.equal(input.inputMode, 'email');
    press(window, group.querySelector('[data-identifier-mode="tel"]'));
    input.value = '123nama@example.com';
    window.dispatchEvent(new window.PageTransitionEvent('pageshow', { persisted: true }));
    assert.equal(input.inputMode, 'tel');
    dom.window.close();
});

test('klik sentuh/mouse berfokus ke isian; aktivasi keyboard tidak memindahkan fokus', () => {
    const { dom, window, input, group } = setup();
    const phone = group.querySelector('[data-identifier-mode="tel"]');
    phone.focus(); press(window, phone, 0);
    assert.equal(window.document.activeElement, phone);
    press(window, phone, 1);
    assert.equal(window.document.activeElement, input);
    dom.window.close();
});

test('form login dan daftar menyisakan ruang kontrol pada layar sempit', () => {
    // Kontrak CSS statis, bukan pengukuran layout browser/perangkat.
    const login = readFileSync('resources/views/auth/login.blade.php', 'utf8');
    const register = readFileSync('resources/views/auth/register.blade.php', 'utf8');
    assert.match(login, /\.form-row\s*\{[^}]*flex-wrap\s*:\s*wrap/s);
    assert.match(login, /#password\s*\{\s*padding-right\s*:\s*4rem/s);
    assert.match(register, /\.phone-input-wrap\s*\{[^}]*min-width\s*:\s*0/s);
    assert.match(register, /#password\s*,\s*#password_confirmation\s*\{\s*padding-right\s*:\s*4rem/s);
});
