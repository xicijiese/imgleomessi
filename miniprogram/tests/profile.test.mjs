import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';
class RequestError extends Error {constructor(code,message){super(message);this.code=code;}}
const transpile=file=>ts.transpileModule(readFileSync(new URL(file,import.meta.url),'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText;
const cropExports={};vm.runInNewContext(transpile('../utils/avatar-crop.ts'),{exports:cropExports});
const exports={};vm.runInNewContext(transpile('../utils/profile.ts'),{exports,Error,require:()=>({})});const {validProfile}=exports;
const profile=(v=0)=>({name:'本人',avatar:'https://local/avatar.png',has_avatar:true,profile_bio:'简介',profile_public:false,profile_version:v,phone:'13800138000',email:'private@example.invalid',phone_verified:false,email_verified:true,email_binding_enabled:true});
function setup(){let page,token='token';const reads=[],writes=[],phones=[],emails=[],uploads=[],modals=[],nav=[],actions=[],selections=[],images=[],compressions=[],files=[],toasts=[],canvasImages=[],renders=[],draws=[],timers=[];const task=()=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});return {promise,resolve,reject,abort(){reject(new RequestError('ABORTED','cancelled'));}};};
 const canvas={createImage(){const image={};canvasImages.push(image);return image;},getContext(){return {fillRect(){},drawImage(...args){draws.push(args);}};}};
 vm.runInNewContext(transpile('../pages/profile/index.ts'),{exports:{},Error,setTimeout:fn=>{timers.push(fn);return timers.length;},clearTimeout(){},Page:v=>page=v,getCurrentPages:()=>[{},{}],wx:{nextTick:fn=>fn(),getWindowInfo:()=>({windowWidth:390,windowHeight:844}),createSelectorQuery(){let selector;const query={in(){return query;},select(value){selector=value;return query;},fields(){return query;},boundingClientRect(){return query;},exec(fn){fn(selector==='.avatar-crop-stage'?[{left:24,top:160}]:[{node:canvas}]);}};return query;},canvasToTempFilePath:v=>renders.push(v),getStorageSync:k=>k==='mini_theme'?'dark':token,setNavigationBarColor(){},showModal:v=>modals.push(v),showActionSheet:v=>actions.push(v),showToast:v=>toasts.push(v),compressImage:v=>compressions.push(v),getFileSystemManager:()=>({getFileInfo:v=>files.push(v)}),chooseMedia:v=>selections.push(v),getImageInfo:v=>images.push(v),navigateTo:v=>nav.push(v),navigateBack:()=>nav.push('back')},require:name=>name.endsWith('/avatar-crop')?cropExports:name.endsWith('/qa-image')?{readQaImage:async()=> 'wxfile://private/new-avatar.png'}:name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/interactions')?{hasAccount:()=>!!token}:name.endsWith('/profile')?{validProfile,startEmail:data=>{const r=task();emails.push({...r,data});return r;},uploadProfile:(data,path)=>{const r=task();uploads.push({...r,data,path});return r;},savePhone:data=>{const r=task();phones.push({...r,data});return r;},saveProfile:data=>{const r=task();writes.push({...r,data});return r;}}:{RequestError,getJson:path=>{const r=task();reads.push({...r,path});return r;}}});
 page.data=structuredClone(page.data);page.setData=p=>Object.assign(page.data,p);return {page,reads,writes,phones,emails,uploads,modals,nav,actions,selections,images,compressions,files,toasts,canvasImages,renders,draws,timers,token:v=>token=v};}
const tick=()=>new Promise(r=>setTimeout(r,0));const input=(field,value)=>({currentTarget:{dataset:{field}},detail:{value}});
async function loaded(){const e=setup();e.page.onShow();e.reads[0].resolve(profile());await tick();return e;}
test('游客不请求个人数据且可进入登录',()=>{const e=setup();e.token('');e.page.onShow();assert.equal(e.reads.length,0);assert.equal(e.page.data.profile,null);e.page.login();assert.equal(e.nav[0].url,'/pages/login/index');});
test('本人联系方式脱敏，资料响应必须符合字段类型和非负版本',async()=>{const e=await loaded();assert.equal(e.page.data.phoneLabel,'138****8000');assert.equal(e.page.data.emailLabel,'p***@example.invalid');assert.equal(validProfile({...profile(),profile_version:-1}),false);assert.equal(validProfile({...profile(),phone_verified:'yes'}),false);});
test('保存仅提交公开字段和版本，成功清草稿并更新版本',async()=>{const e=await loaded();e.page.change(input('name','新昵称'));assert.equal(e.page.data.dirty,true);const p=e.page.save();assert.equal(e.writes[0].data.profile_version,0);assert.equal('phone' in e.writes[0].data,false);e.writes[0].resolve({...profile(1),name:'新昵称'});await p;assert.equal(e.page.data.profile.profile_version,1);assert.equal(e.page.data.dirty,false);assert.match(e.page.data.feedback,/已保存/);});
test('保存结果不明保留草稿，禁止重复写，重读先确认放弃',async()=>{const e=await loaded();e.page.change(input('bio','草稿'));const p=e.page.save();e.writes[0].reject(new RequestError('NETWORK','结果不明'));await p;assert.equal(e.page.data.bio,'草稿');assert.equal(e.page.data.needsReload,true);await e.page.save();assert.equal(e.writes.length,1);e.page.reload();e.modals[0].success({confirm:false});assert.equal(e.page.data.bio,'草稿');});
test('空昵称不发送请求，版本冲突保留草稿与旧版本',async()=>{const e=await loaded();e.page.change(input('name',' '));await e.page.save();assert.equal(e.writes.length,0);e.page.change(input('name','保留'));const p=e.page.save();e.writes[0].reject(new RequestError('409','资料变化'));await p;assert.equal(e.page.data.name,'保留');assert.equal(e.page.data.profile.profile_version,0);assert.equal(e.page.data.needsReload,true);});
test('换账号与离页清空旧资料，迟到保存不能恢复联系方式',async()=>{const e=await loaded();e.page.change(input('name','旧草稿'));const p=e.page.save();e.token('other');e.writes[0].resolve({...profile(1),name:'迟到'});await p;assert.equal(e.page.data.profile,null);assert.equal(e.page.data.phoneLabel,'');e.page.onHide();assert.equal(e.page.data.name,'');});
test('恢复默认头像先作为草稿，保存才提交删除意图',async()=>{const e=await loaded();e.page.avatar();e.actions[0].success({tapIndex:1});assert.equal(e.page.data.removeAvatar,true);assert.equal(e.writes.length,0);const p=e.page.save();assert.equal(e.writes[0].data.remove_avatar,true);e.writes[0].resolve({...profile(1),has_avatar:false});await p;assert.equal(e.page.data.removeAvatar,false);assert.equal(e.page.data.dirty,false);});
test('邮件预留关闭时仅说明，不打开邮箱输入或提交请求',async()=>{const e=await loaded();e.page.setData({profile:{...profile(),email_binding_enabled:false}});e.page.contact({currentTarget:{dataset:{kind:'email'}}});assert.equal(e.page.data.contactOpen,false);assert.equal(e.emails.length,0);assert.match(e.modals[0].content,/暂未开放/);assert.equal(e.page.data.emailLabel,'p***@example.invalid');});
test('未保存返回必须确认，取消保留，确认才返回',async()=>{const e=await loaded();e.page.change(input('bio','未保存'));e.page.back();e.modals[0].success({confirm:false});assert.equal(e.nav.length,0);e.modals[0].success({confirm:true});assert.deepEqual(e.nav,['back']);});
test('不完整读取不能生成空白可保存表单，离页清私人状态',async()=>{const e=setup();e.page.onShow();e.reads[0].resolve({name:'不完整'});await tick();assert.ok(e.page.data.error);assert.equal(e.page.data.profile,null);await e.page.save();assert.equal(e.writes.length,0);e.page.onHide();assert.equal(e.page.data.emailLabel,'');});

test('手机号独立保存保留公开资料草稿并更新主表单版本，密码立即清除',async()=>{const e=await loaded();e.page.change(input('name','未保存昵称'));e.page.contact({currentTarget:{dataset:{kind:'phone'}}});e.page.contactInput(input('contactPassword','password'));e.page.contactInput(input('contactPhone','13900139000'));const p=e.page.saveContact();assert.equal(e.phones[0].data.profile_version,0);e.phones[0].resolve({...profile(1),phone:'13900139000'});await p;assert.equal(e.page.data.name,'未保存昵称');assert.equal(e.page.data.dirty,true);assert.equal(e.page.data.profile.profile_version,1);assert.equal(e.page.data.contactPassword,'');e.page.closeContact();assert.equal(e.page.data.contactPhone,'');});
test('手机号修改网络结果未知时禁止重发，关闭清密码，换账号不恢复旧号码',async()=>{const e=await loaded();e.page.contact({currentTarget:{dataset:{kind:'phone'}}});e.page.contactInput(input('contactPassword','password'));e.page.contactInput(input('contactPhone','13900139000'));const p=e.page.saveContact();e.phones[0].reject(new RequestError('NETWORK','结果未知'));await p;assert.equal(e.page.data.contactPassword,'');assert.equal(e.page.data.needsReload,true);await e.page.saveContact();assert.equal(e.phones.length,1);e.page.closeContact();assert.equal(e.page.data.contactPhone,'');});

test('邮箱申请保留旧地址和公开草稿，本地生成不得冒称投递成功',async()=>{const e=await loaded();e.page.change(input('bio','未保存简介'));e.page.contact({currentTarget:{dataset:{kind:'email'}}});e.page.contactInput(input('contactPassword','password'));e.page.contactInput(input('contactPhone','new@example.invalid'));const p=e.page.saveContact();assert.equal(e.emails[0].data.email,'new@example.invalid');e.emails[0].resolve({pending_email:'n***@example.invalid',delivery:'local'});await p;assert.equal(e.page.data.profile.email,'private@example.invalid');assert.equal(e.page.data.bio,'未保存简介');assert.equal(e.page.data.pendingEmail,'n***@example.invalid');assert.match(e.page.data.contactFeedback,/未实际投递/);assert.equal(e.page.data.contactPassword,'');});
test('新头像作为草稿随主保存上传，失败保留本地预览和已有资料',async()=>{const e=await loaded();e.page.setData({avatarPath:'wxfile://synthetic.png'});e.page.changed();const p=e.page.save();assert.equal(e.uploads[0].path,'wxfile://synthetic.png');e.uploads[0].reject(new RequestError('422','未通过审核'));await p;assert.equal(e.page.data.avatarPath,'wxfile://synthetic.png');assert.equal(e.page.data.profile.avatar,profile().avatar);assert.equal(e.page.data.needsReload,false);});

test('系统选图暂时隐藏页面后返回，保留公开草稿及选图，真正离页仍清空',async()=>{const e=await loaded();e.page.change(input('bio','选择前草稿'));e.page.chooseAvatar();e.page.onHide();e.selections[0].success({tempFiles:[{tempFilePath:'wxfile://chosen.png',size:1024}]});e.selections[0].complete();e.page.onShow();e.images[0].success({type:'png',width:128,height:128});assert.equal(e.page.data.bio,'选择前草稿');assert.equal(e.page.data.avatarPath,'');assert.equal(e.page.data.cropOpen,true);assert.equal(e.reads.length,1);e.page.onHide();assert.equal(e.page.data.profile,null);});
test('选图取消保留草稿，选择期间换账号不采纳旧文件',async()=>{const e=await loaded();e.page.change(input('name','未保存'));e.page.chooseAvatar();e.page.onHide();e.selections[0].complete();e.page.onShow();assert.equal(e.page.data.name,'未保存');e.page.chooseAvatar();e.page.onHide();e.token('another');e.selections[1].success({tempFiles:[{tempFilePath:'wxfile://old.png',size:1024}]});e.selections[1].complete();e.page.onShow();assert.equal(e.images.length,0);assert.equal(e.page.data.avatarPath,'');assert.equal(e.page.data.profile,null);});

test('头像保存成功先准备可显示地址，再通知个人中心即时回显',async()=>{
 const e=await loaded();const events=[];e.page.getOpenerEventChannel=()=>({emit:(name,value)=>events.push({name,value})});
 e.page.setData({avatarPath:'wxfile://chosen.png'});const work=e.page.save();e.uploads[0].resolve({...profile(1),avatar:'http://local/storage/avatars/7/new.png'});await work;
 assert.equal(events[0].name,'profileSaved');assert.equal(events[0].value.avatar,'wxfile://private/new-avatar.png');assert.equal(e.page.data.profile.avatar,events[0].value.avatar);
});

function selected(e,width=1316,height=2156){e.page.chooseAvatar();const selection=e.selections.at(-1);selection.success({tempFiles:[{tempFilePath:'wxfile://original.jpg',size:254*1024}]});selection.complete();e.images.at(-1).success({type:'jpeg',width,height});}
function exported(e,side=512){e.page.confirmCrop();e.canvasImages.at(-1).onload();e.renders.at(-1).success({tempFilePath:'wxfile://cropped.jpg'});e.files.at(-1).success({size:18000});e.images.at(-1).success({type:'jpeg',width:side,height:side});}
const touch=(x,y)=>({clientX:x,clientY:y});

test('长图先裁切，确认后仅预览，保存才上传裁切后的头像',async()=>{
 const e=await loaded();selected(e);assert.equal(e.page.data.cropOpen,true);assert.equal(e.page.data.cropPixels,512);assert.equal(e.uploads.length,0);await e.page.save();assert.equal(e.writes.length,0);
 exported(e);assert.equal(e.page.data.cropOpen,false);assert.equal(e.page.data.avatarPath,'wxfile://cropped.jpg');assert.equal(e.page.data.dirty,true);assert.equal(e.uploads.length,0);
 const region=e.draws[0];assert.equal(region[3],1316);assert.equal(region[4],1316);assert.equal(e.renders[0].destWidth,512);assert.equal(e.renders[0].destHeight,512);
 const work=e.page.save();assert.equal(e.uploads[0].path,'wxfile://cropped.jpg');e.uploads[0].resolve(profile(1));await work;
});

test('240像素小图不放大，双指缩放保持锚点和覆盖，取景过小禁止确认',async()=>{
 const e=await loaded();selected(e,240,320);assert.equal(e.page.data.cropPixels,240);
 e.page.cropTouchStart({touches:[touch(100,240),touch(200,240)]});e.page.cropTouchMove({touches:[touch(50,240),touch(250,240)]});assert.equal(e.page.data.cropZoom,2);assert.equal(e.page.data.cropPixels,120);
 e.page.cropZoom({detail:{value:6}});assert.equal(e.page.data.cropPixels,40);assert.match(e.page.data.cropFeedback,/不足64/);e.page.confirmCrop();assert.equal(e.renders.length,0);
 e.page.resetCrop();exported(e,240);assert.equal(e.renders[0].destWidth,240);assert.equal(e.renders[0].destHeight,240);
});

test('拖动到边缘无空白，取消和返回保持原头像及未保存文字',async()=>{
 const e=await loaded();e.page.change(input('bio','草稿'));e.page.setData({avatarPath:'wxfile://previous.jpg'});selected(e);
 e.page.cropTouchStart({touches:[touch(100,240)]});e.page.cropTouchMove({touches:[touch(3000,4000)]});assert.equal(e.page.data.cropX,0);assert.equal(e.page.data.cropY,0);
 e.page.back();assert.equal(e.page.data.cropOpen,false);assert.equal(e.page.data.avatarPath,'wxfile://previous.jpg');assert.equal(e.page.data.bio,'草稿');assert.equal(e.nav.length,0);
});

test('导出失败不丢失旧头像，可以取消；取消后迟到输出不会替换头像',async()=>{
 const e=await loaded();e.page.setData({avatarPath:'wxfile://previous.jpg'});selected(e);e.page.confirmCrop();e.canvasImages[0].onload();e.renders[0].fail();assert.equal(e.page.data.avatarPreparing,false);assert.match(e.page.data.cropFeedback,/处理失败/);assert.equal(e.page.data.avatarPath,'wxfile://previous.jpg');
 e.page.confirmCrop();e.canvasImages[1].onload();e.page.cancelCrop();e.renders[1].success({tempFilePath:'wxfile://late.jpg'});assert.equal(e.files.length,0);assert.equal(e.page.data.avatarPath,'wxfile://previous.jpg');
});

test('导出体积或尺寸不正确不进入草稿，切换账号后不采纳结果',async()=>{
 const e=await loaded();selected(e);e.page.confirmCrop();e.canvasImages[0].onload();e.renders[0].success({tempFilePath:'wxfile://too-big.jpg'});e.files[0].success({size:3*1024*1024});assert.equal(e.page.data.avatarPath,'');assert.equal(e.page.data.cropOpen,true);
 e.page.confirmCrop();e.canvasImages[1].onload();e.renders[1].success({tempFilePath:'wxfile://wrong.jpg'});e.files[1].success({size:1024});e.images.at(-1).success({width:128,height:256});assert.equal(e.page.data.avatarPath,'');
 e.page.confirmCrop();e.token('other');e.canvasImages[2].onload();assert.equal(e.renders.length,2);e.page.onHide();assert.equal(e.page.data.cropOpen,false);
});

test('过小原图拒绝，裁切期间真正离页清理临时图片和私人草稿',async()=>{
 const e=await loaded();selected(e,40,40);assert.match(e.page.data.feedback,/40×40/);assert.equal(e.page.data.cropOpen,false);selected(e);e.page.confirmCrop();e.page.stop();e.canvasImages[0].onload();assert.equal(e.renders.length,0);assert.equal(e.page.data.cropPath,'');assert.equal(e.page.data.avatarPath,'');
});

test('画布处理超时恢复按钮，重试后忽略前一次迟到结果',async()=>{
 const e=await loaded();selected(e);e.page.confirmCrop();const oldImage=e.canvasImages[0];e.timers[0]();assert.equal(e.page.data.avatarPreparing,false);assert.match(e.page.data.cropFeedback,/处理失败/);e.page.confirmCrop();oldImage.onload();assert.equal(e.renders.length,0);e.canvasImages[1].onload();assert.equal(e.renders.length,1);e.page.cancelCrop();
});
