import { apiOrigin } from './config';
import { hasAccount } from './interactions';
import { RequestError } from './request';

export function markNotification(id: string | null): Promise<number> {
    const origin = apiOrigin(), token = String(wx.getStorageSync('mini_token') || '');
    if (!hasAccount()) return Promise.reject(new RequestError('401', '请先登录。'));
    return new Promise((resolve, reject) => wx.request<{data?: {id?:string;is_read?:boolean;read?:boolean;unread_count:number}}>({
        url: origin + '/api/mini/v1/auth/notifications/' + (id ? encodeURIComponent(id) + '/read' : 'read-all'),
        method: 'PUT', timeout: 10000, header: {Accept:'application/json', Authorization:'Bearer ' + token},
        success(response) {
            if (origin !== apiOrigin() || token !== wx.getStorageSync('mini_token') || !hasAccount()) {
                reject(new RequestError('ENV_CHANGED', '账号已变化，请重新读取通知。')); return;
            }
            const data = response.data?.data;
            if (response.statusCode === 200 && data && Number.isInteger(data.unread_count) && data.unread_count >= 0
                && (id ? data.id === id && data.is_read === true : data.read === true)) { resolve(data.unread_count); return; }
            const messages: Record<number,string> = {401:'登录已失效，请重新登录。',404:'通知不存在或不属于当前账号。',409:'账号或协议已更新，请重新登录确认。',429:'操作频繁，请稍后重试。'};
            reject(new RequestError(String(response.statusCode), messages[response.statusCode] || '已读结果未确认，请刷新核对或重试。'));
        },
        fail() { reject(new RequestError('NETWORK', '已读结果未确认，请刷新核对或重试。')); },
    }));
}

// 只接受服务端映射后的既有原生页面，通知中的原始网页地址不会用于跳转。
export function notificationPath(value: unknown): value is string {
    return typeof value === 'string' && (/^\/pages\/(contributions|reports|badges|security)\/index$/.test(value)
        || /^\/pages\/photo\/index\?id=[0-9a-fA-F-]{36}$/.test(value));
}
