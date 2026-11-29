import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

function setup() {
 const calls=[], storage=new Map([['mini_token_origin','http://local'],['mini_token','test-token']]);
 const module={exports:{}};
 const wx={getStorageSync:key=>storage.get(key),request:options=>calls.push(options)};
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/interactions.ts',import.meta.url),'utf8'),
  {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
  {module,exports:module.exports,wx,require:name=>name==='./config'?{apiOrigin:()=> 'http://local'}:{RequestError:class extends Error{constructor(code,message){super(message);this.code=code;}}}});
 return {api:module.exports,calls,storage};
}
test('收藏请求提交目标状态而非翻转指令，网络失败不自动重发',async()=>{
 const e=setup();const work=e.api.setInteraction('photo-id','favorite',true);
 assert.equal(e.calls[0].method,'PUT');assert.equal(e.calls[0].data.active,true);
 e.calls[0].fail();await assert.rejects(work,/未确认/);assert.equal(e.calls.length,1);
});
test('游客不提交，旧登录迟到响应不能更新新账号',async()=>{
 const e=setup();e.storage.delete('mini_token');await assert.rejects(e.api.setInteraction('photo-id','like',true),/登录/);assert.equal(e.calls.length,0);
 e.storage.set('mini_token','old');const work=e.api.setInteraction('photo-id','like',false);
 e.storage.set('mini_token','new');e.calls[0].success({statusCode:200});await assert.rejects(work,/状态已变化/);
});
