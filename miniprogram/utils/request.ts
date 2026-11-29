import { apiOrigin } from './config';

export class RequestError extends Error {
    constructor(
        public code: string,
        message: string,
    ) {
        super(message);
    }
}

// 仅重试幂等读取；写操作不经过这个读取函数。
export function getJson<T>(
    path: string,
    data: Record<string, string | number> = {},
    authenticated = false,
): { promise: Promise<T>; abort: () => void } {
    if (!path.startsWith('/api/mini/v1/') || path.includes('..'))
        throw new Error('接口路径无效');
    let task: WechatMiniprogram.RequestTask | undefined;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let cancelled = false;
    let rejectPending: (reason: RequestError) => void = () => {};
    const origin = apiOrigin();
    const token = authenticated && wx.getStorageSync('mini_token_origin') === origin
        ? String(wx.getStorageSync('mini_token') || '')
        : '';
    const promise = new Promise<T>((resolve, reject) => {
        rejectPending = reject;
        const send = (attempt: number) => {
            if (cancelled) return;
            if (apiOrigin() !== origin) { reject(new RequestError('ENV_CHANGED', '连接环境已变化，请重新打开页面。')); return; }
            const retry = () => {
                if (attempt === 0 && !cancelled)
                    timer = setTimeout(() => send(1), 250);
                else
                    reject(
                        new RequestError(
                            'NETWORK',
                            '暂时无法连接，请稍后重试。',
                        ),
                    );
            };
            task = wx.request<{ data?: T; code?: string; message?: string }>({
                url: origin + path,
                method: 'GET',
                data,
                timeout: 10000,
                header: {
                    Accept: 'application/json',
                    ...(token ? { Authorization: 'Bearer ' + token } : {}),
                },
                success(response) {
                    if (cancelled) return;
                    if (apiOrigin() !== origin) { reject(new RequestError('ENV_CHANGED', '连接环境已变化，请重新打开页面。')); return; }
                    if (response.statusCode === 503 && response.data?.code === 'MINI_MAINTENANCE') {
                        reject(new RequestError('MAINTENANCE', response.data.message || '小程序正在维护，请稍后重试。')); return;
                    }
                    if (response.statusCode >= 500) {
                        retry();
                        return;
                    }
                    if (
                        response.statusCode === 401 &&
                        token &&
                        String(wx.getStorageSync('mini_token') || '') === token &&
                        wx.getStorageSync('mini_token_origin') === origin
                    )
                        wx.removeStorageSync('mini_token');
                    if (
                        response.statusCode !== 200 ||
                        !response.data ||
                        response.data.data === undefined
                    ) {
                        reject(
                            new RequestError(
                                String(response.statusCode),
                                response.statusCode === 429
                                    ? '操作频繁，请稍后重试。'
                                    : '内容暂时无法加载，请刷新后重试。',
                            ),
                        );
                        return;
                    }
                    resolve(response.data.data);
                },
                fail() {
                    if (!cancelled) retry();
                },
            });
        };
        send(0);
    });
    return {
        promise,
        abort() {
            cancelled = true;
            if (timer !== undefined) clearTimeout(timer);
            task?.abort();
            rejectPending(new RequestError('ABORTED', '读取已取消。'));
        },
    };
}
