import { apiOrigin } from './config';
import { hasAccount } from './interactions';
import { RequestError } from './request';

export function submitComment(photo: string, body: { request_id: string; content: string; reply_to?: number }): Promise<string> {
    const origin = apiOrigin(), token = String(wx.getStorageSync('mini_token') || '');
    if (!hasAccount()) return Promise.reject(new RequestError('401', '请先登录。'));
    return new Promise((resolve, reject) => wx.request<{ data?: { submitted: boolean; id: number; status: string }; errors?: Record<string, string[]> }>({
        url: origin + '/api/mini/v1/auth/photos/' + encodeURIComponent(photo) + '/comments', method: 'POST', data: body, timeout: 10000,
        header: { Accept: 'application/json', Authorization: 'Bearer ' + token },
        success(response) {
            if (origin !== apiOrigin() || token !== wx.getStorageSync('mini_token') || !hasAccount()) { reject(new RequestError('ENV_CHANGED', '登录已变化，请重新核对评论。')); return; }
            if ((response.statusCode === 200 || response.statusCode === 201) && response.data?.data?.submitted === true && Number.isInteger(response.data.data.id) && typeof response.data.data.status === 'string') { resolve(response.data.data.status); return; }
            const validation = response.statusCode === 422 ? Object.values(response.data?.errors ?? {}).flat()[0] : '';
            reject(new RequestError(String(response.statusCode), validation || (response.statusCode === 409 ? '请重新登录并确认协议，或核对本次提交。' : response.statusCode === 429 ? '评论提交频繁，请稍后再试。' : '评论未能提交，请保留内容并重试。')));
        }, fail() { reject(new RequestError('NETWORK', '提交结果未确认，保留原文再次提交可核对同一次请求。')); },
    }));
}

export function setCommentLike(photo: string, id: number, active: boolean): Promise<{ liked: boolean; like_count: number }> {
    const origin = apiOrigin(), token = String(wx.getStorageSync('mini_token') || '');
    if (!hasAccount()) return Promise.reject(new RequestError('401', '请先登录。'));
    return new Promise((resolve, reject) => wx.request<{ data?: { liked: boolean; like_count: number } }>({
        url: origin + '/api/mini/v1/auth/photos/' + encodeURIComponent(photo) + '/comments/' + id + '/like',
        method: 'PUT', data: { active }, timeout: 10000, header: { Accept: 'application/json', Authorization: 'Bearer ' + token },
        success(response) {
            if (origin !== apiOrigin() || token !== wx.getStorageSync('mini_token') || !hasAccount()) { reject(new RequestError('ENV_CHANGED', '登录状态已变化，请重新打开评论。')); return; }
            const result = response.data?.data;
            if (response.statusCode === 200 && result && typeof result.liked === 'boolean' && Number.isInteger(result.like_count) && result.like_count >= 0) { resolve(result); return; }
            reject(new RequestError(String(response.statusCode), response.statusCode === 409 ? '请重新登录并确认当前协议。' : response.statusCode === 429 ? '操作频繁，请稍后重试。' : '点赞未确认，请刷新核对后重试。'));
        }, fail() { reject(new RequestError('NETWORK', '点赞结果未确认，请刷新核对后再操作。')); },
    }));
}
