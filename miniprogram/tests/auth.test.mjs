import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';

function setup(mode = 'login') {
 const storage = new Map(), calls = [], logins = [], navigation = [], modules = {};
 let origin = 'http://127.0.0.1:8017';
 const wx = {
  getStorageSync: key => storage.get(key), setStorageSync: (key,value) => storage.set(key,value), removeStorageSync: key => storage.delete(key),
  login: options => logins.push(options),
  request(options) { const call = { options, aborted:false }; calls.push(call); return { abort() { call.aborted = true; options.fail(); } }; },
  navigateTo: value => navigation.push(value), navigateBack: value => navigation.push(value), redirectTo: value => navigation.push(value),
  showModal() {},
 };
 function load(name) {
  if (name === './config') return { apiOrigin: () => origin };
  if (modules[name]) return modules[name];
  const module = {exports:{}};
  vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/'+name.replace('./','')+'.ts', import.meta.url),'utf8'),
   {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
   {module,exports:module.exports,require:load,wx,Date,Error,setTimeout,clearTimeout,getCurrentPages:()=>[{route:'pages/home/index'},{route:'pages/login/index'},{route:'pages/bind/index'}]});
  return modules[name] = module.exports;
 }
 const page = load('./auth-page').authPage(mode);
 page.data = structuredClone(page.data);page.setData = patch => Object.assign(page.data,patch);
 page.data.agreements = [{id:1,type:'terms',content:'真实测试条款'},{id:2,type:'privacy',content:'真实测试隐私'}];
 page.data.agreed = true;
 if (mode === 'bind') page._consentIds = [1,2];
 return {page,calls,logins,storage,navigation,wx,auth:load('./auth'),changeOrigin:value=>origin=value};
}
const tick = () => new Promise(resolve=>setTimeout(resolve,0));
const reply = (call,data,statusCode=200) => call.options.success({statusCode,data:{data}});
const completion = {state:'complete_profile',challenge:'a'.repeat(64),expires_in:300};
const signed = {state:'authenticated',token_type:'Bearer',token:'test-token',expires_at:'2099-01-01T00:00:00Z',user:{id:7,name:'球迷'}};

test('已关联微信登录保存当前环境令牌，不保存密码或微信凭证',async()=>{
 const e=setup();const work=e.page.submit();e.logins[0].success({code:'test-code'});await tick();reply(e.calls[0],signed);await work;
 assert.equal(e.page.data.step,'success');assert.equal(e.storage.get('mini_token'),'test-token');
 assert.deepEqual([...e.storage.keys()].sort(),['mini_token','mini_token_origin']);assert.equal(e.page.data.password,'');
});
test('首次未关联展示补全，不在此时创建用户',async()=>{
 const e=setup();const work=e.page.submit();e.logins[0].success({code:'one'});await tick();reply(e.calls[0],completion);await work;
 assert.equal(e.page.data.step,'complete');assert.equal(e.calls.length,1);assert.equal(e.storage.size,0);
});
test('首次补全提交当前协议ID，密码成功后清空，重复点击只提交一次',async()=>{
 const e=setup();Object.assign(e.page.data,{step:'complete',name:'  我的微信昵称  ',phone:'13800138000',password:'password',confirmation:'password'});
 const work=e.page.submit();await e.page.submit();assert.equal(e.logins.length,1);
 e.logins[0].success({code:'fresh'});await tick();reply(e.calls[0],completion);await tick();
 assert.equal(e.calls[1].options.url.endsWith('/register'),true);assert.deepEqual(Array.from(e.calls[1].options.data.agreement_ids),[1,2]);
 assert.equal(e.calls[1].options.data.name,'我的微信昵称');
 reply(e.calls[1],signed);await work;assert.equal(e.page.data.password,'');assert.equal(e.page.data.confirmation,'');
});
test('新密码按UTF8字节计算，超限不取微信身份，不静默截断',async()=>{
 const e=setup();Object.assign(e.page.data,{step:'complete',name:'球迷',phone:'13800138000',password:'中'.repeat(25),confirmation:'中'.repeat(25)});
 await e.page.submit();assert.match(e.page.data.error,/72/);assert.equal(e.logins.length,0);
 assert.equal(e.auth.passwordBytes('中'.repeat(24)),72);assert.equal(e.auth.passwordBytes('😀'),4);
});

