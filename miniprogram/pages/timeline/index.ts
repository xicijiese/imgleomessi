import { TimelinePayload, TimelinePhoto, TimelineAlbum } from '../../utils/timeline';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, query: '', appliedQuery: '', year: null as number | null, month: null as number | null,
        sort: 'event_desc', sortLabel: '事件日期新到旧', response: null as TimelinePayload | null, items: [] as TimelinePhoto[], albums: [] as TimelineAlbum[],
        loading: false, moreBusy: false, error: '', moreError: '', dropdownOpen: false, dropdownOptions: [] as { name: string }[], dropdownValue: 0,
        dropdownKind: '', dropdownAnchor: { left: 0, top: 0, width: 0, height: 0 } },
    _ticket: 0, _selectTicket: 0, _request: null as ReturnType<typeof getJson<TimelinePayload>> | null,
    onLoad() {
        const system = wx.getWindowInfo(), capsule = wx.getMenuButtonBoundingClientRect();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height), capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { if (!this.data.response && !this.data.loading) void this.load(); },
    onHide() { this.closeDropdown(); this._ticket++; this._request?.abort(); this.setData({ loading: false, moreBusy: false }); },
    onUnload() { this._selectTicket++; this._ticket++; this._request?.abort(); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() { if (this.data.response?.photos.has_more && !this.data.loading && !this.data.moreBusy && !this.data.moreError) void this.load(true); },
    async load(more = false) {
        const ticket = ++this._ticket; this._request?.abort();
        const page = more ? this.data.response?.photos.next_page ?? 1 : 1;
        this.setData({ loading: !more, moreBusy: more, error: '', moreError: '', ...(!more ? { response: null, items: [], albums: [] } : {}) });
        const request = getJson<TimelinePayload>('/api/mini/v1/timeline', { ...(this.data.year ? { year: this.data.year } : {}), ...(this.data.month ? { month: this.data.month } : {}), q: this.data.appliedQuery, sort: this.data.sort, page });
        this._request = request;
        try {
            const response = await request.promise; if (ticket !== this._ticket) return;
            if (response.schema_version !== 1) throw new RequestError('VERSION', '请更新小程序后重试。');
            const seen = new Set(this.data.items.map(item => item.id));
            this.setData({ response, year: response.year, month: response.month, albums: response.albums,
                sortLabel: response.sorts.find(item => item.value === this.data.sort)?.label || '事件日期新到旧',
                items: more ? this.data.items.concat(response.photos.data.filter(item => !seen.has(item.id))) : response.photos.data });
        } catch (error) {
            if (ticket === this._ticket && (!(error instanceof RequestError) || error.code !== 'ABORTED')) this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '时间线暂时未能加载，请重试。' });
        } finally { if (ticket === this._ticket) this.setData({ loading: false, moreBusy: false }); }
    },
    reset() { this.closeDropdown(); wx.pageScrollTo({ scrollTop: 0, duration: 0 }); void this.load(); },
    input(event: WechatMiniprogram.Input) { this.setData({ query: event.detail.value.slice(0, 80) }); },
    search() { this.setData({ appliedQuery: this.data.query.trim() }); wx.hideKeyboard(); this.reset(); },
    clear() { this.setData({ query: '', appliedQuery: '' }); this.reset(); },
    monthChange(event: WechatMiniprogram.TouchEvent) {
        const month = Number(event.currentTarget.dataset.month) || null;
        if (month !== null && !this.data.response?.months.some(item => item.month === month)) return;
        if (month === this.data.month) return;
        this.setData({ month }); this.reset();
    },
    openYear() { const years = this.data.response?.years ?? []; this.showDropdown('year-trigger', years.map(item => ({ name: item.year + '年' })), years.findIndex(item => item.year === this.data.year), 'year'); },
    openSort() { const sorts = this.data.response?.sorts ?? []; this.showDropdown('sort-trigger', sorts.map(item => ({ name: item.label })), sorts.findIndex(item => item.value === this.data.sort), 'sort'); },
    showDropdown(id: string, options: { name: string }[], value: number, kind: string) {
        this.closeDropdown(); if (!options.length) return;
        const ticket = this._selectTicket;
        wx.createSelectorQuery().select('#' + id).boundingClientRect(rect => {
            if (!rect || Array.isArray(rect) || ticket !== this._selectTicket) return;
            this.setData({ dropdownOpen: true, dropdownOptions: options, dropdownValue: value, dropdownKind: kind, dropdownAnchor: { left: rect.left, top: rect.top, width: rect.width, height: rect.height } });
        }).exec();
    },
    closeDropdown() { this._selectTicket++; this.setData({ dropdownOpen: false }); },
    dropdownChange(event: WechatMiniprogram.CustomEvent<{ index: number }>) {
        const index = event.detail.index;
        if (!this.data.dropdownOpen || !Number.isInteger(index) || !this.data.dropdownOptions[index]) return;
        const response = this.data.response;
        if (this.data.dropdownKind === 'year' && response?.years[index]) this.setData({ year: response.years[index].year, month: null });
        else if (response?.sorts[index]) this.setData({ sort: response.sorts[index].value });
        this.reset();
    },
    retry() { void this.load(); }, retryMore() { void this.load(true); },
    openPhoto(event: WechatMiniprogram.TouchEvent) { const id = String(event.currentTarget.dataset.id); if (this.data.items.some(item => item.id === id)) wx.navigateTo({ url: '/pages/photo/index?id=' + encodeURIComponent(id) }); },
    openAlbum(event: WechatMiniprogram.TouchEvent) { const slug = String(event.currentTarget.dataset.slug); if (this.data.albums.some(item => item.slug === slug)) wx.navigateTo({ url: '/pages/album/index?slug=' + encodeURIComponent(slug) }); },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.reLaunch({ url: '/pages/home/index' }); },
    async imageError(event: WechatMiniprogram.ImageError) {
        const { index, src, fallback, kind } = event.currentTarget.dataset, ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null, field = kind === 'album' ? 'albums' : 'items';
        if (ticket !== this._ticket || !this.data[field][Number(index)]) return;
        this.setData({ [`${field}[${index}].image_url`]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [`${field}[${index}].fallback_url`]: null } : {}) });
    },
});
