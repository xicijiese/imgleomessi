import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){
 let page,token='local';const reads=[],nav=[],modals=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/support/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Error,Page:value=>page=value,wx:{getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},showModal:v=>modals.push(v),navigateTo:v=>nav.push(v)},require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:(path,params)=>{
 let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);
 return {page,reads,nav,modals,token:v=>token=v};
}
test('游客可读支持说明和致谢入口，不请求账号、不进行付款或网页跳转',()=>{const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);e.page.thanks();assert.equal(e.nav[0].url,'/pages/thanks/index');e.page.website();assert.match(e.modals[0].content,/img.leomessi.cn/);assert.match(e.modals[0].content,/不提供付款/);assert.equal(e.nav.length,1);});
test('支持身份按本人读取，失败仍保留说明，离页不显示旧身份',async()=>{const e=setup();let p=e.page.status();e.reads[0].resolve({is_supporter:true});await p;assert.equal(e.page.data.supporter,true);p=e.page.status();e.reads[1].reject(new Error('网络'));await p;assert.ok(e.page.data.statusError);assert.equal(e.page.data.reasons.length,6);p=e.page.status();e.page.stop();e.reads[2].resolve({is_supporter:true});await p;assert.equal(e.page.data.supporter,false);});