test('新注册昵称必填，平台填充与手输都提交用户选择的名字',async()=>{
 const e=setup();Object.assign(e.page.data,{step:'complete',phone:'13800138000',password:'password',confirmation:'password'});
 await e.page.submit();assert.match(e.page.data.error,/昵称/);assert.equal(e.logins.length,0);
 e.page.input({currentTarget:{dataset:{field:'name'}},detail:{value:'微信候选昵称'}});assert.equal(e.page.data.name,'微信候选昵称');
 for(const name of ['球'.repeat(31),'球迷\n昵称']){e.page.data.name=name;await e.page.submit();assert.match(e.page.data.error,/昵称/);assert.equal(e.logins.length,0);}
});
test('绑定原账号不用新密码长度规则，不覆盖原账号，成功返回原页面',async()=>{
 const e=setup('bind');Object.assign(e.page.data,{identifier:' user@example.com ',password:'x'.repeat(100),confirmed:true});
 const work=e.page.submit();e.logins[0].success({code:'fresh'});await tick();reply(e.calls[0],completion);await tick();
 assert.equal(e.calls[1].options.url.endsWith('/bind'),true);assert.equal(e.calls[1].options.data.identifier,'user@example.com');
 assert.equal(e.calls[1].options.data.password.length,100);reply(e.calls[1],signed);await work;e.page.back();assert.equal(e.navigation[0].delta,2);
});
test('未确认绑定或未同意正式协议，不发任何登录写请求',async()=>{
 const e=setup('bind');Object.assign(e.page.data,{identifier:'13800138000',password:'password'});await e.page.submit();assert.equal(e.logins.length,0);
 const n=setup();n.page.data.agreed=false;await n.page.submit();assert.equal(n.logins.length,0);
});
test('离页发生在wx.login中途时，迟到凭证不发往服务端',async()=>{
 const e=setup();const work=e.page.submit();e.page.onHide();e.logins[0].success({code:'late'});await work;
 assert.equal(e.calls.length,0);assert.equal(e.storage.size,0);assert.equal(e.page.data.busy,false);
});
test('离页取消写请求，迟到成功不恢复登录或密码',async()=>{
 const e=setup('bind');Object.assign(e.page.data,{identifier:'13800138000',password:'password',confirmed:true});
 const work=e.page.submit();e.logins[0].success({code:'one'});await tick();e.page.onHide();reply(e.calls[0],signed);await work;
 assert.equal(e.calls[0].aborted,true);assert.equal(e.storage.size,0);assert.equal(e.page.data.password,'');
});
test('网络失败不重发注册写操作，清空密码，下次重新取得微信凭证',async()=>{
 const e=setup('bind');Object.assign(e.page.data,{identifier:'13800138000',password:'password',confirmed:true});
 const work=e.page.submit();e.logins[0].success({code:'first'});await tick();reply(e.calls[0],completion);await tick();e.calls[1].options.fail();await work;await tick();
 assert.equal(e.calls.length,2);assert.equal(e.page.data.password,'');assert.match(e.page.data.error,/重新微信登录/);
 e.page.data.password='password';const retry=e.page.submit();assert.equal(e.logins.length,2);e.page.onHide();e.logins[1].success({code:'second'});await retry;
});
test('环境地址变化或畸形返回不能持久化登录',()=>{
 const e=setup();e.changeOrigin('https://img.leomessi.cn');
 assert.throws(()=>e.auth.saveLogin(signed,'http://127.0.0.1:8017'));assert.equal(e.storage.size,0);
 assert.throws(()=>e.auth.saveLogin({...signed,user:null},'https://img.leomessi.cn'));assert.equal(e.storage.size,0);
});
test('协议读取失败不能勾选注册，返回页面可重新读取',async()=>{
 const e=setup();e.page.data.agreements=[];const work=e.page.loadAgreements();e.calls[0].options.success({statusCode:503,data:{}});
 // 只读函数可能重试一次；直接取消，验证离页清理。
 e.page.onHide();await work;assert.equal(e.page.data.agreed,false);assert.equal(e.page.data.agreements.length,0);
 e.page.onShow();assert.equal(e.calls.length,2);reply(e.calls[1],[{id:3,type:'terms',content:'新条款'},{id:4,type:'privacy',content:'新隐私'}]);await tick();assert.equal(e.page.data.agreements.length,2);assert.equal(e.page.data.agreed,false);
});

