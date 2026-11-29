import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';
const module = { exports: {} };
vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/focal.ts', import.meta.url), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } }).outputText, { module, exports: module.exports });
const { focalLayout } = module.exports;
test('横图在方形封面内等比铺满，左右焦点只改变裁切位置', () => {
    assert.equal(focalLayout(400, 200, 100, 100, 0, 50), 'width:200px;height:100px;left:0px;top:0px');
    assert.equal(focalLayout(400, 200, 100, 100, 100, 50), 'width:200px;height:100px;left:-100px;top:0px');
    assert.equal(focalLayout(400, 200, 100, 100, 50, 50), 'width:200px;height:100px;left:-50px;top:0px');
});
test('竖图焦点与不同容器比例保持等比，不拉伸图像', () => {
    assert.equal(focalLayout(100, 200, 150, 100, 50, 100), 'width:150px;height:300px;left:0px;top:-200px');
    assert.equal(focalLayout(100, 200, 150, 100, 50, 20), 'width:150px;height:300px;left:0px;top:-40px');
});
test('无效尺寸安全回退，越界焦点被夹到可用范围', () => {
    assert.equal(focalLayout(0, 200, 100, 100), 'width:100%;height:100%;left:0;top:0');
    assert.equal(focalLayout(400, 200, 100, 100, 130, -10), 'width:200px;height:100px;left:-100px;top:0px');
});
