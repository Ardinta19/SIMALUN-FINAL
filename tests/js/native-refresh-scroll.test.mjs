import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import postcss from 'postcss';

const read = path => readFileSync(path, 'utf8');
const motion = read('public/js/berkah-motion.js');
const motionCss = read('public/css/berkah-motion.css');
const adminCss = postcss.parse(read('public/css/berkah-admin.css'));

test('sentuh memakai browser asli dan refresh tidak dipicu paksa oleh mesin gerak', () => {
    assert.match(motion, /syncTouch:\s*false/);
    assert.match(motion, /smoothWheel:\s*true/);
    assert.doesNotMatch(motion, /location\.reload\s*\(/);
    assert.match(read('resources/views/layouts/admin.blade.php'), /<html lang="id" data-bk-no-smooth>/);
    assert.match(motionCss, /\.bk-how[\s\S]{0,400}overscroll-behavior-y:\s*auto/);
    assert.doesNotMatch(motionCss, /overscroll-behavior-y:\s*none/);
});

test('panel vertikal terbuka menahan overscroll di perangkat sentuh tanpa mengunci strip atau halaman', () => {
    let target;
    adminCss.walkAtRules('media', at => {
        if (at.params === '(hover: none) and (pointer: coarse)') {
            at.walkRules(rule => {
                if (rule.selector.includes('.adm-sidebar[data-open="true"]')) target = rule;
            });
        }
    });
    assert.ok(target);
    assert.match(target.selector, /\.adm-drawer\[data-open="true"\] \.adm-drawer__body/);
    assert.match(target.selector, /\.adm-suggest__panel:not\(\[hidden\]\)/);
    assert.doesNotMatch(target.selector, /\.adm-chipbar|\.adm-scroll-x|\bbody\b|\bhtml\b/);
    assert.ok(target.nodes.some(node => node.prop === 'overscroll-behavior-y' && node.value === 'contain'));
    assert.ok(!target.nodes.some(node => node.prop === 'overflow' || node.prop === 'touch-action'));
    assert.match(read('public/css/berkah-controls.css'), /overscroll-behavior:\s*contain/);
    assert.match(read('public/css/berkah-experience.css'), /\.bk-dialog\s*\{[\s\S]*?overscroll-behavior:\s*contain/);
});
