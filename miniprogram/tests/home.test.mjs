import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function compile(path, bindings) {
    const code = ts.transpileModule(
        readFileSync(new URL(path, import.meta.url), 'utf8'),
        {
            compilerOptions: {
                module: ts.ModuleKind.CommonJS,
                target: ts.ScriptTarget.ES2020,
            },
        },
    ).outputText;
    const module = { exports: {} };
    vm.runInNewContext(code, {
        module,
        exports: module.exports,
        setTimeout,
        clearTimeout,
        ...bindings,
    });
    return module.exports;
}

test('首页关于入口进入M25，不能把招募入口错误当作关于', () => {
    let page; const routes = [], toasts = [];
    compile('../pages/home/index.ts', { Page: value => page = value, require: () => ({}), wx: { navigateTo: value => routes.push(value.url), showToast: value => toasts.push(value.title) } });
    page.openTarget({ currentTarget: { dataset: { target: { page: 'M25' } } } });
    page.openTarget({ currentTarget: { dataset: { target: { page: 'M25', section: 'recruit' } } } });
    assert.deepEqual(routes, ['/pages/about/index?section=about', '/pages/about/index?section=recruit']); assert.equal(toasts.length, 0);
});

test('无跳转轮播点击保持当前页面且不弹出未开发提示', () => {
    let page; const actions = [];
    compile('../pages/home/index.ts', { Page: value => page = value, require: () => ({}), wx: { navigateTo: value => actions.push(value), showToast: value => actions.push(value) } });
    page.openTarget({ currentTarget: { dataset: {} } });
    page.openTarget({ currentTarget: { dataset: { target: null } } });
    assert.equal(actions.length, 0);
});

function requests() {
    let origin = 'https://example.invalid';
    const storage = new Map();
    const calls = [];
    const wx = {
        getStorageSync: (key) => storage.get(key),
        removeStorageSync: (key) => storage.delete(key),
        request(options) {
            const call = { options, aborted: false };
            calls.push(call);
            return {
                abort() {
                    call.aborted = true;
                    options.fail?.();
                },
            };
        },
    };
    const exports = compile('../utils/request.ts', {
        wx,
        require: () => ({ apiOrigin: () => origin }),
    });
    return { ...exports, calls, storage, setOrigin(value) { origin = value; } };
}

test('社交媒体入口打开弹窗，复制当前账号并处理失败，关闭后不再复制', () => {
    let page; const copies = [], toasts = [], routes = [];
    compile('../pages/home/index.ts', { Page: value => page = value, require: () => ({}), wx: {
        navigateTo: value => routes.push(value.url), showToast: value => toasts.push(value.title),
        setClipboardData: value => copies.push(value),
    } });
    page.data = { ...page.data, visible: true };
    page.setData = values => Object.assign(page.data, values);
    const dialog = { title: '社交媒体', items: [{ platform: '微博', account: '家里有八个金球' }, { platform: '网站', account: 'www.leomessi.cn' }] };
    page.openTarget({ currentTarget: { dataset: { target: { page: 'SOCIAL', dialog } } } });
    assert.equal(page.data.social.title, '社交媒体');
    assert.equal(routes.length, 0);
    page.copySocial({ currentTarget: { dataset: { index: 0 } } });
    assert.equal(copies[0].data, '家里有八个金球'); copies[0].success();
    assert.equal(toasts.at(-1), '已复制');
    page.copySocial({ currentTarget: { dataset: { index: 1 } } });
    assert.equal(copies[1].data, 'www.leomessi.cn'); copies[1].fail();
    assert.equal(toasts.at(-1), '复制失败，请重试');
    page.closeSocial();
    assert.equal(page.data.social, null);
    page.copySocial({ currentTarget: { dataset: { index: 0 } } });
    assert.equal(copies.length, 2);
});

test('首页离开时关闭社交媒体弹窗，复制回调不再弹提示', () => {
    let page; const toasts = []; let pending;
    compile('../pages/home/index.ts', { Page: value => page = value, require: () => ({}), wx: {
        setClipboardData: value => pending = value, showToast: value => toasts.push(value),
    } });
    page.data = { ...page.data, visible: true, social: { title: '社交媒体', items: [{ platform: '微博', account: '家里有八个金球' }] } };
    page.setData = values => Object.assign(page.data, values);
    page.copySocial({ currentTarget: { dataset: { index: 0 } } });
    page.onHide(); pending.success();
    assert.equal(page.data.social, null); assert.equal(toasts.length, 0);
});

