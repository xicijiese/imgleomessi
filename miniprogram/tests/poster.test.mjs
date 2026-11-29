import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const code = 'A'.repeat(24), cap = 'B'.repeat(48);
function setup() {
    let page, owner = 'test|guest'; const requests = [], images = [], previews = [], timers = new Map(); let timerId=0;
    const queue = (list, args) => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); list.push({ ...args, resolve, reject }); return promise; };
    const shares = { shareOwner: () => owner, createShare: (type, key) => queue(requests, { type, key, create: true }),
        shareRequest: (path, method, data, token) => queue(requests, { path, method, data, token }), posterImage: (path, token) => queue(images, { path, token }),
        targetPath: () => '/pages/photo/index?id=photo', friendShare: () => ({ path: 'share-path' }) };
    const module = { exports: {} };
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/poster/index.ts', import.meta.url), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 } }).outputText,
        { module, exports: module.exports, Error, setTimeout:fn=>{timers.set(++timerId,fn);return timerId;}, clearTimeout:id=>timers.delete(id), Page(value) { page = value; }, wx: { previewImage: value => previews.push(value) },
            require: path => path.endsWith('/shares') ? shares : { readTheme: () => ({ theme: 'dark' }), applyTheme() {} } });
    page.setData = value => Object.assign(page.data, value); page._type = 'photo'; page._key = 'photo';
    return { page, requests, images, previews, timers, changeOwner: () => { owner = 'test|new-account'; } };
}
const flush = () => new Promise(resolve => setTimeout(resolve, 0));
const share = { code, poster_token: cap, title: '照片' };
test('海报真实生成中可检查结果，只读预览明确关闭长按菜单', async () => {
    const { page, requests, images, previews } = setup(); const work = page.generate(); requests[0].resolve(share); await flush();
    assert.equal(requests[1].method, 'POST'); assert.equal(requests[1].token, cap);
    requests[1].resolve({ status: 'pending', title: '照片', path: '/pages/photo/index?id=photo', image_path: null }); await work;
    assert.equal(page.data.status, 'pending'); const check = page.check(); assert.equal(requests[2].method, 'GET');
    requests[2].resolve({ status: 'ready', title: '照片', path: '/pages/photo/index?id=photo', image_path: '/image' }); await flush(); images[0].resolve('wxfile://poster.png'); await check;
    assert.equal(page.data.image, 'wxfile://poster.png'); page.preview(); assert.equal(previews[0].showmenu, false);
});
test('生成或图片失败不伪称就绪，重新生成不复用失败的海报凭证', async () => {
    const { page, requests } = setup(); let work = page.generate(); requests[0].resolve(share); await flush(); requests[1].reject(new Error('服务暂不可用')); await work;
    assert.equal(page.data.status, 'failed'); assert.equal(page.data.image, ''); assert.match(page.data.error, /服务暂不可用/);
    work = page.generate(); assert.equal(requests[2].create, true); requests[2].reject(new Error('断网')); await work; assert.equal(page.data.busy, false);
});
test('离页和换账号后的迟到结果不会恢复旧海报，不出现保存到相册能力', async () => {
    const { page, requests, changeOwner } = setup(); let work = page.generate(); page.onHide(); requests[0].resolve(share); await work; assert.equal(page._share, null);
    work = page.generate(); requests[1].resolve(share); await flush(); changeOwner(); page.onShow(); requests[2].resolve({ status: 'ready', path: '/pages/photo/index?id=photo', image_path: '/image' }); await work;
    assert.equal(page.data.image, ''); assert.equal(page.data.status, 'expired'); assert.equal(page._share, null);
    const source = readFileSync(new URL('../pages/poster/index.ts', import.meta.url), 'utf8') + readFileSync(new URL('../pages/poster/index.wxml', import.meta.url), 'utf8');
    assert.equal(/saveImageToPhotosAlbum|writePhotosAlbum|保存海报|保存到相册/.test(source), false);
});

test('海报生成中自动检查并显示就绪图片，离页取消等待',async()=>{
 const e=setup(),work=e.page.generate();e.requests[0].resolve(share);await flush();e.requests[1].resolve({status:'pending',title:'照片',path:'/pages/photo/index?id=photo',image_path:null});await work;
 assert.equal(e.timers.size,1);const [id,fn]=e.timers.entries().next().value;e.timers.delete(id);fn();
 assert.equal(e.requests[2].method,'GET');e.requests[2].resolve({status:'ready',title:'照片',path:'/pages/photo/index?id=photo',image_path:'/image'});await flush();e.images[0].resolve('wxfile://ready.png');await flush();assert.equal(e.page.data.image,'wxfile://ready.png');assert.equal(e.timers.size,0);
 e.page.data.status='pending';e.page.scheduleCheck();assert.equal(e.timers.size,1);e.page.onHide();assert.equal(e.timers.size,0);
});
