import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){let page,token='old';const reads=[],writes=[],routes=[],modals=[];const task=()=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});return {promise,resolve,reject,abort(){reject(Error('cancelled'));}};};
 const summary={linked:true,phone:'138****8000',phone_verified:false,email:'a***@example.invalid',email_verified:true,has_password:true,can_unlink:true};
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/security/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS}}).outputText,{Page:p=>page=p,exports:{},Error,wx:{getStorageSync:()=>token,navigateTo:r=>routes.push(r.url),showModal:r=>modals.push(r)},require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:name.endsWith('/auth')?{wechatCode:async()=> 'synthetic-code'}:name.endsWith('/account')?{accountRequest:()=>{const t=task();writes.push(t);return t;}}:{getJson:()=>{const t=task();reads.push(t);return t;},RequestError:Error}});
 page.data=structuredClone(page.data);page.setData=v=>Object.assign(page.data,v);return {page,reads,writes,routes,modals,summary,token:v=>token=v};}
const tick=()=>new Promise(r=>setTimeout(r,0));
test('安全页换账号后迟到旧资料不能显示，加载状态正常结束',async()=>{const e=setup();e.page.onShow();e.token('new');e.reads[0].resolve(e.summary);await tick();assert.equal(e.page.data.summary,null);assert.equal(e.page.data.loading,false);assert.match(e.page.data.error,/账号已变化/);});
test('安全页个人资料进入M18，离页清原密码和旧安全摘要',async()=>{const e=setup();e.page.onShow();e.reads[0].resolve(e.summary);await tick();e.page.profile();assert.equal(e.routes[0],'/pages/profile/index');e.page.startUnlink();e.page.input({detail:{value:'private-password'}});e.page.onHide();assert.equal(e.page.data.password,'');assert.equal(e.page.data.summary,null);assert.equal(e.page.data.dialog,false);});
test('无可靠备用方式只提示，不开启解绑表单和请求',async()=>{const e=setup();e.page.onShow();e.reads[0].resolve({...e.summary,can_unlink:false});await tick();e.page.startUnlink();assert.equal(e.page.data.dialog,false);assert.equal(e.writes.length,0);assert.match(e.modals[0].content,/可靠邮箱/);});
test('微信核验迟到时换账号不能恢复旧挑战或解绑表单',async()=>{const e=setup();e.page.onShow();e.reads[0].resolve(e.summary);await tick();e.page.startUnlink();const work=e.page.verify();await tick();e.token('new');e.writes[0].resolve({challenge:'a'.repeat(64)});await work;assert.equal(e.page.data.verified,false);assert.equal(e.page.data.dialog,false);assert.equal(e.page.data.busy,false);assert.equal(e.page.data.summary,null);});
