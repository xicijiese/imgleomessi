import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function setup() {
    let page; const pending = [], navigation = [];
    class RequestError extends Error { constructor(code, message) { super(message); this.code = code; } }
    const request = { RequestError, getJson(path, params) {
        let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
        const entry = { path, params, resolve, reject, aborted: false }; pending.push(entry);
        return { promise, abort() { entry.aborted = true; } };
    } };
    const module = { exports: {} };
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/albums/index.ts', import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText, { Error, module, exports: module.exports, Page(options) { page = options; },
        getCurrentPages: () => [{ route: 'pages/home/index' }, { route: 'pages/gallery/index' }, page],
        wx: { hideKeyboard() {}, navigateBack: options => navigation.push(options), redirectTo: options => navigation.push(options) }, require: path => path.endsWith('/local-preview-image') ? { localPreviewImage: async () => null } : request });
    page.setData = values => Object.assign(page.data, values);
    return { page, pending, navigation, RequestError };
}
const payload = (slugs, number = 1, more = true) => ({ schema_version: 1, filters: { q: '', categories: {}, sort: 'default' },
    groups: [{ slug: 'scene', name: '场景', children: [{ id: 2, name: '训练' }] }], sorts: [{ value: 'default', label: '默认排序' }],
    albums: { data: slugs.map(slug => ({ slug, title: slug, count: 2, image_url: null })), total: 20, page: number, has_more: more, next_page: more ? number + 1 : null } });
const flush = () => new Promise(resolve => setTimeout(resolve, 0));

test('相册分页保留已提交条件，失败不丢已有内容，重试同一页并去重', async () => {
    const { page, pending } = setup(); page.data.appliedQuery = '训练'; page.data.categories = { scene: 2 };
    let load = page.load(); assert.equal(pending[0].params['categories[scene]'], 2); pending[0].resolve(payload(['a'])); await load;
    page.data.query = '尚未提交'; load = page.load(true); assert.equal(pending[1].params.q, '训练'); pending[1].reject(new Error('网络失败')); await load;
    assert.equal(page.data.items[0].slug, 'a'); assert.ok(page.data.moreError);
    load = page.load(true); assert.equal(pending[2].params.page, 2); pending[2].resolve(payload(['a', 'b'], 2, false)); await load;
    assert.deepEqual(Array.from(page.data.items, item => item.slug), ['a', 'b']);
});
test('筛选草稿取消不应用，快速切换丢弃旧响应，空结果可清空条件', async () => {
    const { page, pending } = setup(); page.data.categories = { scene: 2 }; page.data.response = payload([]);
    page.openFilters(); page.resetFilters(); page.closeFilters(); assert.equal(page.data.categories.scene, 2); assert.equal(pending.length, 0);
    let old = page.load(); page.data.appliedQuery = '新词'; const latest = page.load();
    pending[1].resolve(payload(['new'])); await latest; pending[0].resolve(payload(['old'])); await old;
    assert.equal(page.data.items[0].slug, 'new'); assert.equal(pending[0].aborted, true);
    page.clear(); assert.equal(pending[2].params.q, ''); assert.equal(pending[2].params['categories[scene]'], undefined);
    const empty = payload([], 1, false); empty.albums.total = 0; pending[2].resolve(empty); await flush();
    assert.equal(page.data.response.albums.total, 0); assert.equal(page.data.items.length, 0);
});
test('离页取消请求，返回不重置已加载结果，版本异常不显示假数据', async () => {
    const { page, pending } = setup(); const load = page.load(); page.onHide(); pending[0].resolve(payload(['late'])); await load;
    assert.equal(page.data.response, null); assert.equal(pending[0].aborted, true);
    const invalid = page.load(); pending[1].resolve({ ...payload([]), schema_version: 99 }); await invalid; assert.ok(page.data.error);
    page.data.response = payload(['keep']); page.onShow(); assert.equal(pending.length, 2);
});
test('从图库进入相册后切回图库复用原页面，不重复创建图库', () => {
    const { page, navigation } = setup();
    page.navigate({ currentTarget: { dataset: { page: 'M02' } } });
    assert.equal(navigation[0].delta, 1); assert.equal(navigation[0].url, undefined);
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
    const first = payload(['a']); first.filters.sort = 'published_asc'; pending[0].resolve(first); await load;
    const next = page.load(true); assert.equal(pending[1].params.sort, 'published_asc'); pending[1].resolve(payload(['b'], 2, false)); await next;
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
    response.sorts = [{ value:'published_desc',label:'最新发布' }, { value:'published_asc',label:'选定排序' }];
    page.data.response = response; if (page.data.sorts) page.data.sorts = response.sorts;
    page.setData({ dropdownOpen:true, dropdownKind:'sort', dropdownOptions:response.sorts.map(item=>({name:item.label})) });
    page.dropdownChange({detail:{index:1}});
    assert.equal(page.data.dropdownOpen,false); assert.equal(pending[0].params.sort,'published_asc');
    pending[0].resolve(payload(['b'],1,false)); await new Promise(resolve=>setTimeout(resolve,0));
});
