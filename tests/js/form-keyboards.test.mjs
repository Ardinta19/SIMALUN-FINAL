import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { JSDOM } from 'jsdom';

function files(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
        const path = join(dir, entry.name);
        return entry.isDirectory() ? files(path) : path.endsWith('.blade.php') ? [path] : [];
    });
}
function inputs(path) {
    // Mask ekspresi Blade (yang bisa mengandung > atau kutip); lalu baca tag
    // dengan mengenali kutip agar > dalam nilai atribut tidak memotong tag.
    const template = readFileSync(path, 'utf8')
        .replace(/{{--[\s\S]*?--}}/g, '')
        .replace(/{{[\s\S]*?}}|{!![\s\S]*?!!}/g, match => 'X'.repeat(match.length));
    return [...template.matchAll(/<input\b(?:"[^"]*"|'[^']*'|[^'">])*>/gi)].map(match => match[0]);
}

function attr(tag, name) {
    return tag.match(new RegExp(`(?:^|\\s)${name}\\s*=\\s*["']([^"']*)["']`, 'i'))?.[1]?.toLowerCase();
}

test('semua input email, telepon, angka, dan kata sandi memiliki petunjuk yang sesuai', () => {
    let email = 0, phone = 0, number = 0, password = 0;
    const errors = [];
    for (const path of files('resources/views')) {
        for (const tag of inputs(path)) {
            const type = attr(tag, 'type');
            const mode = attr(tag, 'inputmode');
            const autocomplete = attr(tag, 'autocomplete');
            if (type === 'email') {
                email++;
                if (mode !== 'email' || autocomplete !== 'email' || attr(tag, 'autocapitalize') !== 'none' || attr(tag, 'spellcheck') !== 'false') errors.push(`${path}: email`);
            }
            if (type === 'tel') {
                phone++;
                if (mode !== 'tel') errors.push(`${path}: telepon`);
            }
            if (type === 'number') {
                number++;
                if (!['numeric', 'decimal'].includes(mode)) errors.push(`${path}: angka`);
            }
            if (type === 'password') {
                password++;
                if (!['current-password', 'new-password'].includes(autocomplete) || mode === 'numeric' || mode === 'tel') errors.push(`${path}: kata sandi`);
            }
        }
    }
    assert.ok(email >= 5 && phone >= 5 && number >= 20 && password >= 10, 'Inventaris input tidak lengkap');
    assert.deepEqual(errors, []);
});

test('login mempertahankan satu identifier campuran dan pilihan hanya aktif dengan JavaScript', () => {
    const template = readFileSync('resources/views/auth/login.blade.php', 'utf8');
    const input = inputs('resources/views/auth/login.blade.php').find(tag => /id="identifier"/.test(tag));
    assert.ok(input);
    assert.equal(attr(input, 'name'), 'identifier');
    assert.equal(attr(input, 'type'), 'text');
    assert.equal(attr(input, 'inputmode'), 'text');
    assert.equal(attr(input, 'autocomplete'), 'username');
    assert.match(template, /data-identifier-modes[^>]*hidden/);
    assert.match(template, /berkah-login-keyboard\.js/);
});

// Identitas kolom diuji secara eksplisit, bukan hanya mencari type yang sudah
// ada: jika field email tanpa sengaja kembali ke text, tes harus gagal.
test('petunjuk kolom kontak tercakup untuk publik, pelanggan, dan admin', () => {
    const fields = [
        ['resources/views/auth/register.blade.php', 'email', 'email'],
        ['resources/views/auth/register.blade.php', 'phone', 'tel'],
        ['resources/views/auth/forgot-password.blade.php', 'email', 'email', 2],
        ['resources/views/roles/customer/profile/edit.blade.php', 'profile-email', 'email'],
        ['resources/views/roles/customer/profile/edit.blade.php', 'profile-phone', 'tel'],
        ['resources/views/roles/customer/profile/edit.blade.php', 'profile-address-phone', 'tel'],
        ['resources/views/roles/customer/addresses/create.blade.php', 'address-phone', 'tel'],
        ['resources/views/roles/customer/addresses/edit.blade.php', 'address-phone', 'tel'],
        ['resources/views/roles/admin/profile_edit.blade.php', 'email', 'email'],
        ['resources/views/roles/admin/profile_edit.blade.php', 'phone', 'tel'],
        ['resources/views/rental/payment-settings.blade.php', 'pay-wa', 'tel'],
    ];
    for (const [path, id, type, count = 1] of fields) {
        // Reset password memiliki dua kolom email pada dua cabang template.
        const matches = inputs(path).filter(tag => count === 2 ? attr(tag, 'name') === id : attr(tag, 'id') === id);
        assert.equal(matches.length, count, `${path}: ${id}`);
        for (const tag of matches) {
            assert.equal(attr(tag, 'type'), type, `${path}: ${id}`);
            assert.equal(attr(tag, 'inputmode'), type, `${path}: ${id}`);
        }
    }
});

test('harga item tambahan menerima setiap rupiah bulat pada formulir tambah dan ubah', () => {
    const tags = inputs('resources/views/rental/addons.blade.php').filter(tag => attr(tag, 'name') === 'price');
    assert.equal(tags.length, 2);
    for (const tag of tags) {
        assert.equal(attr(tag, 'type'), 'number');
        assert.equal(attr(tag, 'inputmode'), 'numeric');
        assert.equal(attr(tag, 'step'), '1');
        const dom = new JSDOM(tag);
        const input = dom.window.document.querySelector('input');
        input.value = '15201';
        assert.equal(input.validity.stepMismatch, false);
        assert.equal(input.validity.valid, true);
        input.value = '15201.5';
        assert.equal(input.validity.stepMismatch, true);
        dom.window.close();
    }
});

test('formulir profil kedua peran meminta kata sandi saat mengubah email tanpa menyimpan nilai lama', () => {
    for (const path of ['resources/views/roles/customer/profile/edit.blade.php', 'resources/views/roles/admin/profile_edit.blade.php']) {
        const tags = inputs(path).filter(tag => attr(tag, 'name') === 'profile_email_password');
        assert.equal(tags.length, 1, path);
        assert.equal(attr(tags[0], 'type'), 'password');
        assert.equal(attr(tags[0], 'autocomplete'), 'current-password');
        assert.equal(attr(tags[0], 'value'), undefined);
        assert.match(readFileSync(path, 'utf8'), /hanya jika/i);
    }
    const bootstrap = readFileSync('bootstrap/app.php', 'utf8');
    assert.match(bootstrap, /dontFlash\(\['profile_email_password',\s*'token'\]\)/);
    assert.match(bootstrap, /trimStrings\(except:\s*\['profile_email_password'\]\)/);
});

test('galat perubahan kata sandi pelanggan terhubung ke kolom pada kantong yang benar', () => {
    const view = readFileSync('resources/views/roles/customer/profile/edit.blade.php', 'utf8');
    for (const [field, errorId] of [
        ['current_password', 'profile-current-password-error'],
        ['password', 'profile-new-password-error'],
    ]) {
        assert.match(view, new RegExp(`@error\\('${field}', 'updatePassword'\\) aria-invalid="true" aria-describedby="${errorId}"`));
        assert.match(view, new RegExp(`role="alert" id="${errorId}"`));
    }
});
