import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';
import ts from 'typescript';

const origin = 'http://192.168.110.7:8018';
const source = origin + '/stickers/douyin/1234567890abcdef.webp';
function setup(env = 'develop') {
    const calls = [], files = [], exports = {}; let current = origin;
    const fs = { readdirSync: () => [], writeFile(value) { files.push(value); value.success(); } };
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/qa-image.ts', import.meta.url), 'utf8'),
        { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } }).outputText,
    { exports, ArrayBuffer, wx: { env: { USER_DATA_PATH: 'wxfile://private' },
        getAccountInfoSync: () => ({ miniProgram: { envVersion: env } }), getFileSystemManager: () => fs,
        request: value => calls.push(value) }, require: () => ({ apiOrigin: () => current }) });
    return { read: exports.readQaImage, calls, files, changeOrigin: value => current = value };
}

test('HTTP图片只在本机开发预览转换，正式版、跨域和原图不读取不写文件', async () => {
    const release = setup('release'); assert.equal(await release.read(source), null); assert.equal(release.calls.length, 0);
    const e = setup();
    for (const url of ['https://img.leomessi.cn/a.webp', origin + '/storage/original.webp', source + '?private=1']) assert.equal(await e.read(url), null);
    assert.equal(e.calls.length, 0); assert.equal(e.files.length, 0);
});

test('开发HTTP表情按二进制读取为内部展示路径，重复图片共用请求，不带账号凭据', async () => {
    const e = setup(), first = e.read(source), second = e.read(source);
    assert.equal(e.calls.length, 1); assert.equal(e.calls[0].responseType, 'arraybuffer'); assert.equal(e.calls[0].header, undefined);
    e.calls[0].success({ statusCode: 200, data: new ArrayBuffer(16) });
    const path = await first; assert.equal(await second, path);
    assert.match(path, /^wxfile:\/\/private\/mini-qa-media-[a-f0-9]+\.webp$/);
    assert.equal(e.files.length, 1);
});

test('失败可重试，超大响应及环境切换不写入展示缓存', async () => {
    const e = setup(); let work = e.read(source); e.calls[0].fail(); assert.equal(await work, null); await Promise.resolve();
    work = e.read(source); assert.equal(e.calls.length, 2);
    e.calls[1].success({ statusCode: 200, data: new ArrayBuffer(2 * 1024 * 1024 + 1) }); assert.equal(await work, null); await Promise.resolve();
    work = e.read(source); e.changeOrigin('https://img.leomessi.cn'); e.calls[2].success({ statusCode: 200, data: new ArrayBuffer(16) });
    assert.equal(await work, null); assert.equal(e.files.length, 0);
});


test('PNG表情与WebP一样进入开发内部展示缓存，保留PNG扩展名',async()=>{
 const e=setup(),url=origin+'/stickers/douyin/1f454cfce01c142b.png',work=e.read(url);
 assert.equal(e.calls.length,1);e.calls[0].success({statusCode:200,data:new ArrayBuffer(16)});
 assert.match(await work,/\.png$/);assert.equal(e.files.length,1);
});
