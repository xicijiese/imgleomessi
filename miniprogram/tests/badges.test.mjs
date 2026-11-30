import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){
 let page,token='local';const reads=[],nav=[],writes=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/badges/index.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Error,Page:value=>page=value,wx:{getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},navigateTo:v=>nav.push(v)},require:name=>name.endsWith('/badges')?{equipBadge:(...args)=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});writes.push({args,resolve,reject});return promise;}}:name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:{getJson:(path,params)=>{
 let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const r={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(r);return r;
 }}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);
 return {page,reads,nav,writes,token:v=>token=v};
}
const item=(id,earned=true)=>({id,name:'勋章'+id,is_earned:earned,is_equipped:false});
const payload=items=>({badges:items,support:{active:false,label:'普通用户',until:null}});
const event=data=>({currentTarget:{dataset:data}});
const tick=()=>new Promise(r=>setTimeout(r,0));
test('游客不读取私密勋章，大厅和我的列表使用真实获得状态',async()=>{
 const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);e.token('local');e.page.onShow();e.reads[0].resolve(payload([item(1),item(2,false)]));await tick();
 assert.equal(e.page.data.visible.length,1);assert.equal(e.page.data.earned,1);e.page.hall();assert.equal(e.page.data.visible.length,2);
 e.page.open(event({id:2}));await e.page.equip();assert.equal(e.writes.length,0);
});

test('勋章页读取账号身份，旧接口无身份字段时仍保留支持状态',async()=>{
 const e=setup();let work=e.page.load();e.reads[0].resolve({...payload([]),identity:'管理员'});await work;
 assert.equal(e.page.data.identity,'管理员');assert.equal(e.page.data.support.active,false);
 work=e.page.load();e.reads[1].resolve(payload([]));await work;
 assert.equal(e.page.data.identity,'');assert.equal(e.page.data.support.label,'普通用户');
});
test('佩戴失败保留状态，重试同一目标，成功后同步佩戴区',async()=>{
 const e=setup();let load=e.page.load();e.reads[0].resolve(payload([item(1)]));await load;e.page.open(event({id:1}));
 const first=e.page.equip();await e.page.equip();assert.equal(e.writes.length,1);e.writes[0].reject(new Error('网络结果未知'));await first;assert.equal(e.page.data.selected.is_equipped,false);
 const retry=e.page.equip();assert.deepEqual(e.writes[1].args,e.writes[0].args);e.writes[1].resolve();await retry;assert.equal(e.page.data.worn.length,1);
});
test('旧账号迟到结果和离页中的佩戴结果不能污染新页面',async()=>{
 const e=setup();let load=e.page.load();e.reads[0].resolve(payload([item(1)]));await load;e.page.open(event({id:1}));const work=e.page.equip();e.page.stop();e.writes[0].resolve();await work;assert.equal(e.page.data.worn.length,0);assert.equal(e.page.data.selected,null);
 e.token('second');e.page.onShow();e.reads[1].resolve(payload([item(2)]));await tick();assert.equal(e.page.data.badges[0].id,2);
});
test('读取失败可重试，账号失效清除原勋章',async()=>{
 const e=setup();let work=e.page.load();e.reads[0].reject(new Error('暂不可用'));await work;assert.equal(e.page.data.error,'暂不可用');work=e.page.load();e.reads[1].resolve(payload([item(1)]));await work;e.token('');e.page.onShow();assert.equal(e.page.data.badges.length,0);
});
