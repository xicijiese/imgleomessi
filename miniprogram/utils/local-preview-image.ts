import { apiOrigin } from './config';

// 仅用于本地开发：原生图片组件拒绝HTTP时，通过局域网下载API读取展示图。
const cached = new Map<string, Promise<string | null>>();
const waiting: (() => void)[] = [];
let active = 0;

function drain() {
    while (active < 4 && waiting.length) waiting.shift()?.();
}

export function localPreviewImage(url: string): Promise<string | null> {
    const origin = apiOrigin();
    if (
        wx.getAccountInfoSync().miniProgram.envVersion !== 'develop' ||
        !origin.startsWith('http://') ||
        !url.startsWith(origin + '/storage/') ||
        !/^(photos\/derived\/[-a-zA-Z0-9]+\/(display|thumbnail)\.(webp|avif|jpg|png)|settings\/mini-shortcuts\/[0-9a-f-]{36}\.webp)$/.test(
            url.slice((origin + '/storage/').length),
        )
    ) return Promise.resolve(null);

    const existing = cached.get(url);
    if (existing) return existing;
    const result = new Promise<string | null>((resolve) => {
        waiting.push(() => {
            active++;
            wx.downloadFile({
                url,
                timeout: 10000,
                success(response) {
                    if (response.statusCode === 200 && response.tempFilePath)
                        resolve(response.tempFilePath);
                    else {
                        cached.delete(url);
                        resolve(null);
                    }
                },
                fail() {
                    cached.delete(url);
                    resolve(null);
                },
                complete() {
                    active--;
                    drain();
                },
            });
        });
    });
    cached.set(url, result);
    drain();
    return result;
}
