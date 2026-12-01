import { friendShare } from '../../utils/shares';
import { HomePayload, PhotoItem, SocialDialog, Target, waterfall } from '../../utils/home';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: {
        home: null as HomePayload | null,
        columns: [[], []] as [PhotoItem[], PhotoItem[]],
        loading: false,
        error: '',
        moreError: '',
        visible: false,
        menuBusy: false,
        theme: 'dark',
        shortcutIcons: {
            M02: 'image', M03: 'images', M04: 'layout-grid',
            M06: 'image', M08: 'layout-grid', M25: 'info',
            recruit: 'users-round', M26: 'history',
        } as Record<string, string>,
        top: 24,
        navHeight: 44,
        capsuleWidth: 100,
        notice: null as { title: string; body: string } | null,
        social: null as SocialDialog | null,
    },
    _request: null as ReturnType<typeof getJson<HomePayload>> | null,
    _ticket: 0,
    _retryMore: false,
    _retryCategory: undefined as number | undefined,
    onLoad() {
        let saved: unknown;
        try { saved = wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme'); } catch { /* 配色读取失败仍保持页面可用。 */ }
        this.applyTheme(saved === 'light' ? 'light' : 'dark');
        const capsule = wx.getMenuButtonBoundingClientRect();
        const system = wx.getWindowInfo();
        this.setData({
            top: system.statusBarHeight,
            navHeight: Math.max(
                44,
                (capsule.top - system.statusBarHeight) * 2 + capsule.height,
            ),
            capsuleWidth: system.windowWidth - capsule.left + 8,
        });
    },
    onShow() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(true);
        this.setData({ visible: true });
        if (!this.data.loading)
            void this.load(false, this.data.home?.selected_category_id);
    },
    applyTheme(theme: string) {
        this.setData({ theme });
        const backgroundColor = theme === 'dark' ? '#171717' : '#fffdf7';
        wx.setNavigationBarColor({
            frontColor: theme === 'dark' ? '#ffffff' : '#000000',
            backgroundColor,
        });
        wx.setBackgroundColor({ backgroundColor });
    },
    onHide() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(false);
        this._ticket++;
        this._request?.abort();
        this.setData({ visible: false, loading: false, menuBusy: false, notice: null, social: null });
    },
    onUnload() { if (typeof getApp === 'function') getApp().globalData?.shareVisitVisibility?.(false);
        this._ticket++;
        this._request?.abort();
    },
    onPullDownRefresh() {
        void this.load(false, this.data.home?.selected_category_id).finally(
            () => wx.stopPullDownRefresh(),
        );
    },
    onReachBottom() {
        if (
            this.data.home?.photos.has_more &&
            !this.data.menuBusy &&
            !this.data.loading &&
            !this.data.moreError
        )
            void this.load(true);
    },
    async load(more = false, category?: number) {
        const ticket = ++this._ticket;
        this._request?.abort();
        const previous = this.data.home;
        this._retryMore = more;
        this._retryCategory = category;
        this.setData({
            loading: !previous,
            menuBusy: Boolean(previous),
            error: '',
            moreError: '',
        });
        const params: Record<string, string | number> = {};
        if (category !== undefined) params.category_id = category;
        else if (more && previous)
            params.category_id = previous.selected_category_id;
        if (more && previous?.photos.next_cursor)
            params.cursor = previous.photos.next_cursor;
        const request = getJson<HomePayload>('/api/mini/v1/home', params);
        this._request = request;
        try {
            const home = await request.promise;
            if (ticket !== this._ticket) return;
            if (home.schema_version !== 1)
                throw new RequestError('VERSION', '请更新小程序后重试。');
            if (more && previous) {
                const seen = new Set(
                    previous.photos.data.map((item) => item.id),
                );
                home.photos.data = previous.photos.data.concat(
                    home.photos.data.filter((item) => !seen.has(item.id)),
                );
            }
            let saved: unknown;
            try { saved = wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme'); } catch { /* 配色读取失败仍保持页面可用。 */ }
            const theme =
                saved === 'light' || saved === 'dark'
                    ? saved
                    : home.default_theme;
            this.setData({ home, columns: waterfall(home.photos.data) });
            this.applyTheme(theme);
        } catch (error) {
            if (
                ticket === this._ticket &&
                (!(error instanceof RequestError) || error.code !== 'ABORTED')
            ) {
                const message =
                    error instanceof Error
                        ? error.message
                        : '内容加载失败，请重试。';
                if (error instanceof RequestError && error.code === '422') {
                    this._retryMore = false;
                    this._retryCategory = undefined;
                }
                if (previous) this.setData({ moreError: message });
                else this.setData({ error: message });
            }
        } finally {
            if (ticket === this._ticket)
                this.setData({ loading: false, menuBusy: false });
        }
    },
    retry() {
        void this.load();
    },
    retryMore() {
        void this.load(this._retryMore, this._retryCategory);
    },
    changeMenu(event: WechatMiniprogram.TouchEvent) {
        void this.load(false, Number(event.currentTarget.dataset.id));
    },
    showNotice(event: WechatMiniprogram.TouchEvent) {
        this.setData({
            notice:
                this.data.home?.notices[
                    Number(event.currentTarget.dataset.index)
                ] ?? null,
        });
    },
    closeNotice() {
        this.setData({ notice: null });
    },
    preventMove() {},
    async shortcutIconError(event: WechatMiniprogram.ImageError) {
        const index = Number(event.currentTarget.dataset.index);
        const failed = event.currentTarget.dataset.src as string;
        const ticket = this._ticket;
        if (!Number.isInteger(index) || this.data.home?.shortcuts[index]?.icon_url !== failed) return;
        const local = await localPreviewImage(failed);
        if (ticket !== this._ticket || !this.data.visible || this.data.home?.shortcuts[index]?.icon_url !== failed) return;
        this.setData({ [`home.shortcuts[${index}].icon_url`]: local });
    },
    async imageError(event: WechatMiniprogram.ImageError) {
        const key = String(event.currentTarget.dataset.key);
        const fallback = event.currentTarget.dataset.fallback as
            | string
            | undefined;
        const failed = event.currentTarget.dataset.src as string | undefined;
        const ticket = this._ticket;
        if (failed) {
            const local = await localPreviewImage(failed);
            if (ticket !== this._ticket || !this.data.visible) return;
            if (local) {
                this.setData({
                    [key]: local,
                    [key.replace(/image_url$/, 'fallback_url')]: null,
                });
                return;
            }
        }
        this.setData({
            [key]: fallback && fallback !== failed ? fallback : null,
        });
    },
    openTarget(event: WechatMiniprogram.TouchEvent) {
        const target = event.currentTarget.dataset.target as Target | undefined;
        if (!target) return;
        if (target.page === 'SOCIAL' && target.dialog) {
            this.setData({ social: target.dialog, notice: null });
            return;
        }
        if (target.page === 'WEB' && target.url) { wx.navigateTo({ url: '/pages/web/index?url=' + encodeURIComponent(target.url) }); return; }
        if (target?.page === 'M09') { wx.navigateTo({ url: '/pages/login/index' }); return; }
        if (target?.page === 'M05') { wx.navigateTo({ url: '/pages/me/index' }); return; }
        if (target?.page === 'M10') { wx.navigateTo({ url: '/pages/bind/index' }); return; }
        if (target?.page === 'M01') return;
        if (target?.page === 'M25') { wx.navigateTo({ url: '/pages/about/index?section=' + (target.section === 'recruit' ? 'recruit' : 'about') }); return; }
        if (target?.page === 'M26') { wx.navigateTo({ url: '/pages/timeline/index' }); return; }
        if (target?.page === 'M08' && target.id) { wx.navigateTo({ url: '/pages/topic/index?slug=' + encodeURIComponent(target.id) }); return; }
        if (target?.page === 'M04') { wx.navigateTo({ url: '/pages/topics/index' }); return; }
        if (target?.page === 'M03') { wx.navigateTo({ url: '/pages/albums/index' }); return; }
        if (target?.page === 'M06' && target.id) {
            wx.navigateTo({ url: '/pages/photo/index?id=' + encodeURIComponent(target.id) });
            return;
        }
        if (target?.page === 'M02') {
            wx.navigateTo({ url: '/pages/gallery/index' });
            return;
        }
        // 逐页接入正式路由，不创建空页面，也不把未实现目标跳到WEB。
        wx.showToast({ title: '该页面尚在开发中', icon: 'none' });
    },
    closeSocial() { this.setData({ social: null }); },
    copySocial(event: WechatMiniprogram.TouchEvent) {
        const item = this.data.social?.items[Number(event.currentTarget.dataset.index)];
        if (!item?.account) return;
        wx.setClipboardData({
            data: item.account,
            success: () => { if (this.data.visible && this.data.social) wx.showToast({ title: '已复制', icon: 'success' }); },
            fail: () => { if (this.data.visible && this.data.social) wx.showToast({ title: '复制失败，请重试', icon: 'none' }); },
        });
    },
    socialIconError(event: WechatMiniprogram.ImageError) {
        const index = Number(event.currentTarget.dataset.index);
        if (this.data.social?.items[index]) this.setData({ [`social.items[${index}].icon_url`]: null });
    },
    search(event: WechatMiniprogram.InputConfirm) {
        wx.navigateTo({ url: '/pages/gallery/index?q=' + encodeURIComponent(event.detail.value.trim().slice(0, 80)) });
    },
    onShareAppMessage() { return friendShare('home', 'home', '球王影像 · 留住值得回看的真实瞬间'); },
});
