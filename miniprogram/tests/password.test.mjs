import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function setup() {
 let page;const calls=[],logins=[],storage=new Map([['mini_token','token'],['mini_token_origin','http://local']]),modules={};
 const wx={getStorageSync:key=>storage.get(key),removeStorageSync:key=>storage.delete(key),login:options=>logins.push(options),
  request(options){calls.push(options);return{abort(){options.fail();}};},redirectTo(){},navigateBack(){}};
 function load(name){
  name=name.replace('../../utils/','./');
  if(name==='./config')return {apiOrigin:()=> 'http://local'};
  if(modules[name])return modules[name];
  const module={exports:{}};
  vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/'+name.slice(2)+'.ts',import.meta.url),'utf8'),
   {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,{module,exports:module.exports,require:load,wx,Date,Error,setTimeout,clearTimeout});
  return modules[name]=module.exports;
 }
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/password/index.ts',import.meta.url),'utf8'),
  {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
  {exports:{},require:load,wx,Date,Error,Page:value=>page=value,getCurrentPages:()=>[]});
 page.data=structuredClone(page.data);page.setData=value=>Object.assign(page.data,value);page.data.ready=true;page.data.loading=false;
 return {page,calls,logins,storage};
}
const tick=()=>new Promise(resolve=>setTimeout(resolve,0));

test('改密验证微信后一次提交，成功清空密码与设备令牌并展示重新登录',async()=>{
 const e=setup();const verify=e.page.verify();e.logins[0].success({code:'temporary-code'});await tick();
 e.calls[0].success({statusCode:200,data:{data:{challenge:'a'.repeat(64),expires_in:300}}});await verify;
 Object.assign(e.page.data,{password:'new-password',confirmation:'new-password',confirmed:true});
 const submit=e.page.submit();await e.page.submit();assert.equal(e.calls.length,2);
 assert.equal(e.calls[1].data.mode,'reset');assert.equal('current_password' in e.calls[1].data,false);
 e.calls[1].success({statusCode:204});await submit;
 assert.equal(e.page.data.completed,true);assert.equal(e.page.data.password,'');assert.equal(e.storage.has('mini_token'),false);
});

test('无需原密码仍要求近期微信和确认，超长新密码不发请求',async()=>{
 const e=setup();
 Object.assign(e.page.data,{password:'中'.repeat(25),confirmation:'中'.repeat(25),confirmed:true});await e.page.submit();
 assert.match(e.page.data.error,/72/);assert.equal(e.calls.length,0);
 Object.assign(e.page.data,{password:'new-password',confirmation:'new-password'});await e.page.submit();
 assert.match(e.page.data.error,/微信/);assert.equal(e.calls.length,0);
});

test('离页清密码与微信挑战，迟到验证不恢复敏感状态',async()=>{
 const e=setup();Object.assign(e.page.data,{password:'secret',confirmation:'secret'});
 const work=e.page.verify();e.logins[0].success({code:'temporary'});await tick();e.page.onHide();
 e.calls[0].success({statusCode:200,data:{data:{challenge:'a'.repeat(64),expires_in:300}}});await work;
 assert.equal(e.page.data.password,'');assert.equal(e.page.data.verified,false);assert.equal(e.page._challenge,'');
});

test('提交失败消耗本地挑战并清敏感输入，不自动重发，也不显示成功',async()=>{
 const e=setup();Object.assign(e.page.data,{password:'new-password',confirmation:'new-password',confirmed:true});
 e.page._challenge='a'.repeat(64);e.page._expires=Date.now()+300000;
 const work=e.page.submit();e.calls[0].fail();await work;
 assert.equal(e.page.data.completed,false);assert.equal(e.page.data.password,'');assert.equal(e.page._challenge,'');assert.equal(e.calls.length,1);
 assert.match(e.page.data.error,/未确认/);assert.equal(e.storage.get('mini_token'),'token');
});

test('安全信息读取失败不能提交，已有账号无密码时进入安全重设流程',async()=>{
 const e=setup();const load=e.page.load();e.calls[0].success({statusCode:401,data:{}});await load;
 assert.equal(e.page.data.ready,false);await e.page.submit();assert.equal(e.calls.length,1);
 const ready=e.page.load();e.calls[1].success({statusCode:200,data:{data:{has_password:false}}});await ready;
 assert.equal(e.page.data.ready,true);
});
