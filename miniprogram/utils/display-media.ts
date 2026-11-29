import { PhotoItem } from './home';
import { getJson, RequestError } from './request';

// 每次操作重新核对公开状态；只使用服务端返回的展示图，不接受页面传入任意URL。
export function displayMedia(id: string): { promise: Promise<string>; cancel: () => void } {
    const request = getJson<PhotoItem & { schema_version: number }>('/api/mini/v1/photos/' + encodeURIComponent(id) + '/media');
    let download: WechatMiniprogram.DownloadTask | undefined;
    let cancelled = false;
    const check = () => { if (cancelled) throw new RequestError('ABORTED', '操作已取消。'); };
    const promise = (async () => {
        const media = await request.promise;
        check();
        if (media.schema_version !== 1 || media.id !== id) throw new RequestError('VERSION', '展示图资料无效，请刷新后重试。');
        // 原生媒体操作优先使用已有兼容展示图；图片信息接口在工具中可能拒绝可正常预览的WebP，不能据此拦截。
        const urls = [...new Set([media.fallback_url, media.image_url].filter((url): url is string => !!url))];
        for (const url of urls) {
            check();
            try {
                const path = await new Promise<string>((resolve, reject) => {
                    download = wx.downloadFile({ url, timeout: 10000,
                        success: result => result.statusCode === 200 && result.tempFilePath ? resolve(result.tempFilePath) : reject(new Error('下载失败')),
                        fail: () => reject(new Error('下载失败')) });
                });
                check();
                return path;
            } catch { check(); }
        }
        throw new RequestError('IMAGE', '展示图未能加载，请稍后重试。');
    })();
    return { promise, cancel() { cancelled = true; request.abort(); download?.abort(); } };
}
