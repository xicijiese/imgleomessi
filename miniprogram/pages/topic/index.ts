import { friendShare } from '../../utils/shares';
import { TopicDetailPayload, TopicPhoto } from '../../utils/topic';
import { AlbumItem } from '../../utils/albums';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: {
        theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100,
        response: null as TopicDetailPayload | null, items: [] as AlbumItem[],
        photos: [] as TopicPhoto[], activeTab: 'albums' as 'albums' | 'photos',
        loading: false, moreBusy: false, error: '', moreError: '', reloadRequired: false, unavailable: false, descriptionOpen: false,
    },
    _slug: '', _ticket: 0, _request: null as ReturnType<typeof getJson<TopicDetailPayload>> | null,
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
    onReachBottom() { if (this.data.response?.[this.data.activeTab]?.has_more && !this.data.loading && !this.data.moreBusy && !this.data.moreError) void this.load(true); },
    async load(more = false) {
        const ticket = ++this._ticket; this._request?.abort();
        const tab = this.data.activeTab, previous = this.data.response;
        this.setData({ reloadRequired: false, loading: !more, moreBusy: more, error: '', moreError: '', unavailable: false, ...(!more ? { response: null, items: [], photos: [] } : {}) });
        if (!this._slug || this._slug.length > 190 || /[\/\\?#]/.test(this._slug)) { this.setData({ loading: false, moreBusy: false, unavailable: true }); return; }
        const request = getJson<TopicDetailPayload>('/api/mini/v1/topics/' + encodeURIComponent(this._slug), {
            page: more ? (tab === 'albums' ? previous?.albums.next_page : previous?.albums.page) ?? 1 : 1,
            photo_page: more ? (tab === 'photos' ? previous?.photos?.next_page : previous?.photos?.page) ?? 1 : 1,
            ...(more && previous?.config_version !== undefined ? { config_version: previous.config_version } : {}),
        });
        this._request = request;
        try {
            const response = await request.promise; if (ticket !== this._ticket) return;
            if (response.schema_version !== 1 || response.topic.slug !== this._slug) throw new RequestError('VERSION', '专题资料无效，请刷新后重试。');
            const seen = new Set(this.data.items.map(item => item.slug));
            const seenPhotos = new Set(this.data.photos.map(item => item.id));
            this.setData({ response,
                items: more ? (tab === 'albums' ? this.data.items.concat(response.albums.data.filter(item => !seen.has(item.slug))) : this.data.items) : response.albums.data,
                photos: more ? (tab === 'photos' ? this.data.photos.concat((response.photos?.data ?? []).filter(item => !seenPhotos.has(item.id))) : this.data.photos) : response.photos?.data ?? [],
                ...(!more && response.topic.count === 0 && (response.topic.photo_count ?? 0) > 0 ? { activeTab: 'photos' as const } : {}),
            });
        } catch (error) {
            if (ticket === this._ticket && error instanceof RequestError && error.code === '409') { this.setData({ moreError: '列表配置已更新，请重新加载后继续浏览。', reloadRequired: true }); return; }
            if (ticket !== this._ticket || (error instanceof RequestError && error.code === 'ABORTED')) return;
            if (error instanceof RequestError && error.code === '404') this.setData({ response: null, items: [], photos: [], unavailable: true });
            else this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '专题暂时未能加载，请重试。' });
        } finally { if (ticket === this._ticket) this.setData({ loading: false, moreBusy: false }); }
    },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.reLaunch({ url: '/pages/topics/index' }); },
    retry() { void this.load(); }, retryMore() { void this.load(!this.data.reloadRequired); },
    toggleDescription() { this.setData({ descriptionOpen: !this.data.descriptionOpen }); },
    switchTab(event: WechatMiniprogram.TouchEvent) {
        const tab = event.currentTarget.dataset.tab;
        if ((tab !== 'albums' && tab !== 'photos') || tab === this.data.activeTab) return;
        this._ticket++; this._request?.abort();
        this.setData({ activeTab: tab, moreBusy: false, moreError: this.data.reloadRequired ? '列表配置已更新，请重新加载后继续浏览。' : '' });
    },
    openPhoto(event: WechatMiniprogram.TouchEvent) {
        const id = String(event.currentTarget.dataset.id);
        if (this.data.photos.some(item => item.id === id)) wx.navigateTo({ url: '/pages/photo/index?id=' + encodeURIComponent(id) });
    },
    async photoError(event: WechatMiniprogram.ImageError) {
        const { index, src, fallback } = event.currentTarget.dataset, ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || this.data.photos[Number(index)]?.image_url !== src) return;
        this.setData({ [`photos[${index}].image_url`]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [`photos[${index}].fallback_url`]: null } : {}) });
    },
    openAlbum(event: WechatMiniprogram.TouchEvent) {
        const slug = String(event.currentTarget.dataset.slug);
        if (this.data.items.some(item => item.slug === slug)) wx.navigateTo({ url: '/pages/album/index?slug=' + encodeURIComponent(slug) });
    },
    async coverError() {
        const topic = this.data.response?.topic, ticket = this._ticket;
        if (!topic?.image_url) return;
        const local = await localPreviewImage(topic.image_url);
        if (ticket !== this._ticket) return;
        this.setData({ 'response.topic.image_url': local || (topic.fallback_url !== topic.image_url ? topic.fallback_url : null), ...(local ? { 'response.topic.fallback_url': null } : {}) });
    },
    async imageError(event: WechatMiniprogram.ImageError) {
        const { index, src, fallback } = event.currentTarget.dataset, ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || !this.data.items[Number(index)]) return;
        this.setData({ [`items[${index}].image_url`]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [`items[${index}].fallback_url`]: null } : {}) });
    },
    onShareAppMessage() { return friendShare('topic', this._slug, this.data.response?.topic.title || '球王影像'); },
});
