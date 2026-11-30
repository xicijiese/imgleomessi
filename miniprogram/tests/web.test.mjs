import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';
function setup(){
 let page;const requests=[];const module={exports:{}};
 const code=ts.transpileModule(readFileSync(new URL('../pages/web/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS}}).outputText;
 vm.runInNewContext(code,{module,exports:module.exports,Page:value=>page=value,require:()=>({getJson(){let resolve;const promise=new Promise(yes=>resolve=yes);requests.push({resolve});return{promise,abort(){}};}})});
 page.setData=patch=>Object.assign(page.data,patch);return{page,requests};
}
test('仅打开当前公开配置中的HTTPS网页，参数不能任意指定其他网址',async()=>{
 const e=setup();e.page._url='https://example.com/approved?a=1';let work=e.page.load();e.requests[0].resolve({shortcuts:[{target:{page:'WEB',url:e.page._url}}],banners:[]});await work;
 assert.equal(e.page.data.src,e.page._url);
 e.page._url='https://other.invalid/';work=e.page.load();e.requests[1].resolve({shortcuts:[{target:{page:'WEB',url:'https://example.com/approved?a=1'}}],banners:[]});await work;assert.equal(e.page.data.src,'');assert.ok(e.page.data.error);
});
test('离开或重新读取后，旧配置响应不能再次打开旧网页',async()=>{
 const e=setup();e.page._url='https://example.com/approved';const old=e.page.load();const current=e.page.load();e.requests[1].resolve({shortcuts:[],banners:[]});await current;
 e.requests[0].resolve({shortcuts:[{target:{page:'WEB',url:e.page._url}}],banners:[]});await old;assert.equal(e.page.data.src,'');
 const last=e.page.load();e.page.onUnload();e.requests[2].resolve({shortcuts:[{target:{page:'WEB',url:e.page._url}}],banners:[]});await last;assert.equal(e.page.data.src,'');
});
