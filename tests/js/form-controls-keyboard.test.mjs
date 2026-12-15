import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-controls.js', 'utf8');
const markup = `<!doctype html><form>
    <label for="telepon">Telepon</label><input id="telepon" name="phone" type="tel" inputmode="tel" value="08123456789">
    <label for="email">Email</label><input id="email" name="email" type="email" inputmode="email" value="123nama@example.com">
    <label for="qty">Jumlah</label><input id="qty" name="qty" type="number" inputmode="numeric" data-fc-stepper min="0" max="5" step="1" value="2">
    <label for="tanggal">Tanggal</label><input id="tanggal" name="date" type="date" value="2026-12-07">
    <label for="bulan">Bulan</label><input id="bulan" name="month" type="month" value="2026-12">
</form>`;
function setup() {
    const dom = new JSDOM(markup, { runScripts: 'outside-only', url: 'https://example.test/', pretendToBeVisual: true });
    dom.window.eval(source);
    dom.window.document.dispatchEvent(new dom.window.Event('DOMContentLoaded'));
    return dom;
}

test('kontrol bersama mempertahankan tipe dan nilai telepon/email serta isian angka', () => {
    const dom = setup();
    const { document } = dom.window;
    const phone = document.querySelector('#telepon');
    const email = document.querySelector('#email');
    const qty = document.querySelector('#qty');
    assert.equal(phone.type, 'tel'); assert.equal(phone.inputMode, 'tel'); assert.equal(phone.value, '08123456789');
    assert.equal(email.type, 'email'); assert.equal(email.inputMode, 'email'); assert.equal(email.value, '123nama@example.com');
    assert.equal(qty.type, 'number'); assert.equal(qty.inputMode, 'numeric'); assert.equal(qty.value, '2');
    assert.equal(qty.name, 'qty');
    const buttons = qty.closest('.fc-stepper').querySelectorAll('button');
    buttons[1].click(); assert.equal(qty.value, '3');
    buttons[0].click(); assert.equal(qty.value, '2');
    dom.window.close();
});

test('kontrol tanggal dan bulan mempertahankan nilai dan nama field native', () => {
    const dom = setup();
    const date = dom.window.document.querySelector('#tanggal');
    const month = dom.window.document.querySelector('#bulan');
    assert.equal(date.type, 'date'); assert.equal(date.name, 'date'); assert.equal(date.value, '2026-12-07');
    assert.equal(month.type, 'month'); assert.equal(month.name, 'month'); assert.equal(month.value, '2026-12');
    assert.equal(date.getAttribute('data-fc-enhanced'), '1');
    assert.equal(month.getAttribute('data-fc-enhanced'), '1');
    assert.equal(date.nextElementSibling.tagName, 'BUTTON');
    assert.equal(month.nextElementSibling.tagName, 'BUTTON');
    dom.window.close();
});

test('form baru dapat diinisialisasi tanpa mengubah tipe email atau nilai numerik', () => {
    const dom = setup();
    const { document } = dom.window;
    const section = document.createElement('section');
    section.innerHTML = '<input type="email" name="email2" inputmode="email" value="a@b.test"><input type="number" name="amount" inputmode="numeric" value="12501">';
    document.body.appendChild(section);
    dom.window.initFormControls(section);
    const [email, amount] = section.querySelectorAll('input');
    assert.equal(email.type, 'email'); assert.equal(email.inputMode, 'email'); assert.equal(email.value, 'a@b.test');
    assert.equal(amount.type, 'number'); assert.equal(amount.inputMode, 'numeric'); assert.equal(amount.value, '12501');
    dom.window.close();
});
