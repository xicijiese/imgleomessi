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
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/topics/index.ts', import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText, { Error, module, exports: module.exports, Page(options) { page = options; },
        getCurrentPages: () => [{ route: 'pages/home/index' }, { route: 'pages/gallery/index' }, page],
        wx: { hideKeyboard() {}, navigateBack: options => navigation.push(options), redirectTo: options => navigation.push(options) }, require: path => path.endsWith('/local-preview-image') ? { localPreviewImage: async () => null } : request });
    page.setData = values => Object.assign(page.data, values);
    return { page, pending, navigation, RequestError };
}
const payload = (ids, page=1, more=true) => ({schema_version:1,q:'',topics:{data:ids.map(slug=>({slug,title:slug,description:'',image_url:null})),total:12,page,has_more:more,next_page:more?page+1:null}});
test('专题按稳定标识去重，更多失败保留内容并重试原页',async()=>{
 const {page,pending}=setup();let load=page.load();pending[0].resolve(payload(['a']));await load;
 page.data.query='未提交';load=page.load(true);assert.equal(pending[1].params.q,'');pending[1].reject(new Error('断网'));await load;assert.equal(page.data.items[0].slug,'a');
 load=page.load(true);assert.equal(pending[2].params.page,2);pending[2].resolve(payload(['a','b'],2,false));await load;assert.deepEqual(Array.from(page.data.items,x=>x.slug),['a','b']);
});
test('专题搜索重置分页、丢弃旧响应，空结果可清空恢复',async()=>{
 const {page,pending}=setup();const old=page.load();page.data.query=' 新词 ';page.search();assert.equal(pending[1].params.q,'新词');assert.equal(pending[1].params.page,1);
 const empty=payload([],1,false);empty.topics.total=0;pending[1].resolve(empty);await new Promise(r=>setTimeout(r,0));pending[0].resolve(payload(['old']));await old;assert.equal(page.data.items.length,0);
 page.clear();assert.equal(pending[2].params.q,'');pending[2].resolve(payload(['restored']));await new Promise(r=>setTimeout(r,0));assert.equal(page.data.items[0].slug,'restored');
});
test('离页取消请求，迟到响应不恢复页面，版本异常不显示假内容',async()=>{
 const {page,pending}=setup();let load=page.load();page.onHide();pending[0].resolve(payload(['late']));await load;assert.equal(page.data.response,null);assert.equal(pending[0].aborted,true);
 load=page.load();pending[1].resolve({...payload([]),schema_version:99});await load;assert.ok(page.data.error);assert.equal(page.data.items.length,0);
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
