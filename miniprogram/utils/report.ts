import { apiOrigin } from './config';
import { hasAccount } from './interactions';
import { RequestError } from './request';

export function submitReport(photo: string, comment: number, body: { request_id: string; reason: string; details: string }): Promise<string> {
    const origin = apiOrigin(), token = String(wx.getStorageSync('mini_token') || '');
    if (!hasAccount()) return Promise.reject(new RequestError('401', '请先登录。'));
    return new Promise((resolve, reject) => wx.request<{data?: {submitted: boolean; id: number; status: string}; errors?: Record<string, string[]>}>({
        url: origin + '/api/mini/v1/auth/photos/' + encodeURIComponent(photo) + '/comments/' + comment + '/reports', method: 'POST', data: body, timeout: 10000,
        header: { Accept: 'application/json', Authorization: 'Bearer ' + token },
        success(response) {
            if (origin !== apiOrigin() || token !== wx.getStorageSync('mini_token') || !hasAccount()) { reject(new RequestError('ENV_CHANGED', '登录已变化，请重新打开举报表单。')); return; }
            const result = response.data?.data;
            if ((response.statusCode === 200 || response.statusCode === 201) && result?.submitted === true && Number.isInteger(result.id) && typeof result.status === 'string') { resolve(result.status); return; }
            const validation = response.statusCode === 422 ? Object.values(response.data?.errors ?? {}).flat()[0] : '';
            reject(new RequestError(String(response.statusCode), validation || (response.statusCode === 429 ? '提交频繁，请稍后重试。' : response.statusCode === 409 ? '请核对登录协议或本次提交内容。' : '提交未完成，请保留原文重试。')));
        }, fail() { reject(new RequestError('NETWORK', '提交结果未确认，保留原文重试可核对同一次提交。')); },
    }));
}
