import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

function files(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
        const path = join(dir, entry.name);
        return entry.isDirectory() ? files(path) : path.endsWith('.blade.php') ? [path] : [];
    });
}
function inputs(path) {
    // Panah PHP tidak boleh memotong tag input di tengah atribut Blade.
    const template = readFileSync(path, 'utf8').replaceAll('->', '→');
    return [...template.matchAll(/<input\b[^>]*>/gi)].map(match => match[0]);
}
function attr(tag, name) {
    return tag.match(new RegExp(`\\b${name}\\s*=\\s*["']([^"']*)["']`, 'i'))?.[1]?.toLowerCase();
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
