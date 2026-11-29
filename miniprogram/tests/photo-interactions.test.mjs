import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

function setup() {
 let page, token='first'; const reads=[], writes=[];
 const pending=()=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});return {promise,resolve,reject,abort(){}};};
 const wx={getStorageSync:()=>token,showToast(){},navigateTo(){}};
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/photo/index.ts',import.meta.url),'utf8'),
  {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
  {exports:{},Page:value=>page=value,wx,require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:
   name.endsWith('/interactions')?{hasAccount:()=>!!token,setInteraction:(...args)=>{const r=pending();writes.push({...r,args});return r.promise;}}:
   name.endsWith('/request')?{getJson:()=>{const r=pending();reads.push(r);return r;},RequestError:class extends Error{}}:{}});
 page.data=structuredClone(page.data);page.setData=patch=>Object.assign(page.data,patch);page._id='photo-id';
 return {page,reads,writes,token:value=>token=value};
}
const tick=()=>new Promise(resolve=>setTimeout(resolve,0));
const click={currentTarget:{dataset:{kind:'favorite'}}};

test('切换账号后丢弃上一账号迟到的收藏点赞状态',async()=>{
 const e=setup();const work=e.page.loadInteraction();e.token('second');
 e.reads[0].resolve({favorite:true,like:true});await work;
 assert.equal(e.page.data.interactionReady,false);assert.equal(e.page.data.favorite,false);
});

test('已读取后切换账号，必须重新核对新账号再决定收藏目标',async()=>{
 const e=setup();const read=e.page.loadInteraction();e.reads[0].resolve({favorite:true,like:false});await read;
 e.token('second');const work=e.page.interact(click);await tick();
 assert.equal(e.writes.length,0);assert.equal(e.reads.length,2);
 e.reads[1].resolve({favorite:false,like:false});await tick();
 assert.equal(e.writes[0].args[2],true);e.writes[0].resolve();await work;
 assert.equal(e.page.data.favorite,true);
});

test('正在写入时重复点击只提交一次，离页后不采纳迟到写结果',async()=>{
 const e=setup();const read=e.page.loadInteraction();e.reads[0].resolve({favorite:false,like:false});await read;
 const work=e.page.interact(click);await e.page.interact(click);assert.equal(e.writes.length,1);
 e.page.onHide();e.writes[0].resolve();await work;assert.equal(e.page.data.favorite,false);
});
