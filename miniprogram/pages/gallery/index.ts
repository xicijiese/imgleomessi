import { GalleryPayload, GalleryGroup } from '../../utils/gallery';
import { PhotoItem, waterfall } from '../../utils/home';
import { getJson, RequestError } from '../../utils/request';
import { localPreviewImage } from '../../utils/local-preview-image';

Page({
    ignoreTap() {},
    data: {
        dropdownOpen: false, dropdownOptions: [] as { name: string }[], dropdownValue: 0,
        dropdownAnchor: { left: 0, top: 0, width: 160, height: 44 }, dropdownKind: '', dropdownField: 0,
        theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100,
        query: '', appliedQuery: '', sort: '', sortIndex: 0,
        categories: {} as Record<string, number>, from: '', to: '',
        groups: [] as GalleryGroup[], scenes: [] as { id: number; name: string }[],
        sorts: [] as { value: string; label: string }[],
        items: [] as PhotoItem[], columns: [[], []] as [PhotoItem[], PhotoItem[]],
        response: null as GalleryPayload | null,
        loading: false, moreBusy: false, error: '', moreError: '', reloadRequired: false, visible: false,
        filterOpen: false, filterError: '', draftFrom: '', draftTo: '',
        draftCategories: {} as Record<string, number>,
        filterGroups: [] as { slug: string; name: string; options: { id: number; name: string }[]; index: number }[],
        chips: [] as { key: string; label: string }[], filterCount: 0,
        editing: false, history: [] as string[], suggestions: [] as string[],
    },
    _request: null as ReturnType<typeof getJson<GalleryPayload>> | null,
    _selectTicket: 0, _ticket: 0,
    onLoad(options: Record<string, string | undefined>) {
        const capsule = wx.getMenuButtonBoundingClientRect();
        const system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        let history: string[] = [];
        try {
            const saved = wx.getStorageSync('mini_gallery_history');
            if (Array.isArray(saved)) history = saved.filter((x): x is string => typeof x === 'string' && x.length <= 80).slice(0, 8);
        } catch { /* 读取记录失败不影响图库。 */ }
        let query = options.q ?? '';
        try { query = decodeURIComponent(query); } catch { /* 非编码文本按原值搜索。 */ }
        query = query.trim().slice(0, 80);
        this.setData({ theme, history, query, appliedQuery: query,
            top: system.statusBarHeight,
            navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height),
            capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() {
        this.setData({ visible: true });
        if (!this.data.response && !this.data.loading) void this.load();
    },
    onHide() { this.closeDropdown();
        this._ticket++;
        this._request?.abort();
        this.setData({ visible: false, loading: false, moreBusy: false, editing: false });
    },
    onUnload() { this._selectTicket++; this._ticket++; this._request?.abort(); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() {
        if (this.data.response?.photos.has_more && !this.data.loading && !this.data.moreBusy && !this.data.moreError) void this.load(true);
    },
    async load(more = false) {
        this.updateChips();
        const ticket = ++this._ticket;
        this._request?.abort();
        const params: Record<string, string | number> = { q: this.data.appliedQuery, sort: this.data.sort,
            page: more ? this.data.response?.photos.next_page ?? 1 : 1 };
        if (more && this.data.response?.config_version !== undefined) params.config_version = this.data.response.config_version;
        if (more && this.data.response?.recommendation_version !== undefined) params.recommendation_version = this.data.response.recommendation_version;
        for (const [slug, id] of Object.entries(this.data.categories)) if (id) params[`categories[${slug}]`] = id;
        if (this.data.from) params.date_from = this.data.from;
        if (this.data.to) params.date_to = this.data.to;
        this.setData({ reloadRequired: false, loading: !more, moreBusy: more, error: '', moreError: '', editing: false,
            ...(!more ? { response: null, items: [], columns: [[], []] } : {}) });
        const request = getJson<GalleryPayload>('/api/mini/v1/photos', params);
        this._request = request;
        try {
            const response = await request.promise;
            if (ticket !== this._ticket) return;
            if (response.schema_version !== 1) throw new RequestError('VERSION', '请更新小程序后重试。');
            const seen = new Set(this.data.items.map(item => item.id));
            const items = more ? this.data.items.concat(response.photos.data.filter(item => !seen.has(item.id))) : response.photos.data;
            this.setData({ sort: response.filters.sort, response, items, columns: waterfall(items), groups: response.groups, sorts: response.sorts,
                scenes: response.groups.find(group => group.slug === 'scene')?.children ?? [],
                appliedQuery: response.filters.q, categories: response.filters.categories,
                sortIndex: Math.max(0, response.sorts.findIndex(sort => sort.value === response.filters.sort)) });
            this.updateChips();
        } catch (error) {
            if (ticket === this._ticket && error instanceof RequestError && error.code === '409') { this.setData({ moreError: '列表配置已更新，请重新加载后继续浏览。', reloadRequired: true }); return; }
            if (ticket === this._ticket && (!(error instanceof RequestError) || error.code !== 'ABORTED'))
                this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '读取失败，请重试。' });
        } finally {
            if (ticket === this._ticket) this.setData({ loading: false, moreBusy: false });
        }
    },
    updateChips() {
        const chips: { key: string; label: string }[] = [];
        if (this.data.appliedQuery) chips.push({ key: 'query', label: this.data.appliedQuery });
        for (const group of this.data.groups) {
            const child = group.children.find(item => item.id === this.data.categories[group.slug]);
            if (child) chips.push({ key: group.slug, label: child.name });
        }
        if (this.data.from) chips.push({ key: 'from', label: '开始：' + this.data.from });
        if (this.data.to) chips.push({ key: 'to', label: '结束：' + this.data.to });
        this.setData({ chips, filterCount: chips.filter(chip => chip.key !== 'query').length });
    },
    input(event: WechatMiniprogram.Input) {
        const query = event.detail.value.slice(0, 80);
        const suggestions = [...new Set(this.data.items.filter(item => query.trim() && item.title.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())).map(item => item.title))].slice(0, 4);
        this.setData({ query, suggestions });
    },
    focusSearch() { this.setData({ editing: true }); },
    submitSearch() {
        const query = this.data.query.trim();
        const history = query ? [query, ...this.data.history.filter(item => item !== query)].slice(0, 8) : this.data.history;
        this.setData({ query, appliedQuery: query, history });
        try { wx.setStorageSync('mini_gallery_history', history); } catch { wx.showToast({ title: '本次搜索可用，记录暂未保存', icon: 'none' }); }
        wx.hideKeyboard();
        void this.load();
    },
    useSearch(event: WechatMiniprogram.TouchEvent) { this.setData({ query: String(event.currentTarget.dataset.text) }); this.submitSearch(); },
    clearHistory() { this.setData({ history: [] }); try { wx.removeStorageSync('mini_gallery_history'); } catch { /* 本次清理仍立即生效。 */ } },
    sortChange(event: { detail: { value: string | number } }) {
        const sort = this.data.sorts[Number(event.detail.value)];
        if (sort) { this.setData({ sort: sort.value }); void this.load(); }
    },
    changeScene(event: WechatMiniprogram.TouchEvent) {
        const categories = { ...this.data.categories }; const id = Number(event.currentTarget.dataset.id);
        if (id) categories.scene = id; else delete categories.scene;
        this.setData({ categories }); void this.load();
    },
    openCategoryDropdown(event: WechatMiniprogram.TouchEvent) {
        const field = Number(event.currentTarget.dataset.index), group = this.data.filterGroups[field];
        if (group) this.showDropdown('category-' + group.slug, group.options, group.index, 'filter', field);
    },
    openSortDropdown() {
        const sorts = this.data.sorts;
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
        this.setData({ filterOpen: true, editing: false, filterError: '', draftCategories: { ...this.data.categories }, draftFrom: this.data.from, draftTo: this.data.to,
            filterGroups: this.data.groups.map(group => ({ slug: group.slug, name: group.name,
                options: [{ id: 0, name: '全部' + group.name }, ...group.children],
                index: Math.max(0, group.children.findIndex(item => item.id === this.data.categories[group.slug]) + 1) })) });
    },
    closeFilters() { this.closeDropdown(); this.setData({ filterOpen: false }); },
    filterChange(event: { currentTarget: { dataset: { index: number } }; detail: { value: string | number } }) {
        const index = Number(event.currentTarget.dataset.index); const group = this.data.filterGroups[index];
        const option = group?.options[Number(event.detail.value)]; if (!option) return;
        const draftCategories = { ...this.data.draftCategories };
        if (option.id) draftCategories[group.slug] = option.id; else delete draftCategories[group.slug];
        this.setData({ draftCategories, [`filterGroups[${index}].index`]: Number(event.detail.value) });
    },
    dateChange(event: WechatMiniprogram.PickerChange) { this.setData({ [event.currentTarget.dataset.key]: String(event.detail.value) }); },
    resetFilters() { this.setData({ draftCategories: {}, draftFrom: '', draftTo: '', filterError: '', filterGroups: this.data.filterGroups.map(group => ({ ...group, index: 0 })) }); },
    applyFilters() {
        if (this.data.draftFrom && this.data.draftTo && this.data.draftFrom > this.data.draftTo) { this.setData({ filterError: '开始日期不能晚于结束日期' }); return; }
        this.setData({ categories: { ...this.data.draftCategories }, from: this.data.draftFrom, to: this.data.draftTo, filterOpen: false }); void this.load();
    },
    removeChip(event: WechatMiniprogram.TouchEvent) {
        const key = String(event.currentTarget.dataset.key);
        if (['query', 'from', 'to'].includes(key)) this.setData({ [key]: '', ...(key === 'query' ? { appliedQuery: '' } : {}) });
        else { const categories = { ...this.data.categories }; delete categories[key]; this.setData({ categories }); }
        void this.load();
    },
    clearAll() { this.setData({ query: '', appliedQuery: '', categories: {}, from: '', to: '' }); void this.load(); },
    retry() { void this.load(); }, retryMore() { void this.load(!this.data.reloadRequired); }, preventMove() {},
    async imageError(event: WechatMiniprogram.ImageError) {
        const { key, src, fallback, id } = event.currentTarget.dataset;
        const ticket = this._ticket; const local = src ? await localPreviewImage(String(src)) : null;
        if (ticket !== this._ticket || !this.data.visible) return;
        const image = local || (fallback && fallback !== src ? fallback : null);
        const index = this.data.items.findIndex(item => item.id === id);
        this.setData({ [String(key)]: image,
            ...(local ? { [String(key).replace(/image_url$/, 'fallback_url')]: null } : {}),
            ...(index >= 0 ? { [`items[${index}].image_url`]: image, ...(local ? { [`items[${index}].fallback_url`]: null } : {}) } : {}) });
    },
    openPhoto(event: WechatMiniprogram.TouchEvent) {
        const id = String(event.currentTarget.dataset.id);
        if (this.data.items.some(item => item.id === id)) wx.navigateTo({ url: '/pages/photo/index?id=' + encodeURIComponent(id) });
    },
    navigate(event: WechatMiniprogram.TouchEvent) {
        if (event.currentTarget.dataset.page === 'M05') { wx.navigateTo({ url: '/pages/me/index' }); return; }
        if (event.currentTarget.dataset.page === 'M04') { wx.navigateTo({ url: '/pages/topics/index' }); return; }
        if (event.currentTarget.dataset.page === 'M03') { wx.navigateTo({ url: '/pages/albums/index' }); return; }
        if (event.currentTarget.dataset.page === 'M01') {
            if (getCurrentPages().length > 1) wx.navigateBack(); else wx.reLaunch({ url: '/pages/home/index' });
        } else if (event.currentTarget.dataset.page !== 'M02') wx.showToast({ title: '该页面尚在开发中', icon: 'none' });
    },
});
