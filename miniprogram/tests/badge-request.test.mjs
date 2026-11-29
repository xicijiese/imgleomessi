import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
function setup(){const calls=[];let token='first',origin='http://local';const exports={};
 class RequestError extends Error{constructor(code,message){super(message);this.code=code;}}
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/badges.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS}}).outputText,{exports,Promise,Error,wx:{getStorageSync:()=>token,request:o=>calls.push(o)},require:n=>n.endsWith('/config')?{apiOrigin:()=>origin}:n.endsWith('/interactions')?{hasAccount:()=>!!token}:{RequestError}});
 return {equip:exports.equipBadge,calls,change:()=>token='second'};
}
test('佩戴响应核对目标状态，换账号拒绝旧结果',async()=>{const e=setup();let p=e.equip(1,true);e.calls[0].success({statusCode:200,data:{data:{id:1,equipped:true}}});await p;p=e.equip(2,false);e.change();e.calls[1].success({statusCode:200,data:{data:{id:2,equipped:false}}});await assert.rejects(p,/账号已变化/);});
test('保存网络失败不自动重发，撤销结果要求重新读取',async()=>{const e=setup();let p=e.equip(1,true);e.calls[0].fail();await assert.rejects(p,/未确认/);assert.equal(e.calls.length,1);p=e.equip(1,true);e.calls[1].success({statusCode:404,data:{}});await assert.rejects(p,/已撤销/);});
