import { TopicsPayload, TopicItem } from '../../utils/topics';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, query: '', appliedQuery: '', response: null as TopicsPayload | null,
        items: [] as TopicItem[], loading: false, moreBusy: false, error: '', moreError: '', reloadRequired: false },
    _ticket: 0, _request: null as ReturnType<typeof getJson<TopicsPayload>> | null,
    onLoad() {
        const system = wx.getWindowInfo(), capsule = wx.getMenuButtonBoundingClientRect();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height), capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { if (!this.data.response && !this.data.loading) void this.load(); },
    onHide() { this._ticket++; this._request?.abort(); this.setData({ loading: false, moreBusy: false }); },
    onUnload() { this._ticket++; this._request?.abort(); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() { if (this.data.response?.topics.has_more && !this.data.loading && !this.data.moreBusy && !this.data.moreError) void this.load(true); },
    async load(more = false) {
        const ticket = ++this._ticket; this._request?.abort();
        const page = more ? this.data.response?.topics.next_page ?? 1 : 1;
        this.setData({ reloadRequired: false, loading: !more, moreBusy: more, error: '', moreError: '', ...(!more ? { response: null, items: [] } : {}) });
        const request = getJson<TopicsPayload>('/api/mini/v1/topics', { q: this.data.appliedQuery, page, ...(more && this.data.response?.config_version !== undefined ? { config_version: this.data.response.config_version } : {}), ...(more && this.data.response?.recommendation_version !== undefined ? { recommendation_version: this.data.response.recommendation_version } : {}) }); this._request = request;
        try {
            const response = await request.promise; if (ticket !== this._ticket) return;
            if (response.schema_version !== 1) throw new RequestError('VERSION', '请更新小程序后重试。');
            const seen = new Set(this.data.items.map(item => item.slug));
            this.setData({ response, items: more ? this.data.items.concat(response.topics.data.filter(item => !seen.has(item.slug))) : response.topics.data });
        } catch (error) {
            if (ticket === this._ticket && error instanceof RequestError && error.code === '409') { this.setData({ moreError: '列表配置已更新，请重新加载后继续浏览。', reloadRequired: true }); return; }
            if (ticket === this._ticket && (!(error instanceof RequestError) || error.code !== 'ABORTED')) this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '专题暂时未能加载，请重试。' });
        } finally { if (ticket === this._ticket) this.setData({ loading: false, moreBusy: false }); }
    },
    input(event: WechatMiniprogram.Input) { this.setData({ query: event.detail.value.slice(0, 80) }); },
    search() { this.setData({ appliedQuery: this.data.query.trim() }); wx.hideKeyboard(); void this.load(); },
    clear() { this.setData({ query: '', appliedQuery: '' }); void this.load(); },
    retry() { void this.load(); }, retryMore() { void this.load(!this.data.reloadRequired); },
    openTopic(event: WechatMiniprogram.TouchEvent) {
        const slug = String(event.currentTarget.dataset.slug);
        if (this.data.items.some(item => item.slug === slug)) wx.navigateTo({ url: '/pages/topic/index?slug=' + encodeURIComponent(slug) });
    },
    navigate(event: WechatMiniprogram.TouchEvent) {
        const page = String(event.currentTarget.dataset.page);
        if (page === 'M05') { wx.navigateTo({ url: '/pages/me/index' }); return; }
        const routes: Record<string, string> = { M01: '/pages/home/index', M02: '/pages/gallery/index', M03: '/pages/albums/index' };
        if (routes[page]) wx.reLaunch({ url: routes[page] });
        else if (page !== 'M04') wx.showToast({ title: '该页面尚在开发中', icon: 'none' });
    },
    async imageError(event: WechatMiniprogram.ImageError) {
        const { index, src, fallback } = event.currentTarget.dataset, ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || !this.data.items[Number(index)]) return;
        this.setData({ [`items[${index}].image_url`]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [`items[${index}].fallback_url`]: null } : {}) });
    },
});
