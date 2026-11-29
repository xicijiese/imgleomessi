import { apiOrigin } from './config';
import { RequestError } from './request';

export function hasAccount(): boolean {
    const origin = String(wx.getStorageSync('mini_token_origin') || '');
    return /^https?:\/\//.test(origin) && origin === apiOrigin() && !!wx.getStorageSync('mini_token');
}

export function setInteraction(id: string, kind: 'favorite' | 'like', active: boolean): Promise<void> {
    const origin = apiOrigin(), token = String(wx.getStorageSync('mini_token') || '');
    if (!hasAccount()) return Promise.reject(new RequestError('401', '请先登录。'));
    return new Promise((resolve, reject) => wx.request({
        url: origin + '/api/mini/v1/auth/photos/' + encodeURIComponent(id) + '/' + kind, method: 'PUT', data: { active }, timeout: 10000,
        header: { Accept: 'application/json', Authorization: 'Bearer ' + token },
        success(response) {
            if (origin !== apiOrigin() || token !== wx.getStorageSync('mini_token')) { reject(new RequestError('ENV_CHANGED', '登录状态已变化，请重新打开页面。')); return; }
            if (response.statusCode === 200) { resolve(); return; }
            reject(new RequestError(String(response.statusCode), response.statusCode === 409 ? '请重新登录并确认当前协议。' : '操作未完成，请刷新后重试。'));
        }, fail() { reject(new RequestError('NETWORK', '结果尚未确认，请刷新核对后再操作。')); },
    }));
}
