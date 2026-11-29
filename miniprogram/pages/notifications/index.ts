import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson } from '../../utils/request';
import { markNotification, notificationPath } from '../../utils/notifications';

interface Notice { id:string;category:string;title:string;message:string;has_target:boolean;is_read:boolean;created_at:string|null }
interface Batch { items:Notice[];total:number;page:number;has_more:boolean;unread_count:number }
interface Target { status:string;path:string|null;message:string }
const statuses = [{value:'',label:'全部状态'},{value:'unread',label:'未读'},{value:'read',label:'已读'}];
const types = [{value:'',label:'全部类型'},{value:'comment_review',label:'评论审核'},{value:'report_result',label:'举报处理'},{value:'account_status',label:'账号状态'},{value:'system',label:'系统通知'}];
Page({
    ignoreTap() {},
    data:{theme:'dark',top:24,navHeight:44,capsuleWidth:100,guest:true,status:'',type:'',statusLabel:'全部状态',typeLabel:'全部类型',statuses,types,expanded:'',
        entries:[] as Notice[],total:0,unread:0,hasMore:false,loading:false,moreBusy:false,error:'',moreError:'',busy:false,feedback:'',selected:null as Notice|null,targetBusy:false,targetMessage:''},
    _active:true,_ticket:0,_page:0,_owner:'',_read:null as ReturnType<typeof getJson<Batch>>|null,_target:null as ReturnType<typeof getJson<Target>>|null,
    owner(){return hasAccount()?apiOrigin()+'|'+String(wx.getStorageSync('mini_token')):'';},
    onLoad(){const c=wx.getMenuButtonBoundingClientRect(),s=wx.getWindowInfo();this.setData({top:s.statusBarHeight,navHeight:Math.max(44,(c.top-s.statusBarHeight)*2+c.height),capsuleWidth:s.windowWidth-c.left+8});},
    onShow(){this._active=true;const theme=wx.getStorageSync('mini_theme')==='light'?'light':'dark';this.setData({theme});wx.setNavigationBarColor({frontColor:theme==='light'?'#000000':'#ffffff',backgroundColor:theme==='light'?'#fffdf7':'#171717'});void this.load();},
    onHide(){this.stop();},onUnload(){this.stop();},
    stop(){this._active=false;this._ticket++;this._read?.abort();this._target?.abort();this.setData({entries:[],selected:null,total:0,unread:0,loading:false,moreBusy:false,busy:false,targetBusy:false,feedback:'',targetMessage:'',expanded:''});},
    onPullDownRefresh(){if(this.data.busy||this.data.targetBusy){wx.stopPullDownRefresh();return;}void this.load().finally(()=>wx.stopPullDownRefresh());},
    onReachBottom(){this.more();},
    async load(more=false){
        if(this.data.busy||this.data.targetBusy||more&&(this.data.loading||this.data.moreBusy||!this.data.hasMore))return;
        if(more&&this._owner!==this.owner()){await this.load();return;}
        const owner=this.owner(),ticket=++this._ticket;this._read?.abort();this._owner=owner;
        this.setData({guest:!owner,loading:!more&&!!owner,moreBusy:more,error:'',moreError:'',selected:null,...(!more?{entries:[],total:0,unread:0,hasMore:false}:{})});if(!owner)return;
        const params:Record<string,string|number>={page:more?this._page+1:1};if(this.data.status)params.status=this.data.status;if(this.data.type)params.type=this.data.type;
        this._read=getJson<Batch>('/api/mini/v1/auth/notifications',params,true);
        try{const result=await this._read.promise;if(!this._active||ticket!==this._ticket||owner!==this.owner())return;
            if(!Array.isArray(result.items)||!Number.isInteger(result.total)||!Number.isInteger(result.page)||!Number.isInteger(result.unread_count)||typeof result.has_more!=='boolean'
                ||result.items.some(n=>typeof n.id!=='string'||typeof n.title!=='string'||typeof n.message!=='string'||typeof n.is_read!=='boolean'||typeof n.has_target!=='boolean'))throw new Error('通知数据暂不可用，请重试。');
            const seen=new Set(this.data.entries.map(n=>n.id));this._page=result.page;
            this.setData({entries:more?this.data.entries.concat(result.items.filter(n=>!seen.has(n.id))):result.items,total:result.total,unread:result.unread_count,hasMore:result.has_more});
        }catch(e){if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({[more?'moreError':'error']:e instanceof Error?e.message:'通知未能读取，请重试。'});}
        finally{if(this._active&&ticket===this._ticket){this.setData({loading:false,moreBusy:false});if(owner!==this.owner()){this.setData({busy:false});void this.load();}}}
    },
    toggle(e:WechatMiniprogram.TouchEvent){if(this.data.busy||this.data.targetBusy)return;const key=e.currentTarget.dataset.key;if(key==='status'||key==='type')this.setData({expanded:this.data.expanded===key?'':key});},
    filter(e:WechatMiniprogram.TouchEvent){if(this.data.busy||this.data.targetBusy)return;const key=e.currentTarget.dataset.key,value=e.currentTarget.dataset.value;if(key!=='status'&&key!=='type')return;const item=(key==='status'?statuses:types).find(n=>n.value===value);if(!item)return;this.setData({[key]:value,[key+'Label']:item.label,expanded:'',feedback:''});void this.load();},
    clear(){if(this.data.busy||this.data.targetBusy)return;this.setData({status:'',type:'',statusLabel:'全部状态',typeLabel:'全部类型',expanded:'',feedback:''});void this.load();},
    open(e:WechatMiniprogram.TouchEvent){if(this.data.busy||this.data.moreBusy||this.data.targetBusy)return;if(this._owner!==this.owner()){void this.load();return;}const selected=this.data.entries.find(n=>n.id===e.currentTarget.dataset.id);if(selected){this.setData({selected,targetMessage:'',expanded:''});if(!selected.is_read)void this.mark(e);}},
    close(){if(!this.data.targetBusy)this.setData({selected:null,targetMessage:''});},noop(){},
    async mark(e?:WechatMiniprogram.TouchEvent){
        if(this.data.busy||this.data.loading||this.data.moreBusy||this.data.targetBusy)return;
        if(!this.owner()||this._owner!==this.owner()){void this.load();return;}
        const id=typeof e?.currentTarget.dataset.id==='string'?e.currentTarget.dataset.id:null;
        if(id&&!this.data.entries.some(n=>n.id===id&&!n.is_read)||!id&&!this.data.unread)return;
        const owner=this._owner,ticket=this._ticket;this.setData({busy:true,feedback:'',expanded:''});let saved=false;
        try{const unread=await markNotification(id);if(!this._active||ticket!==this._ticket||owner!==this.owner())return;
            saved=true;this.setData({unread,entries:this.data.entries.map(n=>!id||n.id===id?{...n,is_read:true}:n),feedback:'',selected:this.data.selected&&(!id||this.data.selected.id===id)?{...this.data.selected,is_read:true}:this.data.selected});
        }catch(e){if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({feedback:e instanceof Error?e.message:'操作未确认，请重试。'});}
        finally{if(this._active&&ticket===this._ticket){this.setData({busy:false});if(owner!==this.owner()||saved&&!!this.data.status)void this.load();}}
    },
    async target(){
        const selected=this.data.selected;if(!selected||this.data.targetBusy)return;if(this._owner!==this.owner()){void this.load();return;}
        const owner=this._owner,ticket=this._ticket;this.setData({targetBusy:true,targetMessage:''});
        this._target=getJson<Target>('/api/mini/v1/auth/notifications/'+encodeURIComponent(selected.id)+'/target',{},true);
        try{const result=await this._target.promise;if(!this._active||ticket!==this._ticket||owner!==this.owner())return;
            if(result.status==='available'&&notificationPath(result.path)){this.setData({targetBusy:false});const url=result.path;wx.navigateTo({url,fail:()=>wx.redirectTo({url,fail:()=>this.setData({targetMessage:'相关页面暂时无法打开，请稍后重试。'})})});}
            else this.setData({targetMessage:typeof result.message==='string'&&result.message?result.message:'暂无对应的小程序页面，可继续阅读正文。'});
        }catch(e){if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({targetMessage:e instanceof Error?e.message:'相关内容未能读取，请重试。'});}
        finally{if(this._active&&ticket===this._ticket){this.setData({targetBusy:false});if(owner!==this.owner()){this.setData({busy:false});void this.load();}}}
    },
    more(){if(this.data.hasMore)void this.load(true);},retry(){void this.load();},login(){wx.navigateTo({url:'/pages/login/index'});},
    back(){if(this.data.busy||this.data.targetBusy)return;if(getCurrentPages().length>1)wx.navigateBack();else wx.redirectTo({url:'/pages/me/index'});},
});
