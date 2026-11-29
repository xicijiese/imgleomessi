import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){
 let page,token='local';const reads=[],nav=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/reports/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Page:value=>page=value,wx:{getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},navigateTo:v=>nav.push(v)},require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:(path,params)=>{
 let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);
 return {page,reads,nav,token:v=>token=v};
}
const batch=(ids,page=1,more=false)=>({items:ids.map(id=>({id,photo_id:id===2?null:'photo-'+id})),page,total:12,has_more:more});
const event=data=>({currentTarget:{dataset:data}});
const tick=()=>new Promise(r=>setTimeout(r,0));
test('举报分页失败重试、筛选从首批读取、账号失效清记录',async()=>{
 const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);e.token('local');
 let work=e.page.load();e.reads[0].resolve(batch([1],1,true));await work;
 work=e.page.load(true);e.reads[1].reject(new Error('失败'));await work;assert.equal(e.page.data.entries.length,1);
 work=e.page.load(true);assert.equal(e.reads[2].params.page,2);e.reads[2].resolve(batch([2],2));await work;
 e.page.toggle();e.page.filter(event({status:'resolved'}));assert.equal(e.page.data.expanded,false);assert.equal(e.reads[3].params.status,'resolved');assert.equal(e.reads[3].params.page,1);e.reads[3].resolve(batch([]));await tick();
 e.token('');e.page.onShow();assert.equal(e.page.data.entries.length,0);
});
test('离页后不采纳旧举报记录，重新进入按当前账号读取',async()=>{
 const e=setup();const work=e.page.load();e.page.stop();e.reads[0].resolve(batch([1]));await work;assert.equal(e.page.data.entries.length,0);
 e.token('second');e.page.onShow();e.reads[1].resolve(batch([2]));await tick();assert.equal(e.page.data.entries[0].id,2);
});