test('密码可见状态切换保留输入，离页恢复隐藏并清空',()=>{
 const e=setup('bind');e.page.data.password='test-only';e.page.togglePassword();assert.equal(e.page.data.reveal,true);assert.equal(e.page.data.password,'test-only');
 e.page.onHide();assert.equal(e.page.data.reveal,false);assert.equal(e.page.data.password,'');
});

test('协议从登录进入M25且不自动同意，返回相同版本才保留原确认',async()=>{
 const e=setup();e.page.policy({currentTarget:{dataset:{type:'privacy'}}});
 assert.equal(e.navigation[0].url,'/pages/about/index?section=privacy');
 e.page.data.step='complete';e.page.data.phone='13800138000';e.page.data.password='test-only';e.page.onHide();e.page.onShow();
 assert.equal(e.page.data.password,'');assert.equal(e.page.data.phone,'13800138000');assert.equal(e.page.data.step,'complete');assert.equal(e.page.data.agreed,false);
 reply(e.calls[0],[{id:1,type:'terms',content:'原条款'},{id:2,type:'privacy',content:'原隐私'}]);await tick();assert.equal(e.page.data.agreed,true);
});
test('阅读期间协议更新须重新确认，不能沿用旧勾选',async()=>{
 const e=setup();e.page.policy({currentTarget:{dataset:{type:'terms'}}});e.page.onHide();e.page.onShow();
 reply(e.calls[0],[{id:3,type:'terms',content:'新条款'},{id:2,type:'privacy',content:'原隐私'}]);await tick();
 assert.equal(e.page.data.agreed,false);assert.match(e.page.data.error,/协议已更新/);
});
test('阅读返回失败不会恢复旧同意，非法协议类型不导航',async()=>{
 const e=setup();e.page.policy({currentTarget:{dataset:{type:'arbitrary'}}});assert.equal(e.navigation.length,0);
 e.page.policy({currentTarget:{dataset:{type:'terms'}}});e.page.onHide();e.page.onShow();
 e.calls[0].options.success({statusCode:404,data:{}});await tick();assert.equal(e.page.data.agreed,false);assert.equal(e.page.data.agreements.length,0);
});

test('绑定入口复用M09协议确认，未同意不进入M10，同意只经页面通道传版本',()=>{
 const e=setup();e.page.data.agreed=false;e.page.bind();assert.equal(e.navigation.length,0);
 e.page.data.agreed=true;e.page.bind();assert.equal(e.navigation[0].url,'/pages/bind/index');
 let payload;e.navigation[0].success({eventChannel:{emit:(name,data)=>{payload={name,data};}}});
 assert.equal(payload.name,'mini-consent');assert.deepEqual(Array.from(payload.data.ids),[1,2]);assert.equal(payload.data.accepted,true);assert.equal(e.storage.size,0);
});
test('直接进入绑定或协议更新后不能绕过M09确认',async()=>{
 const e=setup('bind');e.page._consentIds=[];Object.assign(e.page.data,{identifier:'13800138000',password:'password',confirmed:true});
 await e.page.submit();assert.equal(e.logins.length,0);assert.match(e.page.data.error,/返回微信登录/);
});
test('微信登录与旧账号绑定均携带本次确认的协议版本',async()=>{
 const e=setup('bind');Object.assign(e.page.data,{identifier:'13800138000',password:'password',confirmed:true});
 const work=e.page.submit();e.logins[0].success({code:'fresh'});await tick();assert.deepEqual(Array.from(e.calls[0].options.data.agreement_ids),[1,2]);
 reply(e.calls[0],completion);await tick();assert.equal(e.calls[1].options.data.accepted,true);
 assert.deepEqual(Array.from(e.calls[1].options.data.agreement_ids),[1,2]);
 e.calls[1].options.success({statusCode:409,data:{}});await work;assert.equal(e.page._consentIds.length,0);assert.equal(e.storage.size,0);
});

