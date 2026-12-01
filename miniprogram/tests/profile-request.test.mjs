import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
class RequestError extends Error {constructor(code,message){super(message);this.code=code;}}
const valid={name:'本人',avatar:'https://local/a.png',has_avatar:true,profile_bio:null,profile_public:false,profile_version:1,phone:null,email:null,phone_verified:false,email_verified:false};
function setup(){let origin='http://local',token='token';const requests=[],clears=[];const exports={};vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/profile.ts',import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,{exports,Error,wx:{getStorageSync:k=>k==='mini_token_origin'?origin:token,request:r=>{requests.push(r);return {abort(){}};},uploadFile:r=>{requests.push(r);return {abort(){}};}},require:n=>n==='./config'?{apiOrigin:()=>origin}:n==='./account'?{clearAccount:(o,t)=>clears.push([o,t])}:{RequestError}});return {...exports,requests,clears,token:v=>token=v,origin:v=>origin=v};}
const data={name:'新',profile_bio:'',profile_public:true,profile_version:0,remove_avatar:false};
test('保存只发一次PUT，网络失败不自动重试',async()=>{const e=setup(),p=e.saveProfile(data);assert.equal(e.requests[0].method,'PUT');e.requests[0].fail();await assert.rejects(p.promise,{code:'NETWORK'});assert.equal(e.requests.length,1);});
test('迟到401不能清理切换后的新账号凭据',async()=>{const e=setup(),p=e.saveProfile(data);e.token('new');e.requests[0].success({statusCode:401,data:{}});await assert.rejects(p.promise,{code:'ENV_CHANGED'});assert.equal(e.clears.length,0);});
test('环境变化不能采纳旧保存结果，畸形成功结果要求重新核实',async()=>{const e=setup(),p=e.saveProfile(data);e.origin('http://other');e.requests[0].success({statusCode:200,data:{data:valid}});await assert.rejects(p.promise,{code:'ENV_CHANGED'});const f=setup(),q=f.saveProfile(data);f.requests[0].success({statusCode:200,data:{data:{}}});await assert.rejects(q.promise,/重新读取/);});
test('取消后丢弃迟到响应，同账号401才清理旧登录',async()=>{const e=setup(),p=e.saveProfile(data);p.abort();e.requests[0].success({statusCode:200,data:{data:valid}});await assert.rejects(p.promise,{code:'ABORTED'});const f=setup(),q=f.saveProfile(data);f.requests[0].success({statusCode:401,data:{}});await assert.rejects(q.promise,{code:'401'});assert.equal(f.clears.length,1);});

test('手机号仅向独立地址发送原密码/新号码与版本，成功解析真实资料',async()=>{const e=setup();const p=e.savePhone({phone:'13900139000',current_password:'password',profile_version:0});assert.match(e.requests[0].url,/auth\/profile\/phone$/);assert.equal(e.requests[0].data.current_password,'password');e.requests[0].success({statusCode:200,data:{data:valid}});assert.equal((await p.promise).profile_version,1);});

test('邮箱独立POST只接受待验证结果，不把响应当成已修改邮箱',async()=>{const e=setup(),p=e.startEmail({email:'new@example.invalid',current_password:'password',profile_version:0});assert.equal(e.requests[0].method,'POST');assert.match(e.requests[0].url,/profile\/email$/);e.requests[0].success({statusCode:200,data:{data:{pending_email:'n***@example.invalid',delivery:'sent'}}});assert.equal((await p.promise).delivery,'sent');});

test('头像上传422显示具体字段错误，不能把昵称问题误报为图片违规',async()=>{
 const e=setup(),p=e.uploadProfile(data,'wxfile://avatar.jpg');
 e.requests[0].success({statusCode:422,data:JSON.stringify({message:'校验失败',errors:{name:['昵称不能为空。']}})});
 await assert.rejects(p.promise,/昵称不能为空/);
 assert.equal(e.requests[0].formData.profile_public,'1');assert.equal(e.requests[0].formData.remove_avatar,'0');
});

test('头像内容拒绝与文件过大分别显示，不自动重传',async()=>{
 for(const [status,body,expected] of [[422,{message:'图片未通过内容检查，请选择其他头像。'},/内容检查/],[413,{},/大小|过大/],[422,{errors:{avatar:['头像宽和高均须为64—2048像素。']}},/64—2048/]]){
 const e=setup(),p=e.uploadProfile(data,'wxfile://avatar.jpg');e.requests[0].success({statusCode:status,data:JSON.stringify(body)});await assert.rejects(p.promise,expected);assert.equal(e.requests.length,1);
 }
});
