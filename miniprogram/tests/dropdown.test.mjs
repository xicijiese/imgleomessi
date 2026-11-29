import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

test('图库与相册分类/排序保持就地下拉，不能回退为底部原生picker', () => {
    for (const page of ['gallery', 'albums']) {
        const template = readFileSync(new URL('../pages/' + page + '/index.wxml', import.meta.url), 'utf8');
        assert.doesNotMatch(template, /<picker\b[^>]*\brange=/, page + '仍在使用会弹出底部面板的原生选择器');
        assert.match(template, /<select-menu\b/);
    }
});

const module = { exports: {} };
vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/dropdown.ts', import.meta.url), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } }).outputText, { module, exports: module.exports });
const { dropdownLayout } = module.exports;
test('菜单贴着控件下沿展开，长列表限高并可独立滚动', () => {
    const box = dropdownLayout({ left: 30, top: 100, width: 150, height: 44 }, 30, 390, 844, 68);
    assert.equal(box.top, 148); assert.equal(box.left, 30); assert.equal(box.height, 264); assert.equal(box.up, false);
});
test('屏幕下部控件向上展开且右侧不越界', () => {
    const box = dropdownLayout({ left: 250, top: 650, width: 150, height: 44 }, 20, 390, 800, 68);
    assert.equal(box.up, true); assert.equal(box.top + box.height, 646);
    assert.ok(box.left + box.width <= 378); assert.ok(box.top >= 68);
});
