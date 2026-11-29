import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function setup() {
 const storage = new Map([['mini_token','old-token'],['mini_token_origin','http://old']]), calls=[];
 let origin='http://old'; const modules={};
 const wx={getStorageSync:key=>storage.get(key),removeStorageSync:key=>storage.delete(key),
  request(options){const item={options,aborted:false};calls.push(item);return {abort(){item.aborted=true;options.fail();}};}};
 function load(name){
  if(name==='./config')return {apiOrigin:()=>origin};
  if(modules[name])return modules[name];
  const module={exports:{}};
  vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/'+name.slice(2)+'.ts',import.meta.url),'utf8'),
   {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
   {module,exports:module.exports,require:load,wx,Error,Date,setTimeout,clearTimeout});
  return modules[name]=module.exports;
 }
 return {api:load('./account'),storage,calls,changeOrigin:value=>origin=value};
}

test('敏感写操作携带同环境令牌，成功退出只清当前凭据并保留外观',async()=>{
 const e=setup();e.storage.set('mini_theme','light');const request=e.api.accountRequest('logout');
 assert.equal(e.calls[0].options.header.Authorization,'Bearer old-token');assert.equal(e.calls[0].options.method,'POST');
 e.calls[0].options.success({statusCode:204,data:''});await request.promise;
 assert.equal(e.storage.has('mini_token'),false);assert.equal(e.storage.get('mini_theme'),'light');
});

test('密码写入或退出网络失败不自动重发，不误报已退出',async()=>{
 const e=setup();const request=e.api.accountRequest('password',{password:'temporary'});
 e.calls[0].options.fail();await assert.rejects(request.promise,/未确认/);
 assert.equal(e.calls.length,1);assert.equal(e.storage.get('mini_token'),'old-token');
});

test('重新验证微信不会清登录状态，不在设备保存身份挑战',async()=>{
 const e=setup();const request=e.api.accountRequest('verify',{code:'temporary-code',purpose:'password'});
 e.calls[0].options.success({statusCode:200,data:{data:{challenge:'a'.repeat(64)}}});
 assert.equal((await request.promise).challenge.length,64);assert.equal(e.storage.size,2);
 assert.equal(e.storage.get('mini_token'),'old-token');
});

test('不把意外200响应当作改密成功，不清设备令牌',async()=>{
 const e=setup();const request=e.api.accountRequest('password');
 e.calls[0].options.success({statusCode:200,data:{data:{unexpected:true}}});
 await assert.rejects(request.promise,/未确认/);assert.equal(e.storage.get('mini_token'),'old-token');
});

test('迟到退出响应不能清除刚登录取得的新令牌',async()=>{
 const e=setup();const request=e.api.accountRequest('logout');e.storage.set('mini_token','new-token');
 e.calls[0].options.success({statusCode:204});await request.promise;
 assert.equal(e.storage.get('mini_token'),'new-token');
});

test('连接环境变化丢弃写响应，不向新环境重发或清新凭据',async()=>{
 const e=setup();const request=e.api.accountRequest('unlink');e.changeOrigin('http://new');
 e.calls[0].options.success({statusCode:204});await assert.rejects(request.promise,/环境/);
 assert.equal(e.calls.length,1);assert.equal(e.storage.get('mini_token'),'old-token');
});

test('缺失或不同环境令牌不发敏感请求，取消后不采纳迟到结果',async()=>{
 const e=setup();e.changeOrigin('http://new');await assert.rejects(e.api.accountRequest('password').promise,/登录/);assert.equal(e.calls.length,0);
 e.changeOrigin('http://old');const request=e.api.accountRequest('verify');request.abort();
 await assert.rejects(request.promise,/取消/);e.calls[0].options.success({statusCode:200,data:{data:{challenge:'late'}}});
 assert.equal(e.storage.get('mini_token'),'old-token');
});
