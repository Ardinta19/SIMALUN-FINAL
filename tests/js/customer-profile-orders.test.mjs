import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

test('profil pelanggan punya pintasan terlihat ke daftar pesanan yang sama', () => {
    const profile = readFileSync('resources/views/roles/customer/profile/show.blade.php', 'utf8');
    const match = profile.match(/<section class="bk-profile-card" id="profile-orders"[\s\S]*?<\/section>/);
    assert.ok(match, 'bagian pesanan tidak ditemukan');
    assert.match(match[0], /aria-labelledby="profile-orders-title"/);
    assert.match(match[0], /<h2 id="profile-orders-title">Pesanan saya<\/h2>/);
    assert.match(match[0], /href="\{\{ route\('rental\.orders\.index'\) \}\}"/);
    assert.match(match[0], /Lihat pesanan saya/);
    assert.doesNotMatch(match[0], /<button|data-smart-back|target="_blank"/);
});
