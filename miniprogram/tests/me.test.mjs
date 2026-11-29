import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

function setup(){
 let page,token='token';const reads=[],navigation=[],toasts=[];
 const wx={getStorageSync:key=>key==='mini_theme'?'dark':token,navigateTo:value=>navigation.push(value),redirectTo:value=>navigation.push(value),
  showToast:value=>toasts.push(value),setNavigationBarColor(){},setBackgroundColor(){},stopPullDownRefresh(){}};
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/me/index.ts',import.meta.url),'utf8'),
 {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Page:value=>page=value,wx,require:name=>name.endsWith('/qa-image')?{readQaImage:async()=> 'wxfile://private/new-avatar.png'}:name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:
 name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:path=>{
  let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,promise,resolve,reject,abort(){reject(new Error('cancelled'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=patch=>Object.assign(page.data,patch);
 return {page,reads,navigation,toasts,token:value=>token=value};
}
const data=(name='本人')=>({user:{id:7,name,avatar:null,identity:'普通用户'},summary:{favorites_count:2,unread_notifications_count:0}});
const event=page=>({currentTarget:{dataset:{page}}});
const tick=()=>new Promise(resolve=>setTimeout(resolve,0));

test('游客没有私人请求和虚构资料，收藏去登录，公开说明可访问',()=>{
 const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);assert.equal(e.page.data.center,null);
 e.page.open(event('M11'));assert.equal(e.navigation[0].url,'/pages/login/index');
 e.page.open(event('privacy'));assert.match(e.navigation[1].url,/about\/index\?section=privacy/);
 assert.equal(e.page.data.shortcuts.length,8);
});

test('本人资料加载后收藏正确跳转，返回时重新读取真实数量',async()=>{
 const e=setup();e.page.onShow();e.reads[0].resolve(data());await tick();
 e.page.open(event('M11'));assert.equal(e.navigation[0].url,'/pages/favorites/index');
 e.page.onHide();e.page.onShow();e.reads[1].resolve({...data(),summary:{favorites_count:1}});await tick();
 assert.equal(e.page.data.center.summary.favorites_count,1);
});

test('资料失败不冒充游客，公开入口保留，私人入口提示重读',async()=>{
 const e=setup();e.page.onShow();e.reads[0].reject(new Error('network'));await tick();
 assert.equal(e.page.data.guest,false);assert.equal(e.page.data.center,null);
 e.page.open(event('M11'));assert.equal(e.navigation.length,0);assert.equal(e.toasts.length,1);
 e.page.open(event('about'));assert.match(e.navigation[0].url,/section=about/);
});

test('切换账号和离页后旧资料不覆盖新账号',async()=>{
 const e=setup();e.page.onShow();e.token('new-token');e.page.onShow();
 e.reads[0].resolve(data('旧账号'));e.reads[1].resolve(data('新账号'));await tick();assert.equal(e.page.data.center.user.name,'新账号');
 const work=e.page.load();e.page.onHide();e.reads[2].resolve(data('迟到资料'));await work;assert.equal(e.page.data.center.user.name,'新账号');
});

test('失效令牌清私人资料，不显示旧账号或零值假统计',async()=>{
 const e=setup();e.page.onShow();e.token('');e.reads[0].reject(new Error('401'));await tick();
 assert.equal(e.page.data.guest,true);assert.equal(e.page.data.center,null);assert.equal(e.page.data.loading,false);
});

test('支持与致谢对游客开放，即使私人资料读取失败也可进入',()=>{const e=setup();e.token('');e.page.data.error='读取失败';e.page.open(event('M23'));e.page.open(event('M24'));assert.equal(e.navigation[0].url,'/pages/support/index');assert.equal(e.navigation[1].url,'/pages/thanks/index');});

test("本人资料加载后M18进入正式原生资料页",async()=>{const e=setup();e.page.onShow();e.reads[0].resolve(data());await tick();e.page.open(event("M18"));assert.equal(e.navigation[0].url,"/pages/profile/index");});

test('同账号返回先保留已有资料，后台刷新失败不闪加载，账号变化则清空',async()=>{const e=setup();e.page.onShow();e.reads[0].resolve(data('本人'));await tick();e.page.onHide();e.page.onShow();assert.equal(e.page.data.loading,false);assert.equal(e.page.data.center.user.name,'本人');e.reads[1].reject(new Error('network'));await tick();assert.equal(e.page.data.center.user.name,'本人');e.token('another');e.page.onShow();assert.equal(e.page.data.center,null);assert.equal(e.page.data.loading,true);});

test('返回个人中心的后台刷新保留可显示头像地址，不重新覆盖成HTTP图片',async()=>{
 const e=setup();e.page.onShow();const value=data();value.user.avatar='http://local/storage/avatars/7/new.png';e.reads[0].resolve(value);await tick();
 assert.equal(e.page.data.center.user.avatar,'wxfile://private/new-avatar.png');
});
