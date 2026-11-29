import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function compile(file, bindings) {
    const module = { exports: {} };
    const code = ts.transpileModule(readFileSync(new URL(file, import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText;
    vm.runInNewContext(code, { module, exports: module.exports, Error, ...bindings });
    return module.exports;
}
function setup() {
    let page;
    const pending = [], storage = new Map();
    class RequestError extends Error { constructor(code, message) { super(message); this.code = code; } }
    const request = { RequestError, getJson(path, params) {
        let resolve, reject;
        const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
        const call = { path, params, resolve, reject, aborted: false }; pending.push(call);
        return { promise, abort() { call.aborted = true; } };
    } };
    const wx = { getStorageSync: key => storage.get(key), setStorageSync: (key, value) => storage.set(key, value),
        removeStorageSync: key => storage.delete(key), hideKeyboard() {}, showToast() {},
        getMenuButtonBoundingClientRect: () => ({ top: 28, height: 32, left: 280 }),
        getWindowInfo: () => ({ statusBarHeight: 24, windowWidth: 390 }),
        setNavigationBarColor() {}, setBackgroundColor() {} };
    compile('../pages/gallery/index.ts', { Page(options) { page = options; }, wx,
        require(path) { return path.endsWith('/home') ? compile('../utils/home.ts', {}) : path.endsWith('/local-preview-image') ? { localPreviewImage: async () => null } : request; } });
    page.setData = values => { for (const [key, value] of Object.entries(values)) {
        const parts = key.replace(/\[(\d+)\]/g, '.$1').split('.');
        const last = parts.pop(); let target = page.data;
        for (const part of parts) target = target[part];
        target[last] = value;
    } };
    return { page, pending, storage, RequestError };
}
const photo = id => ({ id, title: id, image_url: null, width: 600, height: 400 });
const payload = (ids, page = 1, more = true) => ({ schema_version: 1,
    filters: { q: '', sort: 'published_desc', categories: {}, date_from: null, date_to: null },
    groups: [{ id: 1, slug: 'scene', name: '场景', children: [{ id: 2, name: '训练' }] }],
    sorts: [{ value: 'published_desc', label: '最新发布' }],
    photos: { data: ids.map(photo), page, total: 30, has_more: more, next_page: more ? page + 1 : null } });

test('图库分页保留搜索筛选，失败不丢照片，重试原页并去重', async () => {
    const { page, pending } = setup();
    page.data.query = page.data.appliedQuery = '训练'; page.data.categories = { scene: 2 };
    const first = page.load();
    assert.equal(pending[0].params.q, '训练'); assert.equal(pending[0].params['categories[scene]'], 2);
    pending[0].resolve({ ...payload(['a']), filters: { q: '训练', sort: 'published_desc', categories: { scene: 2 } } }); await first;
    const next = page.load(true); assert.equal(pending[1].params.page, 2);
    pending[1].reject(new Error('offline')); await next;
    assert.equal(page.data.items[0].id, 'a'); assert.ok(page.data.moreError);
    page.retryMore(); assert.equal(pending[2].params.page, 2);
    pending[2].resolve(payload(['a', 'b'], 2, false)); await new Promise(resolve => setTimeout(resolve, 0));
    assert.deepEqual(Array.from(page.data.items, item => item.id), ['a', 'b']);
    assert.equal(page.data.response.photos.has_more, false);
});

test('快速换词只接受最后响应，离页取消且迟到响应不恢复页面', async () => {
    const { page, pending } = setup();
    page.data.query = page.data.appliedQuery = '旧词'; const old = page.load();
    page.data.query = page.data.appliedQuery = '新词'; const latest = page.load();
    pending[1].resolve(payload(['new'])); await latest;
    pending[0].resolve(payload(['old'])); await old;
    assert.equal(page.data.items[0].id, 'new'); assert.equal(pending[0].aborted, true);
    const hidden = page.load(); page.onHide(); pending[2].resolve(payload(['late'])); await hidden;
    assert.equal(pending[2].aborted, true); assert.equal(page.data.items.length, 0); assert.equal(page.data.response, null);
});

test('筛选草稿取消不应用，日期倒置不发请求，重置后可重新应用', () => {
    const { page, pending } = setup();
    page.data.groups = payload([]).groups; page.data.categories = { scene: 2 };
    page.openFilters(); page.resetFilters(); page.closeFilters();
    assert.equal(page.data.categories.scene, 2); assert.equal(pending.length, 0);
    page.openFilters(); page.data.draftFrom = '2023-01-01'; page.data.draftTo = '2022-01-01'; page.applyFilters();
    assert.ok(page.data.filterError); assert.equal(pending.length, 0);
    page.resetFilters(); page.applyFilters(); assert.equal(pending.length, 1);
    assert.equal(pending[0].params['categories[scene]'], undefined);
});

test('搜索记录去重最多八条并可清理', () => {
    const { page, pending, storage } = setup();
    page.onLoad({}); page.data.history = ['训练', ...Array.from({ length: 8 }, (_, i) => '词'+i)];
    page.data.query = ' 训练 '; page.submitSearch();
    assert.equal(page.data.history.length, 8); assert.equal(page.data.history[0], '训练');
    assert.equal(storage.get('mini_gallery_history')[0], '训练'); assert.equal(pending[0].params.q, '训练');
    page.clearHistory(); assert.equal(page.data.history.length, 0); assert.equal(storage.has('mini_gallery_history'), false);
});

test('图库空结果保持零张，版本不支持时显示错误而非假数据', async () => {
    const { page, pending } = setup(); const empty = page.load();
    const value = payload([], 1, false); value.photos.total = 0;
    pending[0].resolve(value); await empty; assert.equal(page.data.items.length, 0); assert.equal(page.data.response.photos.total, 0);
    const invalid = page.load(); pending[1].resolve({ ...value, schema_version: 99 }); await invalid;
    assert.equal(page.data.error, '请更新小程序后重试。'); assert.equal(page.data.response, null);
});

test('尚未提交的新关键词不会混入旧结果的分页请求，首页编码关键词正确读取', async () => {
    const { page, pending } = setup();
    page.onLoad({ q: encodeURIComponent('训练') });
    assert.equal(page.data.query, '训练');
    const first = page.load();
    pending[0].resolve({ ...payload(['a']), filters: { ...payload([]).filters, q: '训练' } }); await first;
    page.input({ detail: { value: '世界杯' } });
    const more = page.load(true);
    assert.equal(pending[1].params.q, '训练');
    pending[1].resolve({ ...payload(['b'], 2), filters: { ...payload([]).filters, q: '训练' } }); await more;
    assert.equal(page.data.query, '世界杯');
    page.submitSearch();
    assert.equal(pending[2].params.q, '世界杯');
    assert.equal(page.data.items.length, 0);
});

test('发布配置变化时保留旧内容，重新加载从第一页使用新版本', async () => {
    const { page, pending, RequestError } = setup();
    let load = page.load(); const initial = { ...payload(['a']), config_version: 2 }; pending[0].resolve(initial); await load;
    load = page.load(true); assert.equal(pending[1].params.config_version, 2);
    pending[1].reject(new RequestError('409', '配置已更新')); await load;
    assert.equal(page.data.items.length, 1); assert.equal(page.data.reloadRequired, true);
    page.retryMore(); assert.equal(pending[2].params.page, 1); assert.equal(pending[2].params.config_version, undefined);
    pending[2].resolve({ ...payload(['b'], 1, false), config_version: 3 }); await new Promise(resolve => setTimeout(resolve, 0));
    assert.equal(page.data.response.config_version, 3); assert.equal(page.data.items.length, 1); assert.equal(page.data.reloadRequired, false);
});

test('首次使用后台默认排序，后续请求保留当前排序', async () => {
    const { page, pending } = setup(); const load = page.load(); assert.equal(pending[0].params.sort, '');
    const first = payload(['a']); first.filters.sort = 'event_asc'; pending[0].resolve(first); await load;
    const next = page.load(true); assert.equal(pending[1].params.sort, 'event_asc'); pending[1].resolve(payload(['b'], 2, false)); await next;
});

test('推荐发布版本变化后不能混合旧置顶顺序的下一页', async () => {
    const { page, pending, RequestError } = setup(); let load = page.load();
    pending[0].resolve({ ...payload(['a']), config_version: 1, recommendation_version: 4 }); await load;
    load = page.load(true); assert.equal(pending[1].params.recommendation_version, 4);
    pending[1].reject(new RequestError('409', '推荐已更新')); await load;
    assert.equal(page.data.items.length, 1); assert.equal(page.data.reloadRequired, true);
    page.retryMore(); assert.equal(pending[2].params.page, 1); assert.equal(pending[2].params.recommendation_version, undefined);
    pending[2].resolve({ ...payload(['b'], 1, false), config_version: 1, recommendation_version: 5 }); await new Promise(r => setTimeout(r, 0));
    assert.equal(page.data.response.recommendation_version, 5);
});

test('下拉选择只更改筛选草稿，关闭不提交，重新打开恢复当前已应用条件', () => {
    const { page } = setup();
    const response = payload(['a']); page.data.response = response; page.data.categories = { scene: 2 };
    if (page.data.groups) page.data.groups = response.groups;
    page.openFilters();
    page.setData({ dropdownOpen: true, dropdownKind: 'filter', dropdownField: 0, dropdownOptions: [{name:'全部场景'},{name:'训练'}] });
    page.dropdownChange({ detail: { index: 0 } });
    const draft = page.data.draftCategories ?? page.data.draft;
    assert.equal(draft.scene, undefined); assert.equal(page.data.categories.scene, 2); assert.equal(page.data.dropdownOpen, false);
    page.closeFilters(); page.openFilters();
    const restored = page.data.draftCategories ?? page.data.draft;
    assert.equal(restored.scene, 2);
});

test('排序下拉选中后按对应排序重新读取，不触发底部选择器', async () => {
    const { page, pending } = setup(); const response = payload(['a']);
    response.sorts = [{ value:'published_desc',label:'最新发布' }, { value:'event_asc',label:'选定排序' }];
    page.data.response = response; if (page.data.sorts) page.data.sorts = response.sorts;
    page.setData({ dropdownOpen:true, dropdownKind:'sort', dropdownOptions:response.sorts.map(item=>({name:item.label})) });
    page.dropdownChange({detail:{index:1}});
    assert.equal(page.data.dropdownOpen,false); assert.equal(pending[0].params.sort,'event_asc');
    pending[0].resolve(payload(['b'],1,false)); await new Promise(resolve=>setTimeout(resolve,0));
});
