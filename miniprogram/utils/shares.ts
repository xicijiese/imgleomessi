import { apiOrigin } from './config';
import { getJson, RequestError } from './request';
import { hasAccount } from './interactions';
import { beginShareVisit } from './share-visit';

export type ShareType = 'home' | 'photo' | 'album' | 'topic';
export interface ShareMaterial { code: string; title: string; path: string; image_url: string | null; poster_token: string; expires_in: number }
export interface PosterState { status: 'none' | 'pending' | 'ready' | 'failed' | 'expired'; title: string; path: string; image_path: string | null }

export function shareOwner(): string { return apiOrigin() + '|' + (hasAccount() ? String(wx.getStorageSync('mini_token')) : 'guest'); }

export function shareRequest<T>(path: string, method: 'POST' | 'GET', data: Record<string, unknown>, capability = ''): Promise<T> {
    const origin = apiOrigin(), owner = shareOwner();
    const token = hasAccount() ? String(wx.getStorageSync('mini_token')) : '';
    return new Promise((resolve, reject) => wx.request<{ data?: T }>({
        url: origin + '/api/mini/v1/' + path, method, data, timeout: 10000,
        header: { Accept: 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}), ...(capability ? { 'X-Mini-Poster-Token': capability } : {}) },
        success(result) {
            if (owner !== shareOwner()) { reject(new RequestError('ENV_CHANGED', '登录或连接环境已变化，请重新打开。')); return; }
            if (result.statusCode === 200 && result.data?.data !== undefined) { resolve(result.data.data); return; }
            const messages: Record<number, string> = { 401: '登录已失效，请重新登录。', 403: '预览凭证已失效，请重新打开海报。', 404: '分享内容暂不可用。', 410: '分享或海报已过期，请重新生成。', 429: '操作频繁，请稍后重试。', 503: '分享生成服务暂不可用，请稍后重试。' };
            reject(new RequestError(String(result.statusCode), messages[result.statusCode] || '分享未能生成，请重试。'));
        }, fail() { reject(new RequestError('NETWORK', '暂时无法连接，请重试。')); },
    }));
}

export async function createShare(type: ShareType, key: string): Promise<ShareMaterial> {
    const result = await shareRequest<ShareMaterial>('shares', 'POST', { type, key });
    if (!/^[a-zA-Z0-9]{24}$/.test(result.code) || result.path !== '/pages/home/index?share=' + result.code ||
        typeof result.title !== 'string' || !result.title || !/^[a-zA-Z0-9]{48}$/.test(result.poster_token) || result.expires_in !== 1800 ||
        (result.image_url !== null && result.image_url !== apiOrigin() + '/api/mini/v1/shares/' + result.code + '/cover')) throw new RequestError('VERSION', '分享资料无效，请稍后重试。');
    return result;
}

export function targetPath(type: ShareType, key: string): string {
    if (type === 'home') return '/pages/home/index';
    return '/pages/' + type + '/index?' + (type === 'photo' ? 'id=' : 'slug=') + encodeURIComponent(key);
}

// 微信分享回调中的异步资料由服务端签发；本地回退仍指向当前内容，不串到其他图片。
export function friendShare(type: ShareType, key: string, title: string) {
    return { title, path: targetPath(type, key), promise: createShare(type, key).then(result => ({ title: result.title, path: result.path, ...(result.image_url ? { imageUrl: result.image_url } : {}) })) };
}

export async function resolveSharedLaunch(query: Record<string, string | undefined>): Promise<void> {
    let code = query.share;
    if (!code && query.scene) { let scene = query.scene; try { scene = decodeURIComponent(scene); } catch { /* 非法场景会在下方拒绝。 */ } code = /^s=([a-zA-Z0-9]{24})$/.exec(scene)?.[1]; }
    if (!code && !query.share && !query.scene) return;
    try {
        if (!code || !/^[a-zA-Z0-9]{24}$/.test(code)) throw new Error('分享凭证无效。');
        const target = await getJson<{ type: ShareType; key: string; path: string }>('/api/mini/v1/shares/' + code).promise;
        if (!['home', 'photo', 'album', 'topic'].includes(target.type) || typeof target.key !== 'string' || target.path !== targetPath(target.type, target.key)) throw new Error('分享目标无效。');
        beginShareVisit(code, target.path);
        wx.reLaunch({ url: target.path });
    } catch { wx.showModal({ title: '分享暂不可用', content: '内容可能已下架、分享已失效或网络连接失败，请稍后重新打开。', showCancel: false }); }
}

export function posterImage(path: string, capability: string): Promise<string> {
    if (!/^\/api\/mini\/v1\/shares\/[a-zA-Z0-9]{24}\/poster\/image\?theme=(light|dark)$/.test(path)) return Promise.reject(new Error('海报地址无效。'));
    const origin = apiOrigin(), owner = shareOwner(), token = hasAccount() ? String(wx.getStorageSync('mini_token')) : '';
    return new Promise((resolve, reject) => wx.downloadFile({ url: origin + path, timeout: 15000,
        header: { 'X-Mini-Poster-Token': capability, ...(token ? { Authorization: 'Bearer ' + token } : {}) },
        success(result) { if (owner !== shareOwner()) reject(new Error('登录或连接已变化。')); else if (result.statusCode === 200) resolve(result.tempFilePath); else reject(new Error('海报暂不可用，请检查生成结果或重新生成。')); },
        fail() { reject(new Error('海报预览未能加载，请重试。')); },
    }));
}