test('M10页面通道只接受明确确认和两个合法版本，冷启动不沿用旧确认',()=>{
 const e=setup('bind');let receive;
 Object.assign(e.wx,{getMenuButtonBoundingClientRect:()=>({top:30,height:32,left:280}),getWindowInfo:()=>({statusBarHeight:24,windowWidth:390}),setNavigationBarColor(){},setBackgroundColor(){}});
 e.page.getOpenerEventChannel=()=>({on:(name,fn)=>{assert.equal(name,'mini-consent');receive=fn;}});
 e.page.onLoad();assert.equal(e.page._consentIds.length,0);
 receive({accepted:false,ids:[1,2]});assert.equal(e.page._consentIds.length,0);
 receive({accepted:true,ids:[1,1]});assert.equal(e.page._consentIds.length,0);
 receive({accepted:true,ids:[1,2]});assert.deepEqual(Array.from(e.page._consentIds),[1,2]);
 e.page.getOpenerEventChannel=()=>({});e.page.onLoad();assert.equal(e.page._consentIds.length,0);
});

function existingSession(e) {e.storage.set('mini_token','existing');e.storage.set('mini_token_origin','http://127.0.0.1:8017');}
test('恢复现有登录先核验服务端，同意当前版本才显示成功，不再调用微信',async()=>{
 const e=setup();existingSession(e);const work=e.page.restoreAccount();
 assert.equal(e.calls[0].options.header.Authorization,'Bearer existing');assert.equal(e.logins.length,0);
 reply(e.calls[0],{user:{id:7,name:'原账号'},agreements_current:true});await work;
 assert.equal(e.page.data.step,'success');assert.equal(e.page.data.userName,'原账号');assert.equal(e.storage.get('mini_token'),'existing');
});
test('协议更新时恢复登录返回确认区，不删除有效令牌或自动记录同意',async()=>{
 const e=setup();existingSession(e);const work=e.page.restoreAccount();
 reply(e.calls[0],{user:{id:7,name:'原账号'},agreements_current:false});await work;
 assert.equal(e.page.data.step,'entry');assert.equal(e.page.data.agreed,false);assert.match(e.page.data.error,/当前协议/);assert.equal(e.storage.get('mini_token'),'existing');
 assert.equal(e.calls[1].options.method,'GET');reply(e.calls[1],[{id:3,type:'terms',content:'新条款'},{id:2,type:'privacy',content:'隐私'}]);await tick();
});
test('恢复登录失败保留凭据，不把服务故障误判为已退出',async()=>{
 const e=setup();existingSession(e);const work=e.page.restoreAccount();
 e.calls[0].options.success({statusCode:503,data:{}});await new Promise(resolve=>setTimeout(resolve,280));
 e.calls[1].options.fail();await work;
 assert.equal(e.storage.get('mini_token'),'existing');assert.equal(e.page.data.step,'entry');assert.match(e.page.data.error,/无法确认/);
});
test('只有服务端401确认失效时清除旧令牌，恢复请求离页后不写回',async()=>{
 const e=setup();existingSession(e);let work=e.page.restoreAccount();e.calls[0].options.success({statusCode:401,data:{}});await work;
 assert.equal(e.storage.has('mini_token'),false);assert.match(e.page.data.error,/登录已失效/);
 existingSession(e);work=e.page.restoreAccount();e.page.onHide();reply(e.calls[1],{user:{id:7,name:'迟到'},agreements_current:true});await work;
 assert.equal(e.page.data.step,'entry');assert.equal(e.page.data.userName,'');assert.equal(e.storage.get('mini_token'),'existing');
});
test('无当前环境令牌或畸形会话结果不恢复假登录',async()=>{
 const e=setup();await e.page.restoreAccount();assert.equal(e.calls.length,0);
 existingSession(e);const work=e.page.restoreAccount();reply(e.calls[0],{user:{id:7,name:'用户'}});await work;
 assert.equal(e.page.data.step,'entry');assert.equal(e.storage.get('mini_token'),'existing');
});
