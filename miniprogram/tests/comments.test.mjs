import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import ts from 'typescript';

function setup() {
 let definition,token=''; const reads=[],writes=[];
 vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../components/comments/index.ts',import.meta.url),'utf8'),
 {compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText,
 {exports:{},Component:value=>definition=value,wx:{getStorageSync:()=>token,navigateTo(){}},require:name=>name.endsWith('/interactions')?{hasAccount:()=>!!token}:name.endsWith('/config')?{apiOrigin:()=> 'http://local'}:name.endsWith('/comment-like')?{submitComment:(...args)=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});writes.push({args,resolve,reject});return promise;},setCommentLike:(...args)=>{let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});writes.push({args,resolve,reject});return promise;}}:({getJson:(path,params)=>{
  let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});const read={path,params,promise,resolve,reject,abort(){reject(new Error('已取消'));}};reads.push(read);return read;
 }})});
 const c={...definition.methods,data:{...definition.data,entries:[],_replies:{},_active:true},properties:{photoId:'photo-a'},setData(patch,done){Object.assign(this.data,patch);done?.();}};
 return {c,reads,writes,token:value=>token=value};
}
const item=id=>({id,display_content:'公开正文',author:{name:'用户',avatar:null,badges:[]},reply_count:2});
const batch=(ids,page=1,more=false)=>({data:ids.map(item),page,has_more:more,total:12});
const event=(id,more=false)=>({currentTarget:{dataset:{id,more}}});
const tick=()=>new Promise(resolve=>setTimeout(resolve,0));

test('退出账号后清除本人待审摘要，匿名读取不展示服务端多余私人字段',async()=>{
 const e=setup();e.token('first');let work=e.c.load();e.reads[0].resolve({...batch([]),pending:[{id:1,text:'私人正文'}],pending_total:1});await work;
 assert.equal(e.c.data.pending.length,1);e.token('');work=e.c.load();assert.equal(e.c.data.pending.length,0);
 e.reads[1].resolve({...batch([]),pending:[{id:1,text:'不可展示'}],pending_total:1});await work;assert.equal(e.c.data.pending.length,0);
});

test('表情目录按需读取，分批展开，只允许目录内表情且限制20个',async()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();const work=e.c.toggleStickers();assert.equal(e.reads[0].path,'/api/mini/v1/comment-stickers');
 e.reads[0].resolve({items:Array.from({length:30},(_,i)=>({id:String(i),name:'表情',image_url:'wxfile://'+i+'.webp'}))});await work;
 assert.equal(e.c.data.stickerItems.length,24);e.c.moreStickers();assert.equal(e.c.data.stickerItems.length,30);
 let html='';e.c.data._editor={insertImage(option){html+='<img src="'+option.src+'">';option.success();},getContents(option){option.success({html});option.complete();}};
 e.c.chooseSticker({currentTarget:{dataset:{id:'bad'}}});assert.equal(e.c.data.draft,'');
 for(let i=0;i<21;i++)e.c.chooseSticker({currentTarget:{dataset:{id:'1'}}});
 assert.equal((e.c.data.draft.match(/\[dy:/g)||[]).length,20);
 await e.c.toggleStickers();assert.equal(e.c.data.stickerOpen,false);
});

test('评论提交失败保留原文，显式重试同一标识，成功后清空并重新读取',async()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();e.c.data.draft='评论原文';
 const first=e.c.submit();await e.c.submit();assert.equal(e.writes.length,1);const key=e.writes[0].args[1].request_id;
 e.writes[0].reject(new Error('提交结果未确认'));await first;assert.equal(e.c.data.draft,'评论原文');
 const second=e.c.submit();assert.equal(e.writes[1].args[1].request_id,key);e.writes[1].resolve();await tick();
 assert.equal(e.c.data.draft,'');e.reads[0].resolve(batch([1]));await second;assert.equal(e.c.data.sending,false);
});

test('切换账号时清除前一个账号未提交的草稿及回复目标',async()=>{
 const e=setup();e.token('first');e.c.data._owner=e.c.owner();e.c.data.draft='私人草稿';e.c.data.replyTo=7;
 e.token('second');const work=e.c.load();e.reads[0].resolve(batch([]));await work;
 assert.equal(e.c.data.draft,'');assert.equal(e.c.data.replyTo,0);
});

test('登录后点赞只写一次并采用服务端数量，失败后先重读再操作',async()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();e.c.data.entries=[{...item(1),liked:false,like_count:2}];
 const work=e.c.like(event(1));await e.c.like(event(1));assert.equal(e.writes.length,1);
 e.writes[0].resolve({liked:true,like_count:3});await work;assert.equal(e.c.data.entries[0].like_count,3);
 const failure=e.c.like(event(1));e.writes[1].reject(new Error('结果未确认'));await failure;
 const reread=e.c.like(event(1));await tick();assert.equal(e.writes.length,2);e.reads[0].resolve(batch([1]));await reread;
});

