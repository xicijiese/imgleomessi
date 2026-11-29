import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

function setup(){
 let definition,token='local';const writes=[],nav=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../components/correction/index.ts',import.meta.url),'utf8'),
 {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Component:value=>definition=value,wx:{getStorageSync:()=>token,navigateTo:value=>nav.push(value)},require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{submitCorrection:(...args)=>{
  let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});writes.push({args,resolve,reject});return promise;
 }}});
 const c={...definition.methods,data:structuredClone(definition.data),properties:{photoId:'photo'},setData(patch){Object.assign(this.data,patch);}};
 return {c,writes,nav,token:value=>token=value};
}
const event=value=>({currentTarget:{dataset:{value}}});

test('游客纠错进入登录，已登录用户就地下拉选择字段，取消不发送',()=>{
 const e=setup();e.token('');e.c.open();assert.equal(e.nav[0].url,'/pages/login/index');assert.equal(e.c.data.visible,false);
 e.token('local');e.c.open();e.c.toggle();assert.equal(e.c.data.expanded,true);e.c.select(event('source'));
 assert.equal(e.c.data.selected.value,'source');assert.equal(e.c.data.expanded,false);e.c.close();assert.equal(e.writes.length,0);
});

test('空说明不提交，结果未知保留原文和同一标识，重复点击只发送一次',async()=>{
 const e=setup();e.c.open();await e.c.submit();assert.equal(e.writes.length,0);
 e.c.input({detail:{value:'可核实的纠错说明'}});const first=e.c.submit();await e.c.submit();assert.equal(e.writes.length,1);
 const key=e.writes[0].args[1].request_id;e.c.close();assert.equal(e.c.data.visible,true);
 e.writes[0].reject(new Error('结果未确认'));await first;assert.equal(e.c.data.content,'可核实的纠错说明');
 const retry=e.c.submit();assert.equal(e.writes[1].args[1].request_id,key);e.writes[1].resolve('pending');await retry;
 assert.equal(e.c.data.content,'');assert.match(e.c.data.result,/等待审核/);assert.equal(e.c.data.busy,false);
});

test('离页及切换账号丢弃迟到结果，不把旧草稿带给新账号',async()=>{
 const e=setup();e.c.open();e.c.input({detail:{value:'旧账号说明'}});const first=e.c.submit();e.c.reset();e.writes[0].resolve('pending');await first;
 assert.equal(e.c.data.result,'');assert.equal(e.c.data.content,'');assert.equal(e.c.data.visible,false);
 e.c.open();e.c.input({detail:{value:'私人草稿'}});e.token('second');e.c.open();assert.equal(e.c.data.content,'');
});
