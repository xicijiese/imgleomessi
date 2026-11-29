import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

for (const route of ['profile', 'me']) {
 function setup() {
  let page,resolve; const calls=[],patches=[];
  const promise=new Promise(r=>resolve=r);
  vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/'+route+'/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
   {exports:{},Page:p=>page=p,require:()=>({readQaImage:src=>{calls.push(src);return promise;}})});
  page.owner=()=> 'owner';page._owner='owner';
  page.setData=p=>patches.push(p);
  const source='http://192.168.110.7:8018/storage/avatars/7/new.png';
  if(route==='profile')page.data.profile={avatar:source};else page.data.center={user:{avatar:source}};
  return {page,resolve,calls,patches,source};
 }
 test(route+'头像HTTP加载失败后使用内部展示缓存，不直接放弃新头像',async()=>{
  const e=setup(),work=e.page.avatarError({currentTarget:{dataset:{src:e.source}}});
  e.resolve('wxfile://private/avatar.png');await work;
  assert.deepEqual(e.calls,[e.source]);
  assert.equal(e.patches.at(-1)[route==='profile'?'profile.avatar':'center.user.avatar'],'wxfile://private/avatar.png');
  assert.equal(e.patches.at(-1).avatarFailed,false);
 });
 test(route+'迟到头像读取不能覆盖已换新头像或已离开页面',async()=>{
  const e=setup(),work=e.page.avatarError({currentTarget:{dataset:{src:e.source}}});
  e.page._active=false;e.resolve('wxfile://private/old.png');await work;assert.equal(e.patches.length,0);
 });
}
