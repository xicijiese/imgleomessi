import { apiOrigin } from './config';
import { getJson, RequestError } from './request';

export interface Agreement { id: number; type: 'terms' | 'privacy'; version: string; content: string; effective_on?: string | null; published_at?: string | null }
export interface Account { id: number; name: string }
export type LoginResult = { state: 'complete_profile'; challenge: string; expires_in: number } | {
    state: 'authenticated'; token_type: string; token: string; expires_at: string; user: Account;
};

// 登录/注册/绑定是非幂等操作；网络失败也不自动重发。
export function authRequest<T>(action: 'wechat' | 'register' | 'bind', data: Record<string, unknown>) {
    let task: WechatMiniprogram.RequestTask | undefined;
    let cancelled = false;
    let rejectPending: (error: RequestError) => void = () => {};
    const origin = apiOrigin();
    const promise = new Promise<T>((resolve, reject) => {
        rejectPending = reject;
        task = wx.request<{ data?: T }>({
            url: origin + '/api/mini/v1/auth/' + action, method: 'POST', data, timeout: 10000,
            header: { Accept: 'application/json', 'Content-Type': 'application/json' },
            success(response) {
                if (cancelled) return;
                if (response.statusCode === 200 && response.data?.data !== undefined) { resolve(response.data.data); return; }
                const messages: Record<number, string> = {
                    401: '登录凭证已失效或账号密码不正确，请重新验证。',
                    403: '账号当前不可用，请联系管理员。',
                    409: '账号信息或协议已变化，请重新确认；号码已使用时请绑定原账号，不要重复注册。',
                    422: action === 'register' ? '填写的信息未通过验证，请检查昵称、手机号、密码和协议确认。' : '填写的信息未通过验证，请检查账号、密码和协议确认。',
                    429: '操作频繁，请稍后重试。',
                    503: '小程序账号服务或正式协议尚未就绪，请稍后再试。',
                };
                reject(new RequestError(String(response.statusCode), messages[response.statusCode] || '请求结果未确认，请重新微信登录检查结果。'));
            },
            fail() { if (!cancelled) reject(new RequestError('NETWORK', '网络连接失败，请重新微信登录检查结果。')); },
        });
    });
    return { promise, origin, abort() { cancelled = true; task?.abort(); rejectPending(new RequestError('ABORTED', '登录已取消。')); } };
}

export function wechatCode(): Promise<string> {
    return new Promise((resolve, reject) => wx.login({ timeout: 10000,
        success(result) { if (result.code) resolve(result.code); else reject(new RequestError('WECHAT', '无法取得微信登录凭证，请重新尝试。')); },
        fail() { reject(new RequestError('WECHAT', '微信登录未完成，请重新尝试。')); },
    }));
}

export function saveLogin(result: LoginResult, origin: string): Account {
    if (result.state !== 'authenticated' || result.token_type !== 'Bearer' || typeof result.token !== 'string' || !result.token ||
        !Number.isInteger(result.user?.id) || result.user.id <= 0 || typeof result.user?.name !== 'string' ||
        !Number.isFinite(Date.parse(result.expires_at)) || Date.parse(result.expires_at) <= Date.now() || origin !== apiOrigin())
        throw new RequestError('VERSION', '登录结果无效，请重新登录。');
    try {
        wx.setStorageSync('mini_token_origin', origin);
        wx.setStorageSync('mini_token', result.token);
    } catch {
        wx.removeStorageSync('mini_token');
        wx.removeStorageSync('mini_token_origin');
        throw new RequestError('STORAGE', '无法保存登录状态，请检查设备存储后重新登录。');
    }
    if (typeof getApp === 'function') void getApp().globalData?.mergeShareVisit?.();
    return result.user;
}

export interface AccountSession { user: Account; agreements_current: boolean }

export function restoreLogin() {
    if (!wx.getStorageSync('mini_token') || wx.getStorageSync('mini_token_origin') !== apiOrigin()) return null;
    return getJson<AccountSession>('/api/mini/v1/auth/me', {}, true);
}

export function passwordBytes(value: string): number {
    let length = 0;
    for (const char of value) { const cp = char.codePointAt(0)!; length += cp <= 0x7f ? 1 : cp <= 0x7ff ? 2 : cp <= 0xffff ? 3 : 4; }
    return length;
}