test('游客读取不携带凭据，成功返回公开数据', async () => {
    const env = requests();
    env.storage.set('mini_token', 'not-for-public');
    const result = env.getJson('/api/mini/v1/home');
    assert.equal(env.calls[0].options.header.Authorization, undefined);
    assert.equal(env.calls[0].options.method, 'GET');
    env.calls[0].options.success({
        statusCode: 200,
        data: { data: { name: '球王影像' } },
    });
    assert.equal((await result.promise).name, '球王影像');
});

test('读取失败最多重试一次，限流不自动重试', async () => {
    const env = requests();
    const result = env.getJson('/api/mini/v1/home');
    const rejected = assert.rejects(
        result.promise,
        (error) => error.code === 'NETWORK',
    );
    env.calls[0].options.success({ statusCode: 503, data: {} });
    await new Promise((resolve) => setTimeout(resolve, 300));
    assert.equal(env.calls.length, 2);
    env.calls[1].options.success({ statusCode: 503, data: {} });
    await rejected;
    const limited = env.getJson('/api/mini/v1/home');
    const throttled = assert.rejects(
        limited.promise,
        (error) => error.code === '429',
    );
    env.calls[2].options.success({ statusCode: 429, data: {} });
    await throttled;
    assert.equal(env.calls.length, 3);
});

test('取消读取会停止请求和已安排的重试', async () => {
    const env = requests();
    const result = env.getJson('/api/mini/v1/home');
    const rejected = assert.rejects(
        result.promise,
        (error) => error.code === 'ABORTED',
    );
    env.calls[0].options.success({ statusCode: 503, data: {} });
    result.abort();
    await rejected;
    await new Promise((resolve) => setTimeout(resolve, 300));
    assert.equal(env.calls[0].aborted, true);
    assert.equal(env.calls.length, 1);
});

test('迟到的401不能清除用户刚取得的新登录凭据', async () => {
    const env = requests();
    env.storage.set('mini_token', 'old-session');
    env.storage.set('mini_token_origin', 'https://example.invalid');
    const result = env.getJson('/api/mini/v1/home', {}, true);
    const rejected = assert.rejects(
        result.promise,
        (error) => error.code === '401',
    );
    env.storage.set('mini_token', 'new-session');
    env.calls[0].options.success({ statusCode: 401, data: {} });
    await rejected;
    assert.equal(env.storage.get('mini_token'), 'new-session');
    const invalid = env.getJson('/api/mini/v1/home', {}, true);
    const invalidRejected = assert.rejects(
        invalid.promise,
        (error) => error.code === '401',
    );
    env.calls[1].options.success({ statusCode: 401, data: {} });
    await invalidRejected;
    assert.equal(env.storage.has('mini_token'), false);
});

test('瀑布流保留全部照片和各列中的图片顺序，缺少尺寸也可排版', () => {
    const { waterfall } = compile('../utils/home.ts', {});
    const items = [
        { id: 'a', width: 100, height: 300 },
        { id: 'b', width: 100, height: 100 },
        { id: 'c', width: null, height: null },
    ];
    const columns = waterfall(items);
    assert.equal(columns.length, 2);
    assert.equal(columns[0][0].id, 'a');
    assert.deepEqual(
        Array.from(columns[1], (item) => item.id),
        ['b', 'c'],
    );
    assert.equal(columns.flat().length, items.length);
});

test('快速切换菜单时迟到响应不能覆盖最后一次选择，分页失败可以重试原请求', async () => {
    const home = compile('../utils/home.ts', {});
    const pending = [];
    const request = {
        RequestError: class extends Error {},
        getJson(_path, params) {
            let resolve, reject;
            const promise = new Promise((yes, no) => {
                resolve = yes;
                reject = no;
            });
            pending.push({ resolve, reject, params });
            return { promise, abort() {} };
        },
    };
    let page;
    compile('../pages/home/index.ts', {
        Page(options) {
            page = options;
        },
        wx: {
            getStorageSync() {},
            setNavigationBarColor() {},
            setBackgroundColor() {},
        },
        require(path) {
            return path.endsWith('/home') ? home : request;
        },
    });
    page.setData = (data) => Object.assign(page.data, data);
    const payload = (category) => ({
        schema_version: 1,
        default_theme: 'dark',
        selected_category_id: category,
        photos: { data: [], next_cursor: null, has_more: false },
    });
    const first = page.load(false, 2);
    const last = page.load(false, 3);
    pending[1].resolve(payload(3));
    await last;
    pending[0].resolve(payload(2));
    await first;
    assert.equal(page.data.home.selected_category_id, 3);
    const failed = page.load(false, 4);
    pending[2].reject(new Error('offline'));
    await failed;
    page.retryMore();
    assert.equal(pending[3].params.category_id, 4);
    pending[3].resolve(payload(4));
});


