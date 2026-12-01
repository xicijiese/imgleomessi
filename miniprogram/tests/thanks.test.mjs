import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){
 let page,token='local';const reads=[],nav=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/thanks/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Error,Page:value=>page=value,wx:{getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},navigateTo:v=>nav.push(v)},require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:(path,params)=>{
 let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);
 return {page,reads,nav,token:v=>token=v};
}
const tick=()=>new Promise(r=>setTimeout(r,0));
const batch=(ids,page=1,more=false)=>({items:ids.map(id=>({id,display_name:'梅西球迷'+id,roles:['档案共建者','年度守护者'],date:'2026-11-22'})),total:12,page,has_more:more});
test('游客名单读取不带认证，首字头像与两身份来自真实数据',async()=>{const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,1);const r=e.reads[0];assert.equal(r.path,'/api/mini/v1/supporters');r.resolve(batch(['a']));await tick();assert.equal(e.page.data.entries[0].initial,'梅');assert.equal(e.page.data.entries[0].roles.length,2);assert.equal(e.page.data.hidden,false);});
test('更多失败保留名单，重试相同页且重复条目不追加',async()=>{const e=setup();let p=e.page.load();e.reads[0].resolve(batch(['a','b'],1,true));await p;p=e.page.load(true);e.reads[1].reject(new Error('更多失败'));await p;assert.equal(e.page.data.entries.length,2);p=e.page.load(true);assert.equal(e.reads[2].params.page,2);e.reads[2].resolve(batch(['b','c'],2));await p;assert.equal(e.page.data.entries.length,3);});
test('本人隐藏状态仅同一账号采纳，离页迟到状态不能恢复提示',async()=>{const e=setup();let p=e.page.status();e.token('second');e.reads[0].resolve({supporter_hidden:true,contributor_hidden:true});await p;assert.equal(e.page.data.hidden,false);p=e.page.status();e.reads[1].resolve({supporter_hidden:true,contributor_hidden:false});await p;assert.equal(e.page.data.hidden,true);p=e.page.status();e.page.stop();e.reads[2].resolve({supporter_hidden:true});await p;assert.equal(e.page.data.hidden,false);});
test('名单首批失败可重试，离页迟到结果不覆盖',async()=>{const e=setup();let p=e.page.load();e.reads[0].reject(new Error('加载失败'));await p;assert.equal(e.page.data.error,'加载失败');p=e.page.load();e.reads[1].resolve(batch(['new']));await p;assert.equal(e.page.data.entries[0].id,'new');p=e.page.load();e.page.stop();e.reads[2].resolve(batch(['old']));await p;assert.equal(e.page.data.entries.length,0);});

test('致谢墙保留当前账号头像，旧接口没有头像时保留首字兜底',async()=>{
 const e=setup();let p=e.page.load();const result=batch(['a','b']);result.items[0].avatar_url='https://example.invalid/avatar.webp';e.reads[0].resolve(result);await p;
 assert.equal(e.page.data.entries[0].avatar_url,'https://example.invalid/avatar.webp');assert.equal(e.page.data.entries[1].avatar_url,null);assert.equal(e.page.data.entries[1].initial,'梅');
 p=e.page.load();const updated=batch(['a']);updated.items[0].avatar_url='https://example.invalid/new.webp';e.reads[1].resolve(updated);await p;assert.equal(e.page.data.entries[0].avatar_url,'https://example.invalid/new.webp');
 e.page.avatarError({currentTarget:{dataset:{id:'a',src:'https://example.invalid/avatar.webp'}}});assert.equal(e.page.data['entries[0].avatar_url'],undefined);
 e.page.avatarError({currentTarget:{dataset:{id:'a',src:'https://example.invalid/new.webp'}}});assert.equal(e.page.data['entries[0].avatar_url'],null);
});
