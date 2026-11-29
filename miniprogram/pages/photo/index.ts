import { friendShare } from '../../utils/shares';
import { PhotoDetailPayload } from '../../utils/photo';
import { PhotoItem, waterfall } from '../../utils/home';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';
import { displayMedia } from '../../utils/display-media';
import { hasAccount, setInteraction } from '../../utils/interactions';
import { apiOrigin } from '../../utils/config';

Page({
    ignoreTap() {},
    data: {
        theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100,
        response: null as PhotoDetailPayload | null,
        columns: [[], []] as [PhotoItem[], PhotoItem[]],
        career: '', source: '', loading: false, error: '', unavailable: false,
        mediaBusy: false, mediaError: '',
        favorite: false, like: false, interactionReady: false, interactionBusy: false,
    },
    _id: '', _ticket: 0,
    _request: null as ReturnType<typeof getJson<PhotoDetailPayload>> | null,
    _media: null as ReturnType<typeof displayMedia> | null,
    _mediaTicket: 0,
    _interactionTicket: 0,
    _interactionOwner: '',
    interactionOwner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
    onShow() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(true); void this.loadInteraction(); },
    onHide() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(false); this._interactionTicket++; this.setData({ interactionBusy: false }); },
    async loadInteraction() {
        const ticket = ++this._interactionTicket;
        const owner = this.interactionOwner(); this._interactionOwner = owner;
        this.setData({ favorite: false, like: false, interactionReady: false });
        if (!this._id || !owner) return;
        try {
            const state = await getJson<{favorite: boolean; like: boolean}>('/api/mini/v1/auth/photos/' + this._id + '/interaction', {}, true).promise;
            if (ticket === this._interactionTicket && owner === this.interactionOwner() && typeof state.favorite === 'boolean' && typeof state.like === 'boolean') this.setData({ ...state, interactionReady: true });
        } catch { /* 公开图片仍可浏览，操作前必须重新核对本人状态。 */ }
    },
    async interact(event: WechatMiniprogram.TouchEvent) {
        const kind = String(event.currentTarget.dataset.kind);
        if ((kind !== 'favorite' && kind !== 'like') || this.data.interactionBusy) return;
        if (!hasAccount()) { wx.navigateTo({ url: '/pages/login/index' }); return; }
        if (!this.data.interactionReady || this._interactionOwner !== this.interactionOwner()) { await this.loadInteraction(); if (!this.data.interactionReady || this._interactionOwner !== this.interactionOwner()) { wx.showToast({ title: '状态未能读取，请稍后重试', icon: 'none' }); return; } }
        const active = !this.data[kind], ticket = ++this._interactionTicket;
        this.setData({ interactionBusy: true });
        try { await setInteraction(this._id, kind, active); if (ticket === this._interactionTicket) this.setData({ [kind]: active }); }
        catch (error) { if (ticket === this._interactionTicket) { this.setData({ interactionReady: false }); wx.showToast({ title: error instanceof Error ? error.message : '操作未确认，请刷新核对', icon: 'none' }); } }
        finally { if (ticket === this._interactionTicket) this.setData({ interactionBusy: false }); }
    },
    onLoad(options: Record<string, string | undefined>) {
        this._id = options.id ?? '';
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight,
            navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height),
            capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        void this.load();
    },
    onUnload() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(false); this._interactionTicket++; this._ticket++; this._request?.abort(); this._mediaTicket++; this._media?.cancel(); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() { this.selectComponent('#comments')?.more(); },
    scrollComments() { this.scrollReply(); },
    scrollReply() {
        const component = this.selectComponent('#comments'), ticket = this._ticket;
        if (!component) return;
        const query = component.createSelectorQuery();
        query.select('#comment-composer').boundingClientRect();
        query.selectViewport().scrollOffset();
        query.exec(result => {
            if (ticket !== this._ticket || !result[0] || !result[1]) return;
            wx.pageScrollTo({scrollTop:Math.max(0, result[0].top + result[1].scrollTop - this.data.top - this.data.navHeight - 16), duration:250});
        });
    },
    openCorrection() { this.selectComponent('#correction')?.open(); },
    async load() {
        this._mediaTicket++; this._media?.cancel();
        const ticket = ++this._ticket; this._request?.abort();
        this.setData({ response: null, columns: [[], []], loading: true, error: '', unavailable: false, mediaBusy: false, mediaError: '' });
        if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(this._id)) {
            this.setData({ loading: false, unavailable: true }); return;
        }
        const request = getJson<PhotoDetailPayload>('/api/mini/v1/photos/' + this._id); this._request = request;
        try {
            const response = await request.promise;
            if (ticket !== this._ticket) return;
            if (response.schema_version !== 1 || response.photo.id !== this._id) throw new RequestError('VERSION', '图片资料版本无效，请刷新后重试。');
            this.setData({ response, columns: waterfall(response.suggestions), career: response.photo.career_stages.join('、'), source: response.photo.source_platforms.join('、') });
        } catch (error) {
            if (ticket !== this._ticket || (error instanceof RequestError && error.code === 'ABORTED')) return;
            this.setData({ unavailable: error instanceof RequestError && error.code === '404', error: error instanceof Error ? error.message : '图片详情未能加载，请重试。' });
        } finally { if (ticket === this._ticket) this.setData({ loading: false }); }
    },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.reLaunch({ url: '/pages/home/index' }); },
    retry() { void this.load(); },
    openAlbum(event: WechatMiniprogram.TouchEvent) {
        const slug = String(event.currentTarget.dataset.slug);
        if (!this.data.response?.photo.albums.some(album => album.slug === slug)) return;
        const pages = getCurrentPages(), index = pages.findIndex(page => page.route === 'pages/album/index' && page.data.response?.album?.slug === slug);
        if (index >= 0) wx.navigateBack({ delta: pages.length - index - 1 });
        else wx.navigateTo({ url: '/pages/album/index?slug=' + encodeURIComponent(slug) });
    },
    async preview() {
        if (this.data.mediaBusy || !this.data.response || this.data.unavailable) return;
        const ticket = ++this._mediaTicket;
        this.setData({ mediaBusy: true, mediaError: '' });
        const operation = displayMedia(this._id); this._media = operation;
        try {
            const filePath = await operation.promise;
            if (ticket !== this._mediaTicket) return;
            await new Promise<void>((resolve, reject) => wx.previewImage({ current: filePath, urls: [filePath], showmenu: false, success: () => resolve(), fail: reject }));
        } catch (error) {
            if (ticket !== this._mediaTicket || (error instanceof RequestError && error.code === 'ABORTED')) return;
            const message = error instanceof Error ? error.message : String((error as { errMsg?: string })?.errMsg || '');
            if (error instanceof RequestError && error.code === '404') {
                this.setData({ response: null, columns: [[], []], unavailable: true });
            } else if (!/cancel/i.test(message)) {
                this.setData({ mediaError: error instanceof RequestError ? error.message : '预览未能打开，请稍后重试。' });
                wx.showToast({ title: '预览未能打开', icon: 'none' });
            }
        } finally { if (ticket === this._mediaTicket) this.setData({ mediaBusy: false }); }
    },
    openPhoto(event: WechatMiniprogram.TouchEvent) {
        const id = String(event.currentTarget.dataset.id);
        if (this.data.response?.suggestions.some(item => item.id === id)) wx.redirectTo({ url: '/pages/photo/index?id=' + encodeURIComponent(id) });
    },
    copyright() { wx.navigateTo({ url: '/pages/about/index?section=contact' }); },
    pending(event: WechatMiniprogram.TouchEvent) { wx.showToast({ title: String(event.currentTarget.dataset.message || '该功能尚在开发中'), icon: 'none' }); },
    async imageError(event: WechatMiniprogram.ImageError) {
        const { key, src, fallback } = event.currentTarget.dataset; const ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || !this.data.response) return;
        this.setData({ [String(key)]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [String(key).replace(/image_url$/, 'fallback_url')]: null } : {}) });
    },
    onShareAppMessage() { return friendShare('photo', this._id, this.data.response?.photo.title || '球王影像'); },
});