test('评论分页失败可重试且不跳页、重复评论按ID去重',async()=>{
 const {c,reads}=setup();let work=c.load();reads[0].resolve(batch([1,2],1,true));await work;
 work=c.load(true);reads[1].reject(new Error('网络失败'));await work;assert.equal(c.data.entries.length,2);assert.equal(c.data._page,1);
 work=c.load(true);assert.equal(reads[2].params.comment_page,2);reads[2].resolve(batch([2,3],2,false));await work;
 assert.equal(c.data.entries.length,3);assert.equal(c.data.entries[2].id,3);
});

test('回复默认不读取，展开加载、收起及再次展开复用已加载记录',async()=>{
 const {c,reads}=setup();c.data.entries=[item(1)];const work=c.replies(event(1));assert.equal(reads[0].params.parent,1);
 reads[0].resolve(batch([11,12]));await work;assert.equal(c.data.entries[0].expanded,true);
 await c.replies(event(1));assert.equal(c.data.entries[0].expanded,false);
 await c.replies(event(1));assert.equal(c.data.entries[0].expanded,true);assert.equal(reads.length,1);
});

test('更换图片或卸载组件后丢弃迟到评论，避免混入另一张图片',async()=>{
 const {c,reads}=setup();const old=c.load();c.properties.photoId='photo-b';reads[0].resolve(batch([1]));await old;assert.equal(c.data.entries.length,0);
 const current=c.load();c.stop();reads[1].resolve(batch([2]));await current;assert.equal(c.data.entries.length,0);
});

test('富文本编辑器将受控图片表情序列化，超长内容保留原文并拒绝提交',async()=>{const e=setup();const id='a'.repeat(16),url='http://local/stickers/a.webp';e.c.data._stickers=[{id,name:'微笑',image_url:url}];e.c.editorInput({detail:{html:'<p>你好<img src="'+url+'">球迷</p>'}});assert.equal(e.c.data.draft,'你好[dy:'+id+']球迷');e.c.editorInput({detail:{html:'<p><img src="https://unknown.invalid/a.png">原文</p>'}});assert.equal(e.c.data.draft,'原文');e.token('local');e.c.data._owner=e.c.owner();e.c.editorInput({detail:{html:'<p>'+ '字'.repeat(1001)+'</p>'}});await e.c.submit();assert.equal(e.writes.length,0);assert.equal(e.c.data.draft.length,1001);assert.match(e.c.data.submitError,/1000/);});

test('进入图片评论默认不创建编辑器，ready不执行聚焦格式命令',()=>{const e=setup();assert.equal(e.c.data.editorOpen,false);let formatted=0;const context={format(){formatted++;}};e.c.createSelectorQuery=()=>({select(){return this;},context(cb){cb({context});return this;},exec(){}});e.c.editorReady();assert.equal(formatted,0);assert.equal(e.c.data._editor,context);assert.equal(e.c.data.editorOpen,false);});
test('游客点击编辑入口不创建编辑器，登录后明确点击才创建',()=>{const e=setup();e.c.openEditor();assert.equal(e.c.data.editorOpen,false);e.token('local');e.c.openEditor();assert.equal(e.c.data.editorOpen,true);});


test('未点击文本框直接连续选择表情，等待编辑器就绪后按顺序可见插入且不强制换行',()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();
 const first={id:'a'.repeat(16),name:'微笑',image_url:'wxfile://a.webp'},second={id:'b'.repeat(16),name:'开心',image_url:'wxfile://b.webp'};
 e.c.data._stickers=[first,second]; const inserted=[];let html='<p>你好';
 const editor={insertImage(option){inserted.push(option);html+='<img src="'+option.src+'">';option.success?.();},getContents(option){option.success({html:html+'</p>'});option.complete?.();}};
 e.c.chooseSticker({currentTarget:{dataset:{id:first.id}}});e.c.chooseSticker({currentTarget:{dataset:{id:second.id}}});
 assert.equal(e.c.data.editorOpen,true);assert.equal(inserted.length,0);assert.equal(e.c.data.draft,'');
 e.c.createSelectorQuery=()=>({select(){return this;},context(cb){cb({context:editor});return this;},exec(){}});e.c.editorReady();
 assert.equal(inserted.length,2);assert.equal(inserted.every(option=>option.nowrap===true),true);
 assert.equal(e.c.data.draft,'你好[dy:'+first.id+'][dy:'+second.id+']');
});

