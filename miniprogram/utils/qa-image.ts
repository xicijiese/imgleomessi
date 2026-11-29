import { apiOrigin } from './config';

const pending = new Map<string, Promise<string | null>>();
let cleaned = false;

// 本地验收的HTTP图片在iOS图片组件中被拒绝；只在开发预览转为内部展示缓存。
export function readQaImage(source: unknown): Promise<string | null> {
    if (typeof wx.getAccountInfoSync !== 'function' || wx.getAccountInfoSync().miniProgram.envVersion !== 'develop') return Promise.resolve(null);
    const origin = apiOrigin();
    if (typeof source !== 'string' || !/^http:\/\/192\.168\.\d{1,3}\.\d{1,3}:8018$/.test(origin)
        || !source.startsWith(origin + '/') || !/^\/(?:storage\/photos\/derived\/[\w-]+\/(?:thumbnail|display)\.(?:webp|avif|jpg|png)|stickers\/douyin\/[a-f0-9]{16}\.(?:webp|png)|images\/default-avatar\.png|storage\/avatars\/\d+\/[\w-]+\.(?:jpg|jpeg|png|webp))$/.test(source.slice(origin.length))) return Promise.resolve(null);
    const existing = pending.get(source);
    if (existing) return existing;
    const fs = wx.getFileSystemManager();
    if (!cleaned) {
        cleaned = true;
        try {
            for (const name of fs.readdirSync(wx.env.USER_DATA_PATH)) {
                if (/^mini-qa-media-[a-f0-9]+\.(?:webp|avif|jpg|jpeg|png)$/.test(name)) fs.unlinkSync(wx.env.USER_DATA_PATH + '/' + name);
            }
        } catch { /* 旧缓存清理失败不阻断展示，不触及其它文件。 */ }
    }
    let hash = 2166136261;
    for (let i = 0; i < source.length; i++) hash = Math.imul(hash ^ source.charCodeAt(i), 16777619);
    const path = wx.env.USER_DATA_PATH + '/mini-qa-media-' + (hash >>> 0).toString(16) + '.' + source.split('.').pop();
    const result = new Promise<string | null>(resolve => {
        wx.request<ArrayBuffer>({ url: source, responseType: 'arraybuffer', timeout: 10000,
            success(response) {
                if (response.statusCode !== 200 || !(response.data instanceof ArrayBuffer) || response.data.byteLength > 2 * 1024 * 1024 || apiOrigin() !== origin) { resolve(null); return; }
                fs.writeFile({ filePath: path, data: response.data, success() { resolve(path); }, fail() { resolve(null); } });
            }, fail() { resolve(null); } });
    });
    pending.set(source, result);
    void result.then(path => { if (!path) pending.delete(source); });
    return result;
}
