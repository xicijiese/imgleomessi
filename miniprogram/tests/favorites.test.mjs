import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

function setup(){
 let page,token='one';const reads=[],writes=[],navigation=[];
 const wx={getStorageSync:()=>token,navigateTo:value=>navigation.push(value),stopPullDownRefresh(){}};
 const request=()=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});return{promise,resolve,reject,abort(){reject(new Error('cancelled'));}};};
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../pages/favorites/index.ts',import.meta.url),'utf8'),
 {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Page:value=>page=value,wx,getCurrentPages:()=>[],require:name=>name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:
 name.endsWith('/interactions')?{hasAccount:()=>!!token,setInteraction:(...args)=>{const r=request();writes.push({args,...r});return r.promise;}}:
 {getJson:(path,params)=>{const r=request();reads.push({path,params,...r});return r;}}});
 page.data=structuredClone(page.data);page.setData=patch=>Object.assign(page.data,patch);
 return {page,reads,writes,navigation,token:value=>token=value};
}
const item=id=>({id,title:'image-'+id,available:true,image_url:'http://local/thumb'});
const response=(items,more=false,cursor=null)=>({items,total:20,has_more:more,next_cursor:cursor});
const tick=()=>new Promise(resolve=>setTimeout(resolve,0));

test('收藏分页去重，更多失败保留内容并重试同一游标',async()=>{
 const e=setup();e.page.onShow();e.reads[0].resolve(response([item('a')],true,10));await tick();
 const more=e.page.load(true);assert.equal(e.reads[1].params.before,10);e.reads[1].reject(new Error('network'));await more;
 assert.equal(e.page.data.entries.length,1);assert.equal(e.page._cursor,10);
 const retry=e.page.load(true);assert.equal(e.reads[2].params.before,10);e.reads[2].resolve(response([item('a'),item('b')]));await retry;
 assert.deepEqual(Array.from(e.page.data.entries,x=>x.id),['a','b']);
});

test('账号切换清除私人收藏，旧账号迟到响应不能覆盖新账号',async()=>{
 const e=setup();e.page.onShow();e.token('two');e.page.onShow();
 e.reads[0].resolve(response([item('old')]));e.reads[1].resolve(response([item('new')]));await tick();
 assert.deepEqual(Array.from(e.page.data.entries,x=>x.id),['new']);
 e.token('');e.page.onShow();assert.equal(e.page.data.guest,true);assert.equal(e.page.data.entries.length,0);
});

test('取消失败不移除卡片，成功才移除，重复点击不重复提交',async()=>{
 const e=setup();e.page.onShow();e.reads[0].resolve(response([item('a')]));await tick();
 const event={currentTarget:{dataset:{id:'a'}}};const first=e.page.remove(event);await e.page.remove(event);
 assert.equal(e.writes.length,1);e.writes[0].reject(new Error('not confirmed'));await first;assert.equal(e.page.data.entries.length,1);
 const retry=e.page.remove(event);assert.deepEqual(Array.from(e.writes[1].args),['a','favorite',false]);e.writes[1].resolve();await retry;
 assert.equal(e.page.data.entries.length,0);
});

test('图片详情返回只核对该图，不重载列表及分页，失效卡片不能打开',async()=>{
 const e=setup();e.page.onShow();e.reads[0].resolve(response([item('a'),{...item('hidden'),available:false}],true,10));await tick();
 e.page.open({currentTarget:{dataset:{id:'hidden'}}});assert.equal(e.navigation.length,0);
 e.page.open({currentTarget:{dataset:{id:'a'}}});e.page.onHide();e.page.onShow();
 assert.match(e.reads[1].path,/photos\/a\/interaction$/);e.reads[1].resolve({favorite:false});await tick();
 assert.equal(e.page._cursor,10);assert.deepEqual(Array.from(e.page.data.entries,x=>x.id),['hidden']);
});

test('离页取消加载，迟到记录不恢复已离开的页面',async()=>{
 const e=setup();e.page.onShow();e.page.onHide();e.reads[0].resolve(response([item('late')]));await tick();assert.equal(e.page.data.entries.length,0);
});