test('接口断网时也立即应用已保存的浅色偏好', async () => {
    let page;
    const backgrounds = [];
    compile('../pages/home/index.ts', {
        Page(options) { page = options; },
        wx: {
            getStorageSync() { return 'light'; },
            getMenuButtonBoundingClientRect() { return { top: 28, height: 32, left: 280 }; },
            getWindowInfo() { return { statusBarHeight: 24, windowWidth: 390 }; },
            setNavigationBarColor() {},
            setBackgroundColor(value) { backgrounds.push(value.backgroundColor); },
        },
        require(path) {
            return path.endsWith('/home') ? compile('../utils/home.ts', {}) : {
                RequestError: class extends Error {},
                getJson() { return { promise: Promise.reject(new Error('offline')), abort() {} }; },
            };
        },
    });
    page.setData = (data) => Object.assign(page.data, data);
    page.onLoad();
    assert.equal(page.data.theme, 'light');
    assert.equal(backgrounds.at(-1), '#fffdf7');
    await page.load();
    assert.equal(page.data.theme, 'light');
    assert.equal(page.data.error, '内容加载失败，请重试。');
});


function homepageHarness(savedTheme) {
    let page;
    const pending = [];
    compile('../pages/home/index.ts', {
        Page(options) { page = options; },
        wx: { getStorageSync() { return savedTheme; }, setNavigationBarColor() {}, setBackgroundColor() {} },
        require(path) {
            return path.endsWith('/home') ? compile('../utils/home.ts', {}) : {
                RequestError: class extends Error {},
                getJson(_path, params) {
                    let resolve, reject;
                    const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
                    const call = { params, resolve, reject, aborted: false };
                    pending.push(call);
                    return { promise, abort() { call.aborted = true; } };
                },
            };
        },
    });
    page.setData = (value) => Object.assign(page.data, value);
    return { page, pending };
}
function homepagePayload(theme = 'dark') {
    return { schema_version: 1, default_theme: theme, selected_category_id: 0,
        notices: [], photos: { data: [], next_cursor: null, has_more: false } };
}

test('离开首页关闭公告，离页后迟到响应不得恢复旧公告或覆盖内容', async () => {
    const {page, pending} = homepageHarness();
    page.data.notice = {title: '即将撤回', body: '旧正文'};
    const loading = page.load();
    page.onHide();
    assert.equal(pending[0].aborted, true);
    assert.equal(page.data.notice, null);
    pending[0].resolve(homepagePayload());
    await loading;
    assert.equal(page.data.home, null);
    assert.equal(page.data.visible, false);
});

test('分页保留分类与游标，合并时去重，重试后保留原照片', async () => {
    const {page, pending} = homepageHarness('light');
    const previous = homepagePayload();
    previous.selected_category_id = 9;
    previous.photos = {data: [{id:'a',width:100,height:200}], next_cursor:'next-page',has_more:true};
    page.data.home = previous;
    const more = page.load(true);
    assert.equal(pending[0].params.category_id, 9);
    assert.equal(pending[0].params.cursor, 'next-page');
    pending[0].reject(new Error('offline'));
    await more;
    assert.equal(page.data.home.photos.data[0].id, 'a');
    page.retryMore();
    assert.equal(pending[1].params.cursor, 'next-page');
    const next = homepagePayload();
    next.selected_category_id = 9;
    next.photos.data = [{id:'a',width:100,height:200},{id:'b',width:100,height:100}];
    pending[1].resolve(next);
    await new Promise(resolve => setTimeout(resolve,0));
    assert.deepEqual(Array.from(page.data.home.photos.data,x=>x.id),['a','b']);
    assert.equal(page.data.theme, 'light');
});


test('仅开发预览允许私有IPv4启动地址，体验及正式版忽略该参数', () => {
    const origin = (version, host) => compile('../utils/config.ts', {wx: {
        getAccountInfoSync() { return {miniProgram:{envVersion:version}}; },
        getLaunchOptionsSync() { return {query:{miniQaHost:host}}; },
    }}).apiOrigin();
    assert.equal(origin('develop','192.168.110.7'),'http://192.168.110.7:8018');
    for (const host of ['10.0.0.2','172.16.0.2','172.31.255.2'])
        assert.equal(origin('develop',host),'http://'+host+':8018');
    for (const host of [undefined,'','127.0.0.1','8.8.8.8','localhost','192.168.110.7.evil.test','192.168.110.999','192.168.110.07','172.32.1.1','http://192.168.110.7','192.168.110.7:80'])
        assert.equal(origin('develop',host),'http://127.0.0.1:8017');
    for (const version of ['trial','release'])
        assert.equal(origin(version,'192.168.110.7'),'https://img.leomessi.cn');
});


