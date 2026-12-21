import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = path => readFileSync(path, 'utf8');
const css = read('public/css/berkah-admin.css');

test('ringkasan angka admin dipadatkan khusus ponsel tanpa memotong keterangan', () => {
    for (const path of ['resources/views/catalog/admin.blade.php', 'resources/views/roles/admin/notifications.blade.php', 'resources/views/roles/admin/audit/index.blade.php']) {
        const blade = read(path);
        assert.match(blade, /class="adm-stats adm-stats--compact" data-adm-reveal="stats"/);
        assert.match(blade, /data-adm-count/);
    }
    assert.doesNotMatch(read('resources/views/rental/cashbook.blade.php'), /adm-stats--compact/);
    const section = css.slice(css.indexOf('/* Ringkasan angka sederhana:'));
    assert.match(section, /min-width:\s*320px\) and \(max-width:\s*700px/);
    assert.match(section, /grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\)/);
    assert.match(section, /overflow-wrap:\s*anywhere/);
    assert.doesNotMatch(section, /text-overflow:\s*ellipsis|line-clamp|display:\s*none/);
    assert.match(section, /prefers-reduced-motion:\s*no-preference/);
    assert.match(section, /\.adm-stats--compact\.is-in \.adm-stat/);
});
