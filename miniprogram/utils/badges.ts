import { apiOrigin } from './config';
import { hasAccount } from './interactions';
import { RequestError } from './request';
export function equipBadge(id:number,equipped:boolean):Promise<void>{
 const origin=apiOrigin(),token=String(wx.getStorageSync('mini_token')||'');
 if(!hasAccount())return Promise.reject(new RequestError('401','请先登录。'));
 return new Promise((resolve,reject)=>wx.request<{data?:{id:number;equipped:boolean}}>({
 url:origin+'/api/mini/v1/auth/badges/'+id+'/equip',method:'PUT',data:{equipped},timeout:10000,
 header:{Accept:'application/json',Authorization:'Bearer '+token},
 success(response){if(origin!==apiOrigin()||token!==wx.getStorageSync('mini_token')||!hasAccount()){reject(new RequestError('ENV_CHANGED','账号已变化，请重新读取勋章。'));return;}
 if(response.statusCode===200&&response.data?.data?.id===id&&response.data.data.equipped===equipped){resolve();return;}
 const messages:Record<number,string>={401:'登录已失效，请重新登录。',403:'账号暂不可操作。',404:'勋章已撤销或不属于当前账号，请重新读取。',409:'账号或协议已更新，请重新登录确认。',429:'操作频繁，请稍后重试。'};
 reject(new RequestError(String(response.statusCode),messages[response.statusCode]||'保存未确认，请重试或重新读取。'));},
 fail(){reject(new RequestError('NETWORK','保存结果未确认，请重试或重新读取。'));},
 }));
}
