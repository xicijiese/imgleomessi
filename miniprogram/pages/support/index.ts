import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson } from '../../utils/request';
interface Status { is_supporter:boolean;supporter_hidden:boolean;contributor_hidden:boolean }
Page({
    ignoreTap() {},
    data:{theme:'dark',top:24,navHeight:44,capsuleWidth:100,supporter:false,statusError:'',
        reasons:['持续整理图片资料，让重要时刻更容易被找到。','完善相册与专题，补充来源和相关信息。','持续收集与整理梅西的影像，尽可能核对来源，保留值得回看的真实瞬间。','逐步补充图片时间、赛事、场景、标签等信息，让图片不只是被看见，也能被查阅和理解。','欢迎球迷补充线索、纠正资料。对暂时无法确认的信息保留说明，在共同整理中让档案更加完整。','维护网站与小程序，让浏览体验更加稳定。']},
    _active:true,_ticket:0,_read:null as ReturnType<typeof getJson<Status>>|null,
    owner(){return hasAccount()?apiOrigin()+'|'+String(wx.getStorageSync('mini_token')):'';},
    onLoad(){const c=wx.getMenuButtonBoundingClientRect(),s=wx.getWindowInfo();this.setData({top:s.statusBarHeight,navHeight:Math.max(44,(c.top-s.statusBarHeight)*2+c.height),capsuleWidth:s.windowWidth-c.left+8});},
    onShow(){this._active=true;const theme=wx.getStorageSync('mini_theme')==='light'?'light':'dark';this.setData({theme});wx.setNavigationBarColor({frontColor:theme==='light'?'#000000':'#ffffff',backgroundColor:theme==='light'?'#fffdf7':'#171717'});void this.status();},
    onHide(){this.stop();},onUnload(){this.stop();},stop(){this._active=false;this._ticket++;this._read?.abort();this.setData({supporter:false,statusError:''});},
    async status(){const ticket=++this._ticket,owner=this.owner();this._read?.abort();this.setData({supporter:false,statusError:''});if(!owner)return;
        this._read=getJson<Status>('/api/mini/v1/auth/support-status',{},true);
        try{const value=await this._read.promise;if(this._active&&ticket===this._ticket&&owner===this.owner()){if(typeof value.is_supporter!=='boolean')throw new Error('身份未确认');this.setData({supporter:value.is_supporter});}}
        catch{if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({statusError:'支持身份暂未能读取，本站说明和公开致谢仍可查看。'});}
    },
    thanks(){wx.navigateTo({url:'/pages/thanks/index'});},
    website(){wx.showModal({title:'访问WEB网站',content:'请在手机或电脑浏览器中输入 img.leomessi.cn，查看本站支持说明。小程序内不提供付款。',showCancel:false,confirmText:'知道了'});},
    back(){if(getCurrentPages().length>1)wx.navigateBack();else wx.redirectTo({url:'/pages/me/index'});},
});
