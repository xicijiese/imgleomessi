import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){
 let page,token='local';const reads=[],nav=[],writes=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/notifications/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Error,Page:value=>page=value,wx:{getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},navigateTo:v=>nav.push(v)},require:name=>name.endsWith('/notifications')?{notificationPath:value=>typeof value==='string'&&value.startsWith('/pages/badges/'),markNotification:(...args)=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});writes.push({args,resolve,reject});return promise;}}:name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:(path,params)=>{
 let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);
 return {page,reads,nav,writes,token:v=>token=v};
}
const event=data=>({currentTarget:{dataset:data}});
const tick=()=>new Promise(r=>setTimeout(r,0));
const item=id=>({id,title:'通知'+id,message:'正文',category:'system',has_target:true,is_read:false,created_at:null});
const payload=(items,page=1,more=false)=>({items,total:5,page,has_more:more,unread_count:5});
async function ready(e){const p=e.page.load();e.reads[0].resolve(payload([item('a'),item('b')],1,true));await p;}

test('游客不读通知，打开正文自动标已读，成功后正文与列表同步',async()=>{const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);e.token('local');await ready(e);e.page.open(event({id:'a'}));assert.equal(e.page.data.selected.message,'正文');assert.equal(e.writes.length,1);e.writes[0].resolve(4);await tick();assert.equal(e.page.data.selected.is_read,true);e.page.close();assert.equal(e.page.data.selected,null);assert.equal(e.page.data.entries[0].is_read,true);});
test('单条与全部已读互斥，失败保留，成功更新真实未读数',async()=>{const e=setup();await ready(e);let work=e.page.mark(event({id:'a'}));await e.page.mark();assert.equal(e.writes.length,1);e.writes[0].reject(new Error('请求未确认'));await work;assert.equal(e.page.data.entries[0].is_read,false);work=e.page.mark(event({id:'a'}));e.writes[1].resolve(4);await work;assert.equal(e.page.data.entries[0].is_read,true);assert.equal(e.page.data.entries[1].is_read,false);assert.equal(e.page.data.unread,4);work=e.page.mark();assert.equal(e.writes[2].args[0],null);e.writes[2].resolve(0);await work;assert.ok(e.page.data.entries.every(n=>n.is_read));assert.equal(e.page.data.unread,0);});
test('已读状态筛选成功后从第一页重读，全部已读不携带筛选',async()=>{const e=setup();await ready(e);e.page.data.status='unread';e.page.data.type='system';const work=e.page.mark();e.writes[0].resolve(0);await work;assert.equal(e.writes[0].args.length,1);assert.equal(e.reads[1].params.page,1);assert.equal(e.reads[1].params.status,'unread');e.reads[1].resolve({...payload([]),unread_count:0});await tick();assert.equal(e.page.data.entries.length,0);});
test('更多失败保留已有通知且重试同页，成功去重，过滤仍为就地状态',async()=>{const e=setup();await ready(e);let work=e.page.load(true);e.reads[1].reject(new Error('更多失败'));await work;assert.equal(e.page.data.entries.length,2);work=e.page.load(true);assert.equal(e.reads[2].params.page,2);e.reads[2].resolve(payload([item('b'),item('c')],2));await work;assert.equal(e.page.data.entries.length,3);e.page.toggle(event({key:'type'}));assert.equal(e.page.data.expanded,'type');e.page.filter(event({key:'type',value:'report_result'}));assert.equal(e.page.data.expanded,'');assert.equal(e.reads[3].params.type,'report_result');e.reads[3].resolve(payload([]));await tick();});
test('跳转前重新解析，失效目标留正文，合法原生目标才导航',async()=>{const e=setup();await ready(e);e.page.open(event({id:'a'}));let work=e.page.target();e.reads[1].resolve({status:'unavailable',path:null,message:'已下架'});await work;assert.equal(e.page.data.targetMessage,'已下架');assert.equal(e.nav.length,0);work=e.page.target();e.reads[2].resolve({status:'available',path:'https://evil.example',message:''});await work;assert.equal(e.nav.length,0);work=e.page.target();e.reads[3].resolve({status:'available',path:'/pages/badges/index',message:''});await work;assert.equal(e.nav[0].url,'/pages/badges/index');assert.equal(e.writes.length,1);});
test('换账号和离页不采纳旧写入或跳转，清除私人内容',async()=>{const e=setup();await ready(e);const work=e.page.mark(event({id:'a'}));e.page.stop();e.writes[0].resolve(4);await work;assert.equal(e.page.data.entries.length,0);assert.equal(e.page.data.selected,null);e.token('second');e.page.onShow();e.reads[1].resolve(payload([item('new')]));await tick();e.page.open(event({id:'new'}));const target=e.page.target();e.token('third');e.reads[2].resolve({status:'available',path:'/pages/badges/index',message:''});await target;assert.equal(e.nav.length,0);e.reads[3].resolve(payload([]));await tick();assert.equal(e.page.data.entries.length,0);});

test('换账号后加载更多先重读首页，不能混入旧账号列表',async()=>{const e=setup();await ready(e);e.token('second');const work=e.page.load(true);assert.equal(e.reads[1].params.page,1);assert.equal(e.page.data.entries.length,0);e.reads[1].resolve(payload([item('new')]));await work;assert.equal(e.page.data.entries[0].id,'new');});
