import { apiOrigin } from './config';
import { RequestError } from './request';

export interface SecuritySummary {
    linked: boolean; phone: string; phone_verified: boolean;
    email: string; email_verified: boolean; has_password: boolean; can_unlink: boolean;
}

export function clearAccount(origin: string, token: string) {
    if (wx.getStorageSync('mini_token_origin') === origin && wx.getStorageSync('mini_token') === token) {
        wx.removeStorageSync('mini_token'); wx.removeStorageSync('mini_token_origin');
    }
}

// 敏感写操作永不自动重发；服务端可能已提交时要求重新登录核查结果。
export function accountRequest<T>(action: 'verify' | 'password' | 'unlink' | 'logout', data: Record<string, unknown> = {}) {
    const origin = apiOrigin();
    const token = wx.getStorageSync('mini_token_origin') === origin ? String(wx.getStorageSync('mini_token') || '') : '';
    let task: WechatMiniprogram.RequestTask | undefined, cancelled = false;
    let rejectPending: (error: RequestError) => void = () => {};
    const promise = new Promise<T>((resolve, reject) => {
        rejectPending = reject;
        if (!token) { reject(new RequestError('401', '请先重新登录。')); return; }
        task = wx.request<{ data?: T }>({ url: origin + '/api/mini/v1/auth/' + action, method: 'POST', data, timeout: 10000,
            header: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: 'Bearer ' + token },
            success(response) {
                if (cancelled) return;
                if (apiOrigin() !== origin) { reject(new RequestError('ENV_CHANGED', '连接环境已变化，请重新打开页面。')); return; }
                if ((action !== 'verify' && response.statusCode === 204) || (action === 'verify' && response.statusCode === 200 && response.data?.data !== undefined)) {
                    if (action !== 'verify') clearAccount(origin, token);
                    resolve(response.data?.data as T); return;
                }
                if (response.statusCode === 401) clearAccount(origin, token);
                const messages: Record<number, string> = { 401: '身份验证已失效，请重新登录。', 403: '账号暂不可用，请联系管理员。',
                    409: '账号状态或协议已变化，或尚无可靠备用邮箱，请重新核对账号安全信息。',
                    422: action === 'password' ? '请检查新密码与确认项，重新验证微信后再提交。' : '请检查原密码与确认项，重新验证微信后再提交。', 429: '操作频繁，请稍后重试。',
                    503: '账号服务尚未就绪，请稍后再试。' };
                reject(new RequestError(String(response.statusCode), messages[response.statusCode] || '结果尚未确认，请重新登录核查，勿重复提交。'));
            },
            fail() { if (!cancelled) reject(new RequestError('NETWORK', '结果尚未确认，请重新登录核查，勿重复提交。')); },
        });
    });
    return { promise, origin, token, abort() { cancelled = true; task?.abort(); rejectPending(new RequestError('ABORTED', '操作已取消。')); } };
}