test('本地展示图下载限制为开发地址派生图，并去重、限制并发、不携带凭据', async () => {
    const calls = [];
    let version = 'develop';
    const origin = 'http://192.168.110.7:8018';
    const {localPreviewImage} = compile('../utils/local-preview-image.ts', {
        require() { return {apiOrigin:()=>origin}; },
        wx: {
            getAccountInfoSync() { return {miniProgram:{envVersion:version}}; },
            downloadFile(options) { calls.push(options); },
        },
    });
    for (const url of ['http://other.test/storage/photos/derived/a/display.webp',origin+'/storage/photos/original/a.jpg',origin+'/storage/photos/derived/../display.webp',origin+'/storage/photos/derived/a/display.webp?token=secret'])
        assert.equal(await localPreviewImage(url),null);
    version='release';
    assert.equal(await localPreviewImage(origin+'/storage/photos/derived/a/display.webp'),null);
    version='trial';
    assert.equal(await localPreviewImage(origin+'/storage/photos/derived/a/display.webp'),null);
    assert.equal(calls.length,0);
    version='develop';
    const url=origin+'/storage/photos/derived/a/display.webp';
    const first=localPreviewImage(url);
    assert.equal(localPreviewImage(url),first);
    const queued=[];
    for(let i=0;i<4;i++) queued.push(localPreviewImage(origin+'/storage/photos/derived/test-'+i+'/thumbnail.webp'));
    assert.equal(calls.length,4);
    assert.equal(calls[0].header,undefined);
    calls[0].success({statusCode:200,tempFilePath:'wxfile://tmp-a.webp'});
    calls[0].complete();
    assert.equal(await first,'wxfile://tmp-a.webp');
    assert.equal(calls.length,5);
    for(const call of calls.slice(1)) { call.fail({errMsg:'failed'}); call.complete(); }
    assert.deepEqual(await Promise.all(queued),[null,null,null,null]);
    const retry=localPreviewImage(origin+'/storage/photos/derived/test-0/thumbnail.webp');
    assert.equal(calls.length,6);
    calls[5].success({statusCode:403,tempFilePath:'wxfile://error'});
    calls[5].complete();
    assert.equal(await retry,null);
});


test('图片失败接入本地临时文件且离页后不回写，保留正式图片回退逻辑', async () => {
    let page,resolve;
    compile('../pages/home/index.ts', {
        Page(options) {page=options;},
        require(path) {
            if(path.endsWith('/local-preview-image')) return {localPreviewImage:()=>new Promise(yes=>{resolve=yes;})};
            return path.endsWith('/home') ? compile('../utils/home.ts',{}) : {};
        },
    });
    const updates=[];
    page.setData=value=>{updates.push(value);Object.assign(page.data,value);};
    page.data.visible=true;
    const event={currentTarget:{dataset:{key:'home.banners[0].image_url',src:'http://local/display.webp',fallback:'http://local/display.webp'}}};
    const loading=page.imageError(event);
    resolve('wxfile://tmp-local.webp');await loading;
    assert.equal(updates[0]['home.banners[0].image_url'],'wxfile://tmp-local.webp');
    assert.equal(updates[0]['home.banners[0].fallback_url'],null);
    const old=page.imageError(event);page._ticket++;resolve('wxfile://stale.webp');await old;
    assert.equal(updates.length,1);
    const normal=page.imageError({currentTarget:{dataset:{key:'columns[0][0].image_url',src:'https://cdn/photo.avif',fallback:'https://cdn/photo.webp'}}});
    resolve(null);await normal;
    assert.equal(updates[1]['columns[0][0].image_url'],'https://cdn/photo.webp');
});


test('开发预览从最近使用再次冷启动时保留已验证的本地测试地址，正式版始终忽略', () => {
    const storage=new Map();
    let query={miniQaHost:'192.168.110.7'},version='develop';
    const wx={
        getAccountInfoSync() {return {miniProgram:{envVersion:version}};},
        getLaunchOptionsSync() {return {query};},
        getStorageSync(key) {return storage.get(key);},
        setStorageSync(key,value) {storage.set(key,value);},
    };
    const first=compile('../utils/config.ts',{wx});
    assert.equal(first.apiOrigin(),'http://192.168.110.7:8018');
    query={};
    const reopened=compile('../utils/config.ts',{wx});
    assert.equal(reopened.apiOrigin(),'http://192.168.110.7:8018');
    version='release';
    assert.equal(reopened.apiOrigin(),'https://img.leomessi.cn');
    version='trial';
    assert.equal(reopened.apiOrigin(),'https://img.leomessi.cn');
    version='develop';storage.set('mini_qa_host','evil.test');
    assert.equal(reopened.apiOrigin(),'http://127.0.0.1:8017');
});

