import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import test from 'node:test';

test('小程序启动页面清单不能重复，且每个入口都有原生页面文件', () => {
    const manifest = JSON.parse(readFileSync(new URL('../app.json', import.meta.url), 'utf8'));
    assert.equal(new Set(manifest.pages).size, manifest.pages.length, '重复页面会导致微信模拟器启动失败');
    for (const page of manifest.pages) {
        for (const extension of ['ts', 'wxml', 'json']) {
            assert.ok(existsSync(new URL(`../${page}.${extension}`, import.meta.url)), `${page} 缺少 ${extension}`);
        }
    }
});
