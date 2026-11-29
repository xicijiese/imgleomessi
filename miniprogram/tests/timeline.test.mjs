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
    vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/timeline/index.ts', import.meta.url), 'utf8'), {
        compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
    }).outputText, { Error, module, exports: module.exports, Page(options) { page = options; },
        getCurrentPages: () => [{ route: 'pages/home/index' }, { route: 'pages/gallery/index' }, page],
        wx: { pageScrollTo() {}, hideKeyboard() {}, navigateTo: options => navigation.push(options), navigateBack: options => navigation.push(options), redirectTo: options => navigation.push(options) }, require: path => path.endsWith('/local-preview-image') ? { localPreviewImage: async () => null } : request });
    page.setData = values => Object.assign(page.data, values);
    return { page, pending, navigation, RequestError };
}
const payload = (ids, page = 1, more = true) => ({schema_version:1,year:2022,month:null,years:[{year:2022,count:30},{year:2021,count:2}],months:[{month:12,label:'12月'}],filters:{q:'',sort:'event_desc'},sorts:[{value:'event_desc',label:'事件日期新到旧'},{value:'event_asc',label:'事件日期旧到新'}],albums:[],photos:{data:ids.map(id=>({id,title:id,date:'2022年',image_url:null})),total:30,page,has_more:more,next_page:more?page+1:null}});
test('时间线更多失败保留内容，重试原页并按图片标识去重',async()=>{
 const {page,pending}=setup();let load=page.load();pending[0].resolve(payload(['a']));await load;
 page.data.query='未提交';load=page.load(true);assert.equal(pending[1].params.q,'');assert.equal(pending[1].params.year,2022);pending[1].reject(new Error('断网'));await load;assert.equal(page.data.items.length,1);
 load=page.load(true);assert.equal(pending[2].params.page,2);pending[2].resolve(payload(['a','b'],2,false));await load;assert.deepEqual(Array.from(page.data.items,x=>x.id),['a','b']);
});
test('搜索与月份切换从首批开始，旧响应不污染新时段',async()=>{
 const {page,pending}=setup();const old=page.load();page.data.query=' 冠军 ';page.search();assert.equal(pending[1].params.q,'冠军');assert.equal(pending[1].params.page,1);
 pending[1].resolve(payload(['new']));await new Promise(r=>setTimeout(r,0));pending[0].resolve(payload(['old']));await old;assert.equal(page.data.items[0].id,'new');
 page.monthChange({currentTarget:{dataset:{month:12}}});assert.equal(pending[2].params.month,12);assert.equal(pending[2].params.page,1);pending[2].resolve({...payload([]),month:12});await new Promise(r=>setTimeout(r,0));
 page.clear();assert.equal(pending[3].params.q,'');assert.equal(pending[3].params.month,12);pending[3].resolve({...payload([]),month:12});await new Promise(r=>setTimeout(r,0));
});
test('返回已加载时间线不重置年份搜索与列表，离页请求丢弃',async()=>{
 const {page,pending}=setup();let load=page.load();pending[0].resolve(payload(['kept']));await load;
 page.onHide();page.onShow();assert.equal(pending.length,1);assert.equal(page.data.items[0].id,'kept');
 load=page.load(true);page.onHide();pending[1].resolve(payload(['late'],2,false));await load;assert.equal(page.data.items.length,1);assert.equal(pending[1].aborted,true);
});
test('年份下拉选择重置月份，排序下拉保留当前时段',async()=>{
 const {page,pending}=setup();let load=page.load();pending[0].resolve(payload(['a']));await load;
 page.data.dropdownOpen=true;page.data.dropdownOptions=[{name:'2022年'},{name:'2021年'}];page.data.dropdownKind='year';page.data.month=12;
 page.dropdownChange({detail:{index:1}});assert.equal(pending[1].params.year,2021);assert.equal(pending[1].params.month,undefined);
 pending[1].resolve({...payload([]),year:2021});await new Promise(r=>setTimeout(r,0));page.data.dropdownOpen=true;page.data.dropdownKind='sort';page.data.dropdownOptions=[{name:'新'},{name:'旧'}];
 page.dropdownChange({detail:{index:1}});assert.equal(pending[2].params.sort,'event_asc');assert.equal(pending[2].params.year,2021);pending[2].resolve({...payload([]),year:2021});await new Promise(r=>setTimeout(r,0));
});

test('时间线首批失败可恢复，末页触底不继续请求',async()=>{
 const {page,pending}=setup();let load=page.load();pending[0].reject(new Error('临时失败'));await load;
 assert.equal(page.data.items.length,0);assert.equal(page.data.error,'临时失败');
 load=page.load();pending[1].resolve(payload(['a'],1,false));await load;assert.equal(page.data.error,'');
 page.onReachBottom();assert.equal(pending.length,2);
});
test('不同相关相册使用各自标识，返回不丢已加载图片及相册列表',async()=>{
 const {page,pending,navigation}=setup();let load=page.load();const response=payload(['a']);response.albums=[{slug:'first',title:'第一本'},{slug:'second',title:'第二本'}];
 pending[0].resolve(response);await load;
 page.openAlbum({currentTarget:{dataset:{slug:'first'}}});assert.equal(navigation[0].url,'/pages/album/index?slug=first');
 page.onHide();page.onShow();page.openAlbum({currentTarget:{dataset:{slug:'second'}}});assert.equal(navigation[1].url,'/pages/album/index?slug=second');
 assert.equal(pending.length,1);assert.equal(page.data.items[0].id,'a');assert.equal(page.data.albums.length,2);
 page.openAlbum({currentTarget:{dataset:{slug:'unlisted'}}});assert.equal(navigation.length,2);
});
