import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import postcss from 'postcss';

const source = readFileSync('public/css/berkah-admin.css', 'utf8');
const css = postcss.parse(source);
function rules(selector) {
    const result = [];
    css.walkRules(rule => { if (rule.selector === selector) result.push(rule); });
    return result;
}
function prop(rule, name) {
    let value;
    rule.walkDecls(name, declaration => { value = declaration.value; });
    return value;
}

test('label bilah chip bergulir bersama chip, bukan menimpa isi di sebelahnya', () => {
    const labels = rules('.adm-chipbar__label');
    assert.ok(labels.some(rule => prop(rule, 'position') === 'static' && rule.parent.type === 'atrule' && rule.parent.params.includes('560px')));
    for (const label of labels) assert.notEqual(prop(label, 'position'), 'sticky');
    assert.ok(rules('.adm-chipbar').some(rule => prop(rule, 'overflow-x') === 'auto'));
    for (const path of ['resources/views/rental/admin.blade.php', 'resources/views/roles/admin/audit/index.blade.php']) {
        const blade = readFileSync(path, 'utf8');
        assert.match(blade, /class="adm-chipbar__label"/);
    }
    assert.match(source, /\.adm-chipbar :is\(a, button\):focus-visible \{ outline-offset: -3px; \}/);
});

test('permukaan lengket admin menutupi teks yang lewat di belakangnya', () => {
    const topbars = rules('.adm-topbar');
    const mobile = topbars.find(rule => rule.parent.type === 'atrule' && rule.parent.params.includes('560px') && prop(rule, 'background'));
    assert.ok(mobile);
    assert.equal(prop(mobile, 'background'), 'var(--adm-surface)');
    assert.equal(prop(rules('.adm-sidebar__head')[0], 'background'), '#4a041c');
    assert.equal(prop(rules('.adm-user')[0], 'background'), '#300211');
});
