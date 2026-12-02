import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const source = readFileSync('public/js/berkah-variants.js', 'utf8');
const card = (id, detail = false) => `
<div ${detail ? 'class="bk-product-detail"' : 'data-bk-product'}>
  <img data-bk-preview-img src="/red.jpg" alt="Merah">
  <div data-bk-variants>
    <button data-variant-id="${id}1" data-variant-name="Merah" data-variant-stock="5" data-variant-cover="/red.jpg" aria-pressed="true"><span>Merah</span></button>
    <button data-variant-id="${id}2" data-variant-name="Habis" disabled aria-pressed="false">Habis</button>
    <button data-variant-id="${id}3" data-variant-name="Biru" data-variant-stock="2" data-variant-cover="/blue.jpg" aria-pressed="false"><span>Biru</span></button>
  </div><p data-bk-variant-label>Warna: Merah</p>
  <form class="bk-like-form"><input name="liked" value="1"></form>
  <form method="get"><input name="starts_on"></form>
  <form data-bk-cart-form><input name="variant_id" value="${id}1"><div data-bk-qty><input type="number" value="4" max="5"></div></form>
  ${detail ? '<button data-bk-photo data-photo-variant="" data-photo-src="/red.jpg"></button><button data-bk-photo data-photo-variant="' + id + '3" data-photo-src="/blue.jpg"></button>' : ''}
</div>`;
function setup(html) {
    const dom = new JSDOM(`<!doctype html><body>${html}</body>`, { runScripts: 'outside-only', url: 'https://example.test/' });
    dom.window.eval(source);
    dom.window.document.dispatchEvent(new dom.window.Event('DOMContentLoaded'));
    return dom;
}
function verify(scope, id) {
    scope.querySelector(`[data-variant-id="${id}3"] span`).click();
    assert.equal(scope.querySelector('[name=variant_id]').value, `${id}3`);
    assert.equal(scope.querySelector('[name=liked]').value, '1');
    assert.equal(scope.querySelector('[data-bk-variant-label]').textContent, 'Warna: Biru');
    assert.equal(scope.querySelector('[data-bk-preview-img]').getAttribute('src'), '/blue.jpg');
    assert.equal(scope.querySelector('[type=number]').value, '2');
    assert.equal(scope.querySelector('[type=number]').max, '2');
    assert.equal(scope.querySelector(`[data-variant-id="${id}3"]`).getAttribute('aria-pressed'), 'true');
}
test('katalog dan detail memilih warna pada formulir keranjang, bukan suka atau tanggal', () => {
    const dom = setup(card('a') + card('b', true));
    const [first, second] = dom.window.document.body.children;
    verify(first, 'a');
    assert.equal(second.querySelector('[name=variant_id]').value, 'b1');
    verify(second, 'b');
    assert.equal(second.querySelector('[data-photo-variant="b3"]').hidden, false);
    dom.window.close();
});
test('kartu yang dimasukkan belakangan aktif sekali dan tidak mempengaruhi kartu lain', () => {
    const dom = setup(card('a'));
    const { document, Event } = dom.window;
    document.body.insertAdjacentHTML('beforeend', card('b'));
    document.dispatchEvent(new Event('bk:content-updated'));
    document.dispatchEvent(new Event('bk:content-updated'));
    const second = document.body.lastElementChild;
    let changes = 0;
    second.querySelector('[type=number]').addEventListener('change', () => changes++);
    verify(second, 'b');
    assert.equal(changes, 1);
    assert.equal(document.body.firstElementChild.querySelector('[name=variant_id]').value, 'a1');
    dom.window.close();
});
test('tombol panah melewati warna habis', () => {
    const dom = setup(card('a'));
    const { document, KeyboardEvent } = dom.window;
    const red = document.querySelector('[data-variant-id="a1"]');
    red.focus();
    red.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    assert.equal(document.activeElement.getAttribute('data-variant-id'), 'a3');
    assert.equal(document.querySelector('[name=variant_id]').value, 'a3');
    dom.window.close();
});