test('切换测试环境时不向其他服务发送原登录令牌', async () => {
    const env = requests(); env.storage.set('mini_token', 'private-token');env.storage.set('mini_token_origin', 'https://other.invalid');
    const result = env.getJson('/api/mini/v1/auth/me', {}, true);
    assert.equal(env.calls[0].options.header.Authorization, undefined);
    env.calls[0].options.success({statusCode:200,data:{data:{}}});await result.promise;
});

test('请求重试途中切换服务不能把旧令牌发往新地址',async()=>{
 const e=requests();e.storage.set('mini_token','old-token');e.storage.set('mini_token_origin','https://example.invalid');
 const request=e.getJson('/api/mini/v1/auth/me',{},true);
 let failure;request.promise.catch(error=>{failure=error;});
 e.calls[0].options.success({statusCode:503,data:{}});e.setOrigin('https://other.invalid');
 await new Promise(resolve=>setTimeout(resolve,300));
 try {assert.equal(e.calls.length,1);assert.equal(failure?.code,'ENV_CHANGED');assert.equal(e.storage.get('mini_token'),'old-token');} finally {request.abort();}
});

test('公开配置外链入口打开专用网页承载页，参数保持编码',()=>{
 let page;const routes=[];compile('../pages/home/index.ts',{Page:value=>page=value,require:()=>({}),wx:{navigateTo:value=>routes.push(value.url)}});
 page.openTarget({currentTarget:{dataset:{target:{page:'WEB',url:'https://example.com/path?a=1&b=2'}}}});
 assert.deepEqual(routes,['/pages/web/index?url='+encodeURIComponent('https://example.com/path?a=1&b=2')]);
});

test('自定义入口图标加载失败只回退当前入口，不影响目标和其他入口', async () => {
    let page; const patches = [];
    compile('../pages/home/index.ts', { Page: value => page = value, require: () => ({ localPreviewImage: async () => null }) });
    page.data = { visible: true, home: { shortcuts: [{ icon_url: 'https://example.invalid/icon.webp' }, { icon_url: 'other' }] } };
    page.setData = patch => patches.push(patch);
    await page.shortcutIconError({ currentTarget: { dataset: { index: 0, src: 'https://example.invalid/icon.webp' } } });
    assert.equal(patches.length, 1);
    assert.equal(patches[0]['home.shortcuts[0].icon_url'], null);
    assert.deepEqual(Object.keys(patches[0]), ['home.shortcuts[0].icon_url']);
    assert.equal(page.data.home.shortcuts[1].icon_url, 'other');
});

test('旧图标的迟到错误不能清空新配置图标', async () => {
    let page, resolveImage; const patches = [];
    compile('../pages/home/index.ts', { Page: value => page = value, require: () => ({ localPreviewImage: () => new Promise(resolve => resolveImage = resolve) }) });
    page.data = { visible: true, home: { shortcuts: [{ icon_url: 'old' }] } };
    page.setData = patch => patches.push(patch);
    const pending = page.shortcutIconError({ currentTarget: { dataset: { index: 0, src: 'old' } } });
    page.data.home.shortcuts[0].icon_url = 'new';
    resolveImage(null); await pending;
    assert.equal(patches.length, 0);
});

test('本机自定义图标允许受限下载，不能扩大为任意设置文件或原图', async () => {
    const urls = [], origin = 'http://192.168.110.7:8018';
    const { localPreviewImage } = compile('../utils/local-preview-image.ts', {
        require: () => ({ apiOrigin: () => origin }),
        wx: { getAccountInfoSync: () => ({ miniProgram: { envVersion: 'develop' } }), downloadFile(options) {
            urls.push(options.url); options.success({ statusCode: 200, tempFilePath: 'wxfile://icon' }); options.complete();
        } },
    });
    assert.equal(await localPreviewImage(origin + '/storage/settings/mini-shortcuts/12345678-1234-1234-1234-123456789012.webp'), 'wxfile://icon');
    for (const path of ['/storage/settings/private.webp', '/storage/photos/originals/photo.webp', '/storage/settings/mini-shortcuts/../private.webp'])
        assert.equal(await localPreviewImage(origin + path), null);
    assert.equal(urls.length, 1);
});
