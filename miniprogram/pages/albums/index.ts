import { AlbumsPayload, AlbumItem } from '../../utils/albums';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: {
        dropdownOpen: false, dropdownOptions: [] as { name: string }[], dropdownValue: 0,
        dropdownAnchor: { left: 0, top: 0, width: 160, height: 44 }, dropdownKind: '', dropdownField: 0,
        theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100,
        query: '', appliedQuery: '', sort: '', sortIndex: 0, sortLabel: '默认排序', categories: {} as Record<string, number>,
        response: null as AlbumsPayload | null, items: [] as AlbumItem[],
        loading: false, moreBusy: false, error: '', moreError: '', reloadRequired: false,
        filterOpen: false, draft: {} as Record<string, number>,
        fields: [] as { slug: string; name: string; options: { id: number; name: string }[]; index: number }[],
        chips: [] as { key: string; label: string }[],
    },
    _selectTicket: 0, _ticket: 0, _request: null as ReturnType<typeof getJson<AlbumsPayload>> | null,
    onLoad() {
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height), capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { if (!this.data.response && !this.data.loading) void this.load(); },
    onHide() { this.closeDropdown(); this._ticket++; this._request?.abort(); this.setData({ loading: false, moreBusy: false }); },
    onUnload() { this._selectTicket++; this._ticket++; this._request?.abort(); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() { if (this.data.response?.albums.has_more && !this.data.loading && !this.data.moreBusy && !this.data.moreError) void this.load(true); },
    async load(more = false) {
        const ticket = ++this._ticket; this._request?.abort();
        const params: Record<string, string | number> = { q: this.data.appliedQuery, sort: this.data.sort, page: more ? this.data.response?.albums.next_page ?? 1 : 1 };
        if (more && this.data.response?.config_version !== undefined) params.config_version = this.data.response.config_version;
        if (more && this.data.response?.recommendation_version !== undefined) params.recommendation_version = this.data.response.recommendation_version;
        for (const [key, value] of Object.entries(this.data.categories)) if (value) params[`categories[${key}]`] = value;
        this.setData({ reloadRequired: false, loading: !more, moreBusy: more, error: '', moreError: '', ...(!more ? { items: [], response: null } : {}) });
        const request = getJson<AlbumsPayload>('/api/mini/v1/albums', params); this._request = request;
        try {
            const response = await request.promise; if (ticket !== this._ticket) return;
            if (response.schema_version !== 1) throw new RequestError('VERSION', '请更新小程序后重试。');
            const seen = new Set(this.data.items.map(item => item.slug));
            const items = more ? this.data.items.concat(response.albums.data.filter(item => !seen.has(item.slug))) : response.albums.data;
            const chips = this.data.appliedQuery ? [{ key: 'query', label: this.data.appliedQuery }] : [];
            for (const group of response.groups) {
                const item = group.children.find(child => child.id === this.data.categories[group.slug]);
                if (item) chips.push({ key: group.slug, label: item.name });
            }
            const sortIndex = Math.max(0, response.sorts.findIndex(sort => sort.value === response.filters.sort));
            this.setData({ sort: response.filters.sort, response, items, chips, sortIndex, sortLabel: response.sorts[sortIndex]?.label ?? '默认排序' });
        } catch (error) {
            if (ticket === this._ticket && error instanceof RequestError && error.code === '409') { this.setData({ moreError: '列表配置已更新，请重新加载后继续浏览。', reloadRequired: true }); return; }
            if (ticket === this._ticket && (!(error instanceof RequestError) || error.code !== 'ABORTED')) this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '相册暂时未能加载，请重试。' });
        } finally { if (ticket === this._ticket) this.setData({ loading: false, moreBusy: false }); }
    },
    input(event: WechatMiniprogram.Input) { this.setData({ query: event.detail.value.slice(0, 80) }); },
    search() { this.setData({ appliedQuery: this.data.query.trim() }); wx.hideKeyboard(); void this.load(); },
    scene(event: WechatMiniprogram.TouchEvent) {
        const categories = { ...this.data.categories }, id = Number(event.currentTarget.dataset.id);
        if (id) categories.scene = id; else delete categories.scene;
        this.setData({ categories }); void this.load();
    },
    sortChange(event: { detail: { value: string | number } }) {
        const sort = this.data.response?.sorts[Number(event.detail.value)];
        if (sort) { this.setData({ sort: sort.value }); void this.load(); }
    },
    openCategoryDropdown(event: WechatMiniprogram.TouchEvent) {
        const field = Number(event.currentTarget.dataset.index), group = this.data.fields[field];
        if (group) this.showDropdown('category-' + group.slug, group.options, group.index, 'filter', field);
    },
    openSortDropdown() {
        const sorts = (this.data.response?.sorts ?? []);
        this.showDropdown('sort-trigger', sorts.map(sort => ({ name: sort.label })), this.data.sortIndex, 'sort', 0);
    },
    showDropdown(id: string, options: { name: string }[], value: number, kind: string, field: number) {
        this.closeDropdown(); if (!options.length) return;
        const ticket = this._selectTicket;
        wx.createSelectorQuery().select('#' + id).boundingClientRect(rect => {
            if (!rect || Array.isArray(rect) || ticket !== this._selectTicket || (kind === 'filter' && !this.data.filterOpen)) return;
            this.setData({ dropdownOpen: true, dropdownOptions: options, dropdownValue: value, dropdownKind: kind, dropdownField: field,
                dropdownAnchor: { left: rect.left, top: rect.top, width: rect.width, height: rect.height } });
        }).exec();
    },
    closeDropdown() { this._selectTicket++; this.setData({ dropdownOpen: false }); },
    dropdownChange(event: WechatMiniprogram.CustomEvent<{ index: number }>) {
        const index = event.detail.index;
        if (!this.data.dropdownOpen || !Number.isInteger(index) || !this.data.dropdownOptions[index]) return;
        this.closeDropdown();
        if (this.data.dropdownKind === 'sort') this.sortChange({ detail: { value: index } });
        else this.filterChange({ currentTarget: { dataset: { index: this.data.dropdownField } }, detail: { value: index } });
    },
    openFilters() {
        this.closeDropdown();
        this.setData({ filterOpen: true, draft: { ...this.data.categories }, fields: (this.data.response?.groups ?? []).map(group => ({ slug: group.slug, name: group.name,
            options: [{ id: 0, name: '全部' + group.name }, ...group.children], index: Math.max(0, group.children.findIndex(child => child.id === this.data.categories[group.slug]) + 1) })) });
    },
    closeFilters() { this.closeDropdown(); this.setData({ filterOpen: false }); },
    filterChange(event: { currentTarget: { dataset: { index: number } }; detail: { value: string | number } }) {
        const index = Number(event.currentTarget.dataset.index), field = this.data.fields[index], selection = Number(event.detail.value);
        const option = field?.options[selection]; if (!option) return;
        const draft = { ...this.data.draft }; if (option.id) draft[field.slug] = option.id; else delete draft[field.slug];
        this.setData({ draft, [`fields[${index}].index`]: selection });
    },
    resetFilters() { this.setData({ draft: {}, fields: this.data.fields.map(field => ({ ...field, index: 0 })) }); },
    applyFilters() { this.setData({ categories: { ...this.data.draft }, filterOpen: false }); void this.load(); },
    clear() { this.setData({ query: '', appliedQuery: '', categories: {}, chips: [] }); void this.load(); },
    removeChip(event: WechatMiniprogram.TouchEvent) {
        const key = String(event.currentTarget.dataset.key), categories = { ...this.data.categories };
        if (key === 'query') this.setData({ query: '', appliedQuery: '' }); else { delete categories[key]; this.setData({ categories }); }
        void this.load();
    },
    retry() { void this.load(); }, retryMore() { void this.load(!this.data.reloadRequired); }, preventMove() {},
    openAlbum(event: WechatMiniprogram.TouchEvent) {
        const slug = String(event.currentTarget.dataset.slug);
        if (this.data.items.some(item => item.slug === slug)) wx.navigateTo({ url: '/pages/album/index?slug=' + encodeURIComponent(slug) });
    },
    navigate(event: WechatMiniprogram.TouchEvent) {
        const page = String(event.currentTarget.dataset.page);
        if (page === 'M05') { wx.navigateTo({ url: '/pages/me/index' }); return; }
        if (page === 'M04') { wx.navigateTo({ url: '/pages/topics/index' }); return; }
        if (page === 'M01') wx.reLaunch({ url: '/pages/home/index' });
        else if (page === 'M02') {
            const pages = getCurrentPages(), index = pages.findIndex(item => item.route === 'pages/gallery/index');
            if (index >= 0) wx.navigateBack({ delta: pages.length - index - 1 });
            else wx.redirectTo({ url: '/pages/gallery/index' });
        }
        else if (page !== 'M03') wx.showToast({ title: '该页面尚在开发中', icon: 'none' });
    },
    async imageError(event: WechatMiniprogram.ImageError) {
        const { index, src, fallback } = event.currentTarget.dataset, ticket = this._ticket;
        const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || !this.data.items[Number(index)]) return;
        this.setData({ [`items[${index}].image_url`]: local || (fallback && fallback !== src ? fallback : null), ...(local ? { [`items[${index}].fallback_url`]: null } : {}) });
    },
});
