import { friendShare } from '../../utils/shares';
import { AlbumDetailPayload } from '../../utils/album';
import { PhotoItem } from '../../utils/home';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: {
        theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100,
        response: null as AlbumDetailPayload | null, items: [] as PhotoItem[],
        loading: false, moreBusy: false, error: '', moreError: '', reloadRequired: false, unavailable: false,
    },
    _slug: '', _ticket: 0, _request: null as ReturnType<typeof getJson<AlbumDetailPayload>> | null,
    onLoad(options: Record<string, string | undefined>) {
        this._slug = options.slug ?? '';
        try { this._slug = decodeURIComponent(this._slug); } catch { /* 非编码名称按原值查找。 */ }
        const system = wx.getWindowInfo(), capsule = wx.getMenuButtonBoundingClientRect();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height), capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(true); if (!this.data.response && !this.data.loading) void this.load(); },
    onHide() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(false); this._ticket++; this._request?.abort(); this.setData({ loading: false, moreBusy: false }); },
    onUnload() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(false); this._ticket++; this._request?.abort(); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() { if (this.data.response?.photos.has_more && !this.data.loading && !this.data.moreBusy && !this.data.moreError) void this.load(true); },
    async load(more = false) {
        const ticket = ++this._ticket; this._request?.abort();
        this.setData({ reloadRequired: false, loading: !more, moreBusy: more, error: '', moreError: '', unavailable: false, ...(!more ? { response: null, items: [] } : {}) });
        if (!this._slug || this._slug.length > 190 || /[\/\\?#]/.test(this._slug)) { this.setData({ loading: false, moreBusy: false, unavailable: true }); return; }
        const request = getJson<AlbumDetailPayload>('/api/mini/v1/albums/' + encodeURIComponent(this._slug), { page: more ? this.data.response?.photos.next_page ?? 1 : 1, ...(more && this.data.response?.config_version !== undefined ? { config_version: this.data.response.config_version } : {}) });
        this._request = request;
        try {
            const response = await request.promise; if (ticket !== this._ticket) return;
            if (response.schema_version !== 1 || response.album.slug !== this._slug) throw new RequestError('VERSION', '相册资料无效，请刷新后重试。');
            const seen = new Set(this.data.items.map(item => item.id));
            this.setData({ response, items: more ? this.data.items.concat(response.photos.data.filter(item => !seen.has(item.id))) : response.photos.data });
        } catch (error) {
            if (ticket === this._ticket && error instanceof RequestError && error.code === '409') { this.setData({ moreError: '列表配置已更新，请重新加载后继续浏览。', reloadRequired: true }); return; }
            if (ticket !== this._ticket || (error instanceof RequestError && error.code === 'ABORTED')) return;
            if (error instanceof RequestError && error.code === '404') this.setData({ response: null, items: [], unavailable: true });
            else this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '相册暂时未能加载，请重试。' });
        } finally { if (ticket === this._ticket) this.setData({ loading: false, moreBusy: false }); }
    },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.reLaunch({ url: '/pages/albums/index' }); },
    retry() { void this.load(); }, retryMore() { void this.load(!this.data.reloadRequired); },
    openPhoto(event: WechatMiniprogram.TouchEvent) {
        const id = String(event.currentTarget.dataset.id);
        if (this.data.items.some(item => item.id === id)) wx.navigateTo({ url: '/pages/photo/index?id=' + encodeURIComponent(id) + '&album=' + encodeURIComponent(this._slug) });
    },
    async imageError(event: WechatMiniprogram.ImageError) {
        const { index, src, fallback } = event.currentTarget.dataset, ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || !this.data.items[Number(index)]) return;
        this.setData({ [`items[${index}].image_url`]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [`items[${index}].fallback_url`]: null } : {}) });
    },
    onShareAppMessage() { return friendShare('album', this._slug, this.data.response?.album.title || '球王影像'); },
});
