import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';
import ts from 'typescript';
function setup(){
 let page;const pending=[],navigation=[];
 const module={exports:{}};
 const wx={pageScrollTo(){},navigateBack:()=>navigation.push('back'),redirectTo:x=>navigation.push(x.url),
 getMenuButtonBoundingClientRect:()=>({top:30,height:32,left:280}),getWindowInfo:()=>({statusBarHeight:24,windowWidth:390}),
 getStorageSync:()=>'',setNavigationBarColor(){},setBackgroundColor(){}};
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/about/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {module,exports:module.exports,Page:options=>page=options,wx,getCurrentPages:()=>[{route:'pages/login/index'},{route:'pages/about/index'}],require:()=>({getJson:path=>{
 let resolve,reject;const promise=new Promise((yes,no)=>{resolve=yes;reject=no});const item={path,resolve,reject,aborted:false};pending.push(item);return{promise,abort(){item.aborted=true;}};
 }})});page.setData=patch=>Object.assign(page.data,patch);return{page,pending,navigation};
}
const versions=[{id:1,type:'terms',version:'v1',content:'第1段\n'+('正式测试长文\n'.repeat(500))+'末段'},{id:2,type:'privacy',version:'v2',content:'隐私正文'}];
test('关于或非法section不请求协议，也不把任意URL作为阅读内容',async()=>{
 const e=setup();e.page.onLoad({section:'https://untrusted.invalid'});const work=e.page.load();assert.equal(e.page.data.section,'about');assert.equal(e.pending[0].path,'/api/mini/v1/auth/site-info');e.pending[0].reject(new Error('unavailable'));await work;assert.ok(e.page.data.error);
 e.page.choose({currentTarget:{dataset:{section:'arbitrary'}}});assert.equal(e.page.data.section,'about');
});
test('协议展示服务端完整文本和版本，长文不截断不自动同意',async()=>{
 const e=setup();e.page.data.section='terms';const work=e.page.load();e.pending[0].resolve(versions);await work;
 assert.equal(e.page.data.agreement.content,versions[0].content);assert.equal(e.page.data.agreement.version,'v1');assert.equal(e.navigation.length,0);
});
test('切换隐私后旧协议迟到响应不能覆盖当前正文',async()=>{
 const e=setup();e.page.data.section='terms';const old=e.page.load();e.page.choose({currentTarget:{dataset:{section:'privacy'}}});
 e.pending[1].resolve(versions);await new Promise(r=>setTimeout(r,0));e.pending[0].resolve(versions);await old;
 assert.equal(e.page.data.agreement.type,'privacy');assert.equal(e.pending[0].aborted,true);
});
test('缺失或畸形协议不显示旧正文，可重新读取恢复',async()=>{
 const e=setup();e.page.data.section='privacy';let work=e.page.load();e.pending[0].resolve([]);await work;
 assert.equal(e.page.data.agreement,null);assert.ok(e.page.data.error);work=e.page.load();e.pending[1].resolve(versions);await work;assert.equal(e.page.data.error,'');
 work=e.page.load();e.pending[2].reject(new Error('网络失败'));await work;assert.equal(e.page.data.agreement,null);
});
test('离页丢弃迟到正文，返回时重新核验；关闭回到原页',async()=>{
 const e=setup();e.page.data.section='terms';const old=e.page.load();e.page.onHide();e.pending[0].resolve(versions);await old;assert.equal(e.page.data.agreement,null);
 e.page.onShow();e.pending[1].resolve(versions);await new Promise(r=>setTimeout(r,0));assert.equal(e.page.data.agreement.id,1);e.page.back();assert.equal(e.navigation[0],'back');
});
test('联系页不伪造联系信息，也不读取私人用户资料',async()=>{
 const e=setup();e.page.data.section='contact';const work=e.page.load();assert.equal(e.pending[0].path,'/api/mini/v1/auth/site-info');e.pending[0].reject(new Error('unavailable'));await work;assert.equal(e.page.data.agreement,null);assert.equal(e.page.data.info,null);assert.ok(e.page.data.error);
});
test('招募沿M25同页读取真实说明条件和管理员联系，不创建申请或上传流程',async()=>{const e=setup();e.page.onLoad({section:'recruit'});assert.equal(e.page.data.section,'recruit');const work=e.page.load();const info=Object.fromEntries(['lead','background','collect','details','community','copyright','operator','email','wechat','recruit_intro','recruit_conditions'].map(k=>[k,'招募 '+k]));e.pending[0].resolve(info);await work;assert.equal(e.page.data.info.recruit_conditions,info.recruit_conditions);assert.equal(e.navigation.length,0);});
test('后台公开说明显示完整字段，切换分区不采纳旧联系结果',async()=>{
 const e=setup();e.page.data.section='contact';const old=e.page.load();e.page.choose({currentTarget:{dataset:{section:'about'}}});const info=Object.fromEntries(['lead','background','collect','details','community','copyright','operator','email','wechat'].map(k=>[k,'公开说明 '+k]));e.pending[1].resolve(info);await new Promise(r=>setTimeout(r,0));e.pending[0].resolve({...info,email:'old@example.invalid'});await old;assert.equal(e.page.data.info.email,info.email);assert.equal(e.page.data.section,'about');assert.equal(e.pending[0].aborted,true);
});
test('说明缺字段必须报错，重试后采用真实公开内容而非旧联系地址',async()=>{
 const e=setup();e.page.data.section='contact';let work=e.page.load();e.pending[0].resolve({email:'partial@example.invalid'});await work;assert.equal(e.page.data.info,null);assert.ok(e.page.data.error);work=e.page.load();const info=Object.fromEntries(['lead','background','collect','details','community','copyright','operator','email','wechat'].map(k=>[k,'说明 '+k]));e.pending[1].resolve(info);await work;assert.equal(e.page.data.error,'');assert.equal(e.page.data.info.email,info.email);
});

test('后台留空的联系方式正常读取，不恢复默认值或报资料无效',async()=>{
 const e=setup();e.page.data.section='contact';const work=e.page.load();
 const info=Object.fromEntries(['lead','background','collect','details','community','copyright','operator','email','wechat'].map(key=>[key,'']));
 e.pending[0].resolve(info);await work;assert.equal(e.page.data.error,'');assert.equal(e.page.data.info.email,'');assert.equal(e.page.data.info.wechat,'');
});
