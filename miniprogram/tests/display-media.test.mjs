import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function setup() {
    const requests = [], downloads = [], decodes = [];
    class RequestError extends Error { constructor(code, message) { super(message); this.code = code; } }
    const module = { exports: {} };
    const request = { RequestError, getJson(path) {
        let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
        const entry = { path, resolve, reject, aborted: false }; requests.push(entry);
        return { promise, abort() { entry.aborted = true; } };
    } };
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/display-media.ts', import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText, { Error, module, exports: module.exports, require: () => request, wx: {
        downloadFile(options) { const entry = { ...options, aborted: false }; downloads.push(entry); return { abort() { entry.aborted = true; entry.fail(); } }; },
        getImageInfo: options => decodes.push(options),
    } });
    return { displayMedia: module.exports.displayMedia, requests, downloads, decodes };
}
const flush = () => new Promise(resolve => setTimeout(resolve, 0));
test('每次重新读取展示图，优先兼容图，不因WebP信息接口失效阻断原生预览', async () => {
    const { displayMedia, requests, downloads, decodes } = setup();
    const operation = displayMedia('photo'); assert.equal(requests[0].path, '/api/mini/v1/photos/photo/media');
    requests[0].resolve({ schema_version: 1, id: 'photo', image_url: 'https://cdn.test/avif', fallback_url: 'https://cdn.test/display.webp' }); await flush();
    assert.equal(downloads[0].url, 'https://cdn.test/display.webp');
    downloads[0].success({ statusCode: 200, tempFilePath: 'wxfile://webp' });
    assert.equal(await operation.promise, 'wxfile://webp'); assert.equal(decodes.length, 0);
    const next = displayMedia('photo'); requests[1].resolve({ schema_version: 1, id: 'photo', image_url: null });
    await assert.rejects(next.promise, /展示图未能加载/); assert.equal(requests.length, 2);
});
test('兼容图下载失败后尝试另一条服务端展示图地址', async () => {
    const { displayMedia, requests, downloads } = setup();
    const operation = displayMedia('photo');
    requests[0].resolve({ schema_version: 1, id: 'photo', image_url: 'https://cdn.test/avif', fallback_url: 'https://cdn.test/display.webp' }); await flush();
    downloads[0].fail(); await flush(); assert.equal(downloads[1].url, 'https://cdn.test/avif');
    downloads[1].success({ statusCode: 200, tempFilePath: 'wxfile://alternate' });
    assert.equal(await operation.promise, 'wxfile://alternate');
});
test('下载超时失败不返回假文件，取消中止下载，版本错图拒绝下载', async () => {
    const { displayMedia, requests, downloads } = setup();
    let operation = displayMedia('photo'); requests[0].resolve({ schema_version: 1, id: 'photo', image_url: 'https://cdn.test/display.webp' }); await flush();
    downloads[0].fail(); await assert.rejects(operation.promise, /展示图未能加载/);
    operation = displayMedia('photo'); requests[1].resolve({ schema_version: 1, id: 'photo', image_url: 'https://cdn.test/display.webp' }); await flush();
    operation.cancel(); await assert.rejects(operation.promise, /操作已取消/); assert.equal(downloads[1].aborted, true);
    operation = displayMedia('photo'); requests[2].resolve({ schema_version: 1, id: 'wrong', image_url: 'https://cdn.test/display.webp' });
    await assert.rejects(operation.promise, /展示图资料无效/); assert.equal(downloads.length, 2);
});
