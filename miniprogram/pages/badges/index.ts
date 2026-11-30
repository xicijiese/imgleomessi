import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson } from '../../utils/request';
import { equipBadge } from '../../utils/badges';
interface Badge { id:number;name:string;description:string|null;image_url:string|null;is_active:boolean;is_earned:boolean;is_equipped:boolean;availability:string;rule_label:string;earned_at:string|null;progress_current:number;progress_target:number|null;progress_percent:number }
interface Payload { identity?:string;badges:Badge[];support:{active:boolean;label:string;until:string|null} }
Page({
    ignoreTap() {},
 data:{identity:'',theme:'dark',top:24,navHeight:44,capsuleWidth:100,guest:true,loading:false,error:'',feedback:'',busy:false,tab:'mine',badges:[] as Badge[],visible:[] as Badge[],worn:[] as Badge[],earned:0,selected:null as Badge|null,support:null as Payload['support']|null},
 _active:true,_ticket:0,_owner:'',_read:null as ReturnType<typeof getJson<Payload>>|null,
 owner(){return hasAccount()?apiOrigin()+'|'+String(wx.getStorageSync('mini_token')):'';},
 onLoad(){const c=wx.getMenuButtonBoundingClientRect(),s=wx.getWindowInfo();this.setData({top:s.statusBarHeight,navHeight:Math.max(44,(c.top-s.statusBarHeight)*2+c.height),capsuleWidth:s.windowWidth-c.left+8});},
 onShow(){this._active=true;const theme=wx.getStorageSync('mini_theme')==='light'?'light':'dark';this.setData({theme});wx.setNavigationBarColor({frontColor:theme==='light'?'#000000':'#ffffff',backgroundColor:theme==='light'?'#fffdf7':'#171717'});void this.load();},
 onHide(){this.stop();},onUnload(){this.stop();},
 stop(){this._active=false;this._ticket++;this._read?.abort();this.setData({selected:null,busy:false,loading:false,badges:[],visible:[],worn:[],earned:0,support:null,identity:''});},
 onPullDownRefresh(){if(this.data.busy){wx.stopPullDownRefresh();return;}void this.load().finally(()=>wx.stopPullDownRefresh());},
 apply(badges:Badge[]){this.setData({badges,visible:this.data.tab==='mine'?badges.filter(b=>b.is_earned):badges,worn:badges.filter(b=>b.is_equipped),earned:badges.filter(b=>b.is_earned).length});},
 async load(){const owner=this.owner(),ticket=++this._ticket;this._read?.abort();this._owner=owner;this.apply([]);this.setData({guest:!owner,loading:!!owner,error:'',feedback:'',selected:null,busy:false,support:null,identity:''});if(!owner)return;
 this._read=getJson<Payload>('/api/mini/v1/auth/badges',{},true);
 try{const result=await this._read.promise;if(!this._active||ticket!==this._ticket||owner!==this.owner())return;
 if(!Array.isArray(result.badges)||!result.support||typeof result.support.label!=='string'||result.badges.some(b=>!Number.isInteger(b.id)||typeof b.name!=='string'||typeof b.is_earned!=='boolean'||typeof b.is_equipped!=='boolean'))throw new Error('勋章数据无效，请重新加载。');
 this.apply(result.badges);this.setData({support:result.support,identity:typeof result.identity==='string'?result.identity:''});
 }catch(e){if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({error:e instanceof Error?e.message:'勋章暂时未能加载。'});}
 finally{if(this._active&&ticket===this._ticket){this.setData({loading:false});if(owner!==this.owner())void this.load();}}},
 tab(event:WechatMiniprogram.TouchEvent){if(this.data.busy)return;const tab=event.currentTarget.dataset.tab;if(tab!=='mine'&&tab!=='hall')return;this.setData({tab});this.apply(this.data.badges);},
 hall(){this.setData({tab:'hall'});this.apply(this.data.badges);},
 open(event:WechatMiniprogram.TouchEvent){if(this.data.busy)return;if(this._owner!==this.owner()){void this.load();return;}const selected=this.data.badges.find(b=>b.id===Number(event.currentTarget.dataset.id));if(selected)this.setData({selected,feedback:''});},
 close(){if(!this.data.busy)this.setData({selected:null});},noop(){},
 async equip(){const badge=this.data.selected;if(!badge?.is_earned||this.data.busy)return;if(!this.owner()||this._owner!==this.owner()){void this.load();return;}const owner=this._owner,ticket=this._ticket,active=!badge.is_equipped;this.setData({busy:true,feedback:''});
 try{await equipBadge(badge.id,active);if(!this._active||ticket!==this._ticket||owner!==this.owner())return;const badges=this.data.badges.map(b=>b.id===badge.id?{...b,is_equipped:active}:b);this.apply(badges);this.setData({selected:badges.find(b=>b.id===badge.id)!,feedback:''});
 }catch(e){if(this._active&&ticket===this._ticket&&owner===this.owner())this.setData({feedback:e instanceof Error?e.message:'保存未确认，请重试或重新读取。'});}
 finally{if(this._active&&ticket===this._ticket){this.setData({busy:false});if(owner!==this.owner())void this.load();}}},
 mediaError(event:WechatMiniprogram.ImageError){const id=Number(event.currentTarget.dataset.id);this.apply(this.data.badges.map(b=>b.id===id?{...b,image_url:null}:b));},
 login(){wx.navigateTo({url:'/pages/login/index'});},retry(){void this.load();},back(){if(this.data.busy)return;if(getCurrentPages().length>1)wx.navigateBack();else wx.redirectTo({url:'/pages/me/index'});},
});
