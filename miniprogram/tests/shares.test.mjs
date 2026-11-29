import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const origin = 'http://127.0.0.1:8017', code = 'A'.repeat(24), capability = 'B'.repeat(48);
function setup() {
    const pending = [], reads = [], downloads = [], navigation = [], messages = [], storage = new Map();
    class RequestError extends Error { constructor(code, message) { super(message); this.code = code; } }
    const wx = { getStorageSync: key => storage.get(key), request: request => pending.push(request), downloadFile: request => downloads.push(request),
        reLaunch: value => navigation.push(value), showModal: value => messages.push(value) };
    const module = { exports: {} };
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/shares.ts', import.meta.url), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } }).outputText,
        { module, exports: module.exports, Error, wx, require(path) {
            if (path === './share-visit') return { beginShareVisit() {} };
            if (path === './config') return { apiOrigin: () => origin };
            if (path === './interactions') return { hasAccount: () => !!storage.get('mini_token') };
            return { RequestError, getJson(path) { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); reads.push({ path, resolve, reject }); return { promise }; } };
        } });
    return { shares: module.exports, pending, reads, downloads, navigation, messages, storage };
}
const material = () => ({ code, title: '对应内容', path: '/pages/home/index?share=' + code, image_url: origin + '/api/mini/v1/shares/' + code + '/cover', poster_token: capability, expires_in: 1800 });

test('四类分享异步使用服务端code及封面，本地回退保持各自内容，不泄露海报凭证', async () => {
    const { shares, pending } = setup();
    for (const type of ['home', 'photo', 'album', 'topic']) {
        const key = type === 'home' ? 'home' : '冠军';
        const value = shares.friendShare(type, key, '本地标题');
        assert.equal(value.path, type === 'home' ? '/pages/home/index' : '/pages/' + type + '/index?' + (type === 'photo' ? 'id=' : 'slug=') + encodeURIComponent(key));
        assert.equal(pending.at(-1).data.type, type); assert.equal(pending.at(-1).data.key, key);
        pending.at(-1).success({ statusCode: 200, data: { data: material() } });
        const result = await value.promise;
        assert.equal(result.path, '/pages/home/index?share=' + code); assert.equal(result.imageUrl, material().image_url);
        assert.equal(JSON.stringify(result).includes(capability), false);
    }
});

test('分享生成拒绝外部地址和账号切换迟到响应，不自动重试写请求', async () => {
    const { shares, pending, storage } = setup();
    let work = shares.createShare('home', 'home');
    pending[0].success({ statusCode: 200, data: { data: { ...material(), image_url: 'https://untrusted.example/original.jpg' } } });
    await assert.rejects(work, /分享资料无效/);
    work = shares.createShare('home', 'home'); storage.set('mini_token', 'other-account');
    pending[1].success({ statusCode: 200, data: { data: material() } }); await assert.rejects(work, /登录或连接环境已变化/);
    work = shares.createShare('home', 'home'); pending[2].fail(); await assert.rejects(work, /无法连接/); assert.equal(pending.length, 3);
});

test('好友凭证和小程序码落地均重新校验并进入真实目标，下架及伪造路径不跳转', async () => {
    const { shares, reads, navigation, messages } = setup();
    for (const type of ['home', 'photo', 'album', 'topic']) {
        const work = shares.resolveSharedLaunch(type === 'home' ? { share: code } : { scene: encodeURIComponent('s=' + code) });
        assert.equal(reads.at(-1).path, '/api/mini/v1/shares/' + code);
        const key = 'champion', path = shares.targetPath(type, key);
        reads.at(-1).resolve({ type, key, path }); await work; assert.equal(navigation.at(-1).url, path);
    }
    let work = shares.resolveSharedLaunch({ share: code }); reads.at(-1).reject(new Error('下架')); await work;
    work = shares.resolveSharedLaunch({ share: code }); reads.at(-1).resolve({ type: 'photo', key: 'x', path: 'https://evil.example/' }); await work;
    await shares.resolveSharedLaunch({ scene: 'invalid' }); assert.equal(navigation.length, 4); assert.equal(messages.length, 3);
});

test('海报只读临时预览携带私有凭证，拒绝任意图片URL并隔离账号切换', async () => {
    const { shares, downloads, storage } = setup(); const path = '/api/mini/v1/shares/' + code + '/poster/image?theme=dark';
    let work = shares.posterImage(path, capability); assert.equal(downloads[0].header['X-Mini-Poster-Token'], capability);
    downloads[0].success({ statusCode: 200, tempFilePath: 'wxfile://preview.png' }); assert.equal(await work, 'wxfile://preview.png');
    await assert.rejects(shares.posterImage('https://evil.example/file', capability), /地址无效/);
    work = shares.posterImage(path, capability); storage.set('mini_token', 'other'); downloads[1].success({ statusCode: 200, tempFilePath: 'wxfile://wrong.png' }); await assert.rejects(work, /登录或连接已变化/);
});
