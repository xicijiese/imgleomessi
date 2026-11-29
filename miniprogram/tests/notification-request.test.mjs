import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){const calls=[];let token='first',origin='http://local';const exports={};
 class RequestError extends Error{constructor(code,message){super(message);this.code=code;}}
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/notifications.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS}}).outputText,{exports,Promise,Error,wx:{getStorageSync:()=>token,request:o=>calls.push(o)},require:n=>n.endsWith('/config')?{apiOrigin:()=>origin}:n.endsWith('/interactions')?{hasAccount:()=>!!token}:{RequestError}});
 return {mark:exports.markNotification,path:exports.notificationPath,calls,change:()=>token='second'};
}
test('标已读核对本人通知，失败不自动重发，换账号不采纳旧结果',async()=>{const e=setup();let p=e.mark('one');assert.equal(e.calls[0].method,'PUT');e.calls[0].success({statusCode:200,data:{data:{id:'one',is_read:true,unread_count:2}}});assert.equal(await p,2);p=e.mark(null);assert.ok(e.calls[1].url.endsWith('/read-all'));e.calls[1].fail();await assert.rejects(p,/未确认/);assert.equal(e.calls.length,2);p=e.mark('one');e.change();e.calls[2].success({statusCode:200,data:{data:{id:'one',is_read:true,unread_count:1}}});await assert.rejects(p,/账号已变化/);});
test('通知只跳白名单原生页面，拒绝网页和多余查询',()=>{const e=setup();assert.ok(e.path('/pages/badges/index'));assert.ok(e.path('/pages/photo/index?id=00000000-0000-0000-0000-000000000000'));for(const value of ['https://evil.example','/pages/badges/index?url=x','/pages/admin/index',null])assert.equal(e.path(value),false);});
