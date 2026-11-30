import { getJson } from '../../utils/request';
import { HomePayload } from '../../utils/home';

Page({
    data: { src: '', error: '', loading: true, theme: 'dark' },
    _url: '', _active: true, _ticket: 0,
    _request: null as ReturnType<typeof getJson<HomePayload>> | null,
    onLoad(options: Record<string, string | undefined>) {
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        try { this._url = options.url?.startsWith('https://') ? options.url : decodeURIComponent(options.url || ''); }
        catch { this._url = ''; }
        void this.load();
    },
    onUnload() { this._active = false; this._ticket++; this._request?.abort(); },
    async load() {
        const ticket = ++this._ticket;
        this._request?.abort();
        this.setData({ src: '', error: '', loading: true });
        this._request = getJson<HomePayload>('/api/mini/v1/home');
        try {
            const home = await this._request.promise;
            if (!this._active || ticket !== this._ticket) return;
            // 只打开当前公开首页配置过的去向，不能通过页面参数打开任意网页。
            const allowed = [...home.shortcuts, ...home.banners].some(item => item.target?.page === 'WEB' && item.target.url === this._url);
            if (!allowed || !this._url.startsWith('https://')) throw new Error('外部网页未配置或已停用。');
            this.setData({ src: this._url, loading: false });
        } catch {
            if (this._active && ticket === this._ticket) this.setData({ loading: false, error: '网页暂时无法打开，请返回首页重试。' });
        }
    },
    failed() { this.setData({ src: '', loading: false, error: '网页暂时无法打开，请返回首页重试。' }); },
});
