import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson } from '../../utils/request';

interface RecordItem { id:number; reason_label:string; details:string|null; status:string; status_label:string; created_at:string; handled_at:string|null }
interface Batch { items: RecordItem[]; total: number; page: number; has_more: boolean }
const statuses = [{value:'',label:'全部状态'},{value:'pending',label:'待处理'},{value:'resolved',label:'已处理'},{value:'rejected',label:'已驳回'},{value:'closed',label:'已关闭'}];
Page({
    ignoreTap() {},
    data: { theme:'dark',top:24,navHeight:44,capsuleWidth:100,guest:true,status:'',statusLabel:'全部状态',statuses,expanded:false,
        entries:[] as RecordItem[],total:0,hasMore:false,loading:false,moreBusy:false,error:'',moreError:'' },
    _owner:'',_active:true,_ticket:0,_page:0,_read:null as ReturnType<typeof getJson<Batch>> | null,
    owner() { return hasAccount() ? apiOrigin()+'|'+String(wx.getStorageSync('mini_token')) : ''; },
    onLoad() {
        const capsule=wx.getMenuButtonBoundingClientRect(),system=wx.getWindowInfo();
        this.setData({top:system.statusBarHeight,navHeight:Math.max(44,(capsule.top-system.statusBarHeight)*2+capsule.height),capsuleWidth:system.windowWidth-capsule.left+8});
    },
    onShow() {
        this._active=true;const theme=wx.getStorageSync('mini_theme')==='light'?'light':'dark';this.setData({theme});
        wx.setNavigationBarColor({frontColor:theme==='light'?'#000000':'#ffffff',backgroundColor:theme==='light'?'#fffdf7':'#171717'});
        void this.load();
    },
    onHide() { this.stop(); },onUnload() { this.stop(); },
    stop() { this._active=false;this._ticket++;this._read?.abort();this.setData({loading:false,moreBusy:false}); },
    onPullDownRefresh() { void this.load().finally(()=>wx.stopPullDownRefresh()); },
    onReachBottom() { this.more(); },
    async load(more=false) {
        if(more && (this.data.loading||this.data.moreBusy||!this.data.hasMore))return;
        const owner=this.owner(),ticket=++this._ticket;this._read?.abort();
        this._owner=owner;
        this.setData({guest:!owner,loading:!more&&!!owner,moreBusy:more,error:'',moreError:'',...(!more?{entries:[],total:0,hasMore:false}: {})});
        if(!owner)return;
        const params:Record<string,string|number>={page:more?this._page+1:1};if(this.data.status)params.status=this.data.status;
        this._read=getJson<Batch>('/api/mini/v1/auth/reports',params,true);
        try {
            const result=await this._read.promise;
            if(!this._active||ticket!==this._ticket||owner!==this.owner())return;
            if(!Array.isArray(result.items)||!Number.isInteger(result.total)||!Number.isInteger(result.page)||typeof result.has_more!=='boolean')throw new Error('记录暂不可用，请重试。');
            const seen=new Set(this.data.entries.map(r=>r.id));this._page=result.page;
            this.setData({entries:more?this.data.entries.concat(result.items.filter(r=>!seen.has(r.id))):result.items,total:result.total,hasMore:result.has_more});
        }catch(error){if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({[more?'moreError':'error']:error instanceof Error?error.message:'记录未能读取，请重试。'});}
        finally{if(this._active&&ticket===this._ticket){this.setData({loading:false,moreBusy:false});if(owner!==this.owner())void this.load();}}
    },
    toggle(){this.setData({expanded:!this.data.expanded});},
    filter(event:WechatMiniprogram.TouchEvent){const status=String(event.currentTarget.dataset.status),item=statuses.find(s=>s.value===status);if(!item)return;this.setData({status,statusLabel:item.label,expanded:false});void this.load();},
    clear(){this.setData({status:'',statusLabel:'全部状态',expanded:false});void this.load();},
    more(){if(this.data.hasMore)void this.load(true);},retry(){void this.load();},
    login(){wx.navigateTo({url:'/pages/login/index'});},browse(){wx.navigateTo({url:'/pages/gallery/index'});},
    back(){if(getCurrentPages().length>1)wx.navigateBack();else wx.redirectTo({url:'/pages/me/index'});},
});
