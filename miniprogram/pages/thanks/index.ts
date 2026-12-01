import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson } from '../../utils/request';
interface Person { id:string;display_name:string;avatar_url?:string|null;roles:string[];date:string|null;initial:string }
interface Batch { items:Omit<Person,'initial'>[];total:number;page:number;has_more:boolean }
interface Status { is_supporter:boolean;supporter_hidden:boolean;contributor_hidden:boolean }
Page({
    ignoreTap() {},
    data:{theme:'dark',top:24,navHeight:44,capsuleWidth:100,entries:[] as Person[],total:0,hasMore:false,loading:false,moreBusy:false,error:'',moreError:'',hidden:false},
    _active:true,_ticket:0,_statusTicket:0,_page:0,_origin:'',_read:null as ReturnType<typeof getJson<Batch>>|null,_statusRead:null as ReturnType<typeof getJson<Status>>|null,
    owner(){return hasAccount()?apiOrigin()+'|'+String(wx.getStorageSync('mini_token')):'';},
    onLoad(){const c=wx.getMenuButtonBoundingClientRect(),s=wx.getWindowInfo();this.setData({top:s.statusBarHeight,navHeight:Math.max(44,(c.top-s.statusBarHeight)*2+c.height),capsuleWidth:s.windowWidth-c.left+8});},
    onShow(){this._active=true;const theme=wx.getStorageSync('mini_theme')==='light'?'light':'dark';this.setData({theme});wx.setNavigationBarColor({frontColor:theme==='light'?'#000000':'#ffffff',backgroundColor:theme==='light'?'#fffdf7':'#171717'});void this.load();void this.status();},
    onHide(){this.stop();},onUnload(){this.stop();},
    stop(){this._active=false;this._ticket++;this._statusTicket++;this._read?.abort();this._statusRead?.abort();this.setData({hidden:false,loading:false,moreBusy:false});},
    onPullDownRefresh(){void this.load().finally(()=>wx.stopPullDownRefresh());void this.status();},
    async status(){const ticket=++this._statusTicket,owner=this.owner();this._statusRead?.abort();this.setData({hidden:false});if(!owner)return;
        this._statusRead=getJson<Status>('/api/mini/v1/auth/support-status',{},true);
        try{const result=await this._statusRead.promise;if(this._active&&ticket===this._statusTicket&&owner===this.owner())this.setData({hidden:result.supporter_hidden===true||result.contributor_hidden===true});}catch{/* 本人身份读取失败不阻止游客公开名单。 */}
    },
    async load(more=false){if(more&&(this.data.loading||this.data.moreBusy||!this.data.hasMore))return;if(more&&this._origin!==apiOrigin()){await this.load();return;}
        const ticket=++this._ticket,origin=apiOrigin();this._origin=origin;this._read?.abort();const page=more?this._page+1:1;
        this.setData({loading:!more,moreBusy:more,error:'',moreError:'',...(!more?{entries:[],total:0,hasMore:false}:{})});
        this._read=getJson<Batch>('/api/mini/v1/supporters',{page});
        try{const result=await this._read.promise;if(!this._active||ticket!==this._ticket||origin!==apiOrigin())return;
            if(!Array.isArray(result.items)||result.page!==page||!Number.isInteger(result.total)||typeof result.has_more!=='boolean'||result.items.some(n=>typeof n.id!=='string'||typeof n.display_name!=='string'||!Array.isArray(n.roles)||n.roles.some(role=>typeof role!=='string')||n.date!==null&&typeof n.date!=='string'))throw new Error('致谢名单暂不可用，请重试。');
            const items=result.items.map(n=>({...n,avatar_url:typeof n.avatar_url==='string'?n.avatar_url:null,initial:Array.from(n.display_name.trim())[0]||'谢'})),seen=new Set(this.data.entries.map(n=>n.id));this._page=result.page;
            this.setData({entries:more?this.data.entries.concat(items.filter(n=>!seen.has(n.id))):items,total:result.total,hasMore:result.has_more});
        }catch(e){if(this._active&&ticket===this._ticket&&origin===apiOrigin())this.setData({[more?'moreError':'error']:e instanceof Error?e.message:'名单未能加载，请重试。'});}
        finally{if(this._active&&ticket===this._ticket)this.setData({loading:false,moreBusy:false});}
    },
    more(){if(this.data.hasMore)void this.load(true);},retry(){void this.load();},
    avatarError(event:WechatMiniprogram.ImageError){
        const {id,src}=event.currentTarget.dataset;
        const index=this.data.entries.findIndex(item=>item.id===id&&item.avatar_url===src);
        if(this._active&&index>=0)this.setData({[`entries[${index}].avatar_url`]:null});
    },
    support(){if(getCurrentPages().slice(-2,-1)[0]?.route==='pages/support/index')wx.navigateBack();else wx.navigateTo({url:'/pages/support/index'});},
    back(){if(getCurrentPages().length>1)wx.navigateBack();else wx.redirectTo({url:'/pages/me/index'});},
});