test('表情实际插入失败不产生隐藏提交内容，旧编辑器就绪回调不能覆盖新页面',()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();const sticker={id:'a'.repeat(16),name:'微笑',image_url:'wxfile://a.webp'};e.c.data._stickers=[sticker];
 e.c.data._editor={insertImage(option){option.fail?.();}};e.c.chooseSticker({currentTarget:{dataset:{id:sticker.id}}});
 assert.equal(e.c.data.draft,'');assert.match(e.c.data.submitError,/表情/);
 let ready;e.c.createSelectorQuery=()=>({select(){return this;},context(cb){ready=cb;return this;},exec(){}});e.c.editorReady();e.c.stop();ready({context:{}});assert.equal(e.c.data._editor,null);
});


test('加载更多评论不清空正在编辑的文字与图片草稿，手动换行仍保留',async()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();e.c.data.draft='文字[dy:'+ 'a'.repeat(16)+']';e.c.data.editorOpen=true;e.c.data.hasMore=true;
 const work=e.c.load(true);e.reads[0].resolve(batch([1],2,false));await work;assert.equal(e.c.data.editorOpen,true);assert.match(e.c.data.draft,/文字\[dy:/);
 const url='wxfile://a.webp';e.c.data._stickers=[{id:'a'.repeat(16),name:'微笑',image_url:url}];
 e.c.editorInput({detail:{html:'<p>第一行<img src="'+url+'"><img src="'+url+'">文字</p><p>第二行</p>'}});
 assert.equal(e.c.data.draft,'第一行[dy:'+ 'a'.repeat(16)+'][dy:'+ 'a'.repeat(16)+']文字\n第二行');
});


test('手机编辑器改写图片地址后，受控表情标识仍生成可提交的纯表情评论',async()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();const id='a'.repeat(16);e.c.data._stickers=[{id,name:'微笑',image_url:'wxfile://usr/original.webp'}];
 e.c.editorInput({detail:{html:'<p><img src="http://temporary.local/rewritten.webp" data-custom="miniStickerId='+id+'"></p>'}});
 assert.equal(e.c.data.draft,'[dy:'+id+']');const work=e.c.submit();assert.equal(e.writes.length,1);assert.equal(e.writes[0].args[1].content,'[dy:'+id+']');e.writes[0].reject(new Error('测试结束保留草稿'));await work;
 e.c.editorInput({detail:{html:'<p><img src="http://unknown/image" data-custom="miniStickerId='+ 'b'.repeat(16)+'"></p>'}});assert.equal(e.c.data.draft,'');
});

test('表情插入携带固定标识并保持面板输入模式，点击文本框才关闭面板',()=>{
 const e=setup();e.token('local');e.c.data._owner=e.c.owner();const id='a'.repeat(16);let inserted,blurred=0;
 e.c.data._stickers=[{id,name:'微笑',image_url:'wxfile://a.webp'}];e.c.data.stickerOpen=true;
 e.c.data._editor={blur(){blurred++;},insertImage(option){inserted=option;}};
 e.c.chooseSticker({currentTarget:{dataset:{id}}});assert.equal(inserted.data.miniStickerId,id);assert.ok(blurred>0);assert.equal(e.c.data.stickerOpen,true);
 e.c.editText();assert.equal(e.c.data.stickerOpen,false);
});


test('更多表情每次追加24个并定位到新一页，最后不足一页不重复或越界',()=>{
 const e=setup();e.c.data._stickers=Array.from({length:55},(_,i)=>({id:String(i),name:'表情'+i,image_url:'wxfile://'+i+'.webp'}));e.c.showStickers();
 assert.equal(e.c.data.stickerItems.length,24);e.c.moreStickers();assert.equal(e.c.data.stickerItems.length,48);assert.equal(e.c.data.stickerScrollTarget,'sticker-24');
 e.c.moreStickers();assert.equal(e.c.data.stickerItems.length,55);assert.equal(e.c.data.stickerScrollTarget,'sticker-48');assert.equal(e.c.data.stickerMore,false);
 e.c.moreStickers();assert.equal(e.c.data.stickerItems.length,55);assert.equal(e.c.data.stickerScrollTarget,'sticker-48');
});


test('点击主评论或子回复先显示回复对象再请求定位输入框，发送中及无效目标不滚动',()=>{
 const e=setup();e.token('local');e.c.data.entries=[{...item(1),children:[{...item(2),author:{name:'回复作者',avatar:null,badges:[]}}]}];const events=[];
 e.c.triggerEvent=name=>events.push({name,id:e.c.data.replyTo,replyName:e.c.data.replyName});
 e.c.reply(event(1));assert.equal(events.length,1);assert.equal(events[0].name,'replyfocus');assert.equal(events[0].id,1);
 e.c.reply(event(2));assert.equal(events.length,2);assert.equal(events[1].replyName,'回复作者');
 e.c.reply(event(999));e.c.data.sending=true;e.c.reply(event(1));assert.equal(events.length,2);
 assert.equal(e.c.data.draft,'');
});
