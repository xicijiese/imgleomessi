import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){
 let page,token='local';const reads=[],nav=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/contributions/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Page:value=>page=value,wx:{getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},navigateTo:v=>nav.push(v)},require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:(path,params)=>{
 let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);
 return {page,reads,nav,token:v=>token=v};
}
const batch=(ids,page=1,more=false)=>({items:ids.map(id=>({id,photo_id:id===2?null:'photo-'+id})),page,total:12,has_more:more});
const event=data=>({currentTarget:{dataset:data}});
const tick=()=>new Promise(r=>setTimeout(r,0));
test('游客不请求私密记录；不可见图片不跳转',async()=>{
 const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);assert.equal(e.page.data.guest,true);
 e.token('local');e.page.onShow();e.reads[0].resolve(batch([1,2]));await tick();
 e.page.open(event({id:2}));assert.equal(e.nav.length,0);e.page.open(event({id:1}));assert.match(e.nav[0].url,/photo-1/);
});
test('翻页失败保留原页并重试，类型及状态筛选从第一页重新读取',async()=>{
 const e=setup();let work=e.page.load();e.reads[0].resolve(batch([1],1,true));await work;
 work=e.page.load(true);e.reads[1].reject(new Error('失败'));await work;assert.equal(e.page.data.entries.length,1);
 work=e.page.load(true);assert.equal(e.reads[2].params.page,2);e.reads[2].resolve(batch([1,2],2));await work;assert.equal(e.page.data.entries.length,2);
 e.page.tab(event({type:'correction'}));assert.equal(e.reads[3].params.type,'correction');assert.equal(e.reads[3].params.page,1);
 e.reads[3].resolve(batch([]));await tick();e.page.toggle();e.page.filter(event({status:'pending'}));assert.equal(e.page.data.expanded,false);assert.equal(e.reads[4].params.status,'pending');e.reads[4].resolve(batch([]));await tick();
});
test('离页和账号切换不显示旧账号迟到数据',async()=>{
 const e=setup();const work=e.page.load();e.page.stop();e.reads[0].resolve(batch([1]));await work;assert.equal(e.page.data.entries.length,0);
 e.token('second');e.page.onShow();e.reads[1].resolve(batch([2]));await tick();assert.equal(e.page.data.entries[0].id,2);
 e.token('');e.page.onShow();assert.equal(e.page.data.entries.length,0);assert.equal(e.page.data.guest,true);
});
