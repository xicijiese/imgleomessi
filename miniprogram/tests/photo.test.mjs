import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

const id = '12345678-1234-4234-8234-123456789012';
function setup() {
    let page; const pending = [], navigation = [], media = [], saved = [], previewed = [], toasts = [], scrolled = [];
    class RequestError extends Error { constructor(code, message) { super(message); this.code = code; } }
    const request = { RequestError, getJson(path) {
        let resolve, reject;
        const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
        const call = { path, resolve, reject, aborted: false }; pending.push(call);
        return { promise, abort() { call.aborted = true; } };
    } };
    const wx = { pageScrollTo:value=>scrolled.push(value), getStorageSync: () => 'dark', setNavigationBarColor() {}, setBackgroundColor() {},
        saveImageToPhotosAlbum: options => saved.push(options), previewImage: options => previewed.push(options), showToast: options => toasts.push(options),
        getMenuButtonBoundingClientRect: () => ({ top: 28, height: 32, left: 280 }), getWindowInfo: () => ({ statusBarHeight: 24, windowWidth: 390 }),
        navigateBack: () => navigation.push('back'), reLaunch: value => navigation.push(value.url), redirectTo: value => navigation.push(value.url) };
    const module = { exports: {} };
    const code = ts.transpileModule(readFileSync(new URL('../pages/photo/index.ts', import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText;
    vm.runInNewContext(code, { Error, module, exports: module.exports, Page(options) { page = options; }, wx,
        getCurrentPages: () => [{ route: 'gallery' }, page],
        require(path) {
            if (path.endsWith('/shares')) return { friendShare(type, key, title) { return { title, path: '/pages/photo/index?id=' + key }; } };
            if (path.endsWith('/display-media')) return { displayMedia() {
                let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
                const item = { resolve, reject, cancelled: false }; media.push(item);
                return { promise, cancel() { item.cancelled = true; } };
            } };
            return path.endsWith('/home') ? { waterfall: items => [items, []] } : path.endsWith('/local-preview-image') ? { localPreviewImage: async () => null } : request;
        } });
    page.setData = values => Object.assign(page.data, values);
    return { page, pending, navigation, RequestError, media, saved, previewed, toasts, scrolled };
}
const payload = () => ({ schema_version: 1, photo: { id, title: '真实资料', image_url: null,
    career_stages: [], year: null, event_date: null, albums: [], source_platforms: [], tags: [] }, suggestions: [] });
const flush = () => new Promise(resolve => setTimeout(resolve, 0));

test('详情读取目标UUID，保留未知资料，返回原页面，分享正确图片', async () => {
    const { page, pending, navigation } = setup(); page.onLoad({ id });
    assert.equal(pending[0].path, '/api/mini/v1/photos/' + id);
    pending[0].resolve(payload()); await flush();
    assert.equal(page.data.response.photo.year, null); assert.equal(page.data.career, '');
    assert.equal(page.onShareAppMessage().path, '/pages/photo/index?id=' + id);
    page.back(); assert.equal(navigation[0], 'back');
});
test('下架404清除旧图，非法ID不发请求，离页后迟到响应不恢复内容', async () => {
    const { page, pending, RequestError } = setup(); page._id = id;
    let load = page.load(); pending[0].resolve(payload()); await load;
    load = page.load(); assert.equal(page.data.response, null);
    pending[1].reject(new RequestError('404', '不存在')); await load;
    assert.equal(page.data.unavailable, true); assert.equal(page.data.response, null);
    load = page.load(); page.onUnload(); pending[2].resolve(payload()); await load;
    assert.equal(page.data.response, null); assert.equal(pending[2].aborted, true);
    page._id = '../private'; await page.load(); assert.equal(pending.length, 3);
});
test('网络失败可重试，版本或图片ID错误不显示内容，推荐跳转不增加页面层级', async () => {
    const { page, pending, navigation } = setup(); page._id = id;
    let load = page.load(); pending[0].reject(new Error('网络失败')); await load; assert.ok(page.data.error);
    load = page.load(); pending[1].resolve({ ...payload(), schema_version: 99 }); await load; assert.equal(page.data.response, null);
    load = page.load(); const value = payload(); value.photo.id = 'wrong'; pending[2].resolve(value); await load; assert.equal(page.data.response, null);
    load = page.load(); const real = payload(); real.suggestions = [{ id: 'next', title: '推荐图' }]; pending[3].resolve(real); await load;
    page.openPhoto({ currentTarget: { dataset: { id: 'next' } } }); assert.equal(navigation[0], '/pages/photo/index?id=next');
});

test('仅提供预览，隐藏原生保存菜单，不调用相册写入，重复点击不重复操作', async () => {
    const { page, media, saved, previewed, toasts } = setup(); page._id = id; page.data.response = payload();
    const preview = page.preview(); void page.preview(); assert.equal(media.length, 1); media[0].resolve('wxfile://display'); await flush();
    assert.equal(saved.length, 0); assert.equal(previewed[0].showmenu, false);
    assert.equal(previewed[0].current, 'wxfile://display'); previewed[0].success(); await preview;
    assert.equal(page.save, undefined); assert.equal(saved.length, 0); assert.equal(toasts.length, 0);
});

test('预览404清除旧图，离页取消未完成操作，始终不调用相册写入', async () => {
    const { page, media, saved, toasts, RequestError } = setup(); page._id = id; page.data.response = payload();
    let preview = page.preview(); media[0].reject(new RequestError('404', '不存在')); await preview;
    assert.equal(saved.length, 0); assert.equal(page.data.response, null); assert.equal(page.data.unavailable, true);
    page.data.response = payload(); page.data.unavailable = false;
    preview = page.preview(); page.onUnload(); media[1].resolve('wxfile://late'); await preview;
    assert.equal(media[1].cancelled, true); assert.equal(saved.length, 0); assert.equal(toasts.length, 0);
});


test('回复定位输入框时按当前滚动和顶部导航避让计算，不误滚到评论列表顶部',()=>{
 const e=setup(),page=e.page;let callback;page.data.top=24;page.data.navHeight=44;
 const query={select(selector){assert.equal(selector,'#comment-composer');return this;},boundingClientRect(){return this;},selectViewport(){return this;},scrollOffset(){return this;},exec(cb){callback=cb;}};
 page.selectComponent=()=>({createSelectorQuery:()=>query});page.scrollReply();callback([{top:900},{scrollTop:400}]);
 assert.equal(e.scrolled.length,1);assert.equal(e.scrolled[0].scrollTop,1216);assert.equal(e.scrolled[0].duration,250);
 page.scrollReply();page._ticket++;callback([{top:900},{scrollTop:400}]);assert.equal(e.scrolled.length,1);
});

test('底部评论按钮直达写评论位置，游客也定位同处登录入口，不滚到列表顶部',()=>{
 const e=setup(),page=e.page;let queried=false;
 const query={select(selector){assert.equal(selector,'#comment-composer');queried=true;return this;},boundingClientRect(){return this;},selectViewport(){return this;},scrollOffset(){return this;},exec(cb){cb([{top:900},{scrollTop:400}]);}};
 page.selectComponent=()=>({createSelectorQuery:()=>query});page.scrollComments();
 assert.equal(queried,true);assert.equal(e.scrolled.length,1);assert.equal(e.scrolled[0].scrollTop,1216);
});
