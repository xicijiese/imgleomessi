import { readQaImage } from '../../utils/qa-image';
import { apiOrigin } from '../../utils/config';
import { hasAccount, setInteraction } from '../../utils/interactions';
import { getJson } from '../../utils/request';

interface Favorite { id: string; title: string; image_url: string | null; available: boolean }
interface Favorites { items: Favorite[]; total: number; has_more: boolean; next_cursor: number | null }

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, guest: true, loading: false, moreBusy: false,
        entries: [] as Favorite[], total: 0, hasMore: false, error: '', moreError: '', notice: '', removing: '' },
    _ticket: 0, _active: true, _owner: '', _cursor: null as number | null, _returnId: '',
    _read: null as ReturnType<typeof getJson<Favorites>> | null,
    onLoad() {
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height), capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
    onShow() {
        this._active = true;
        const owner = this.owner();
        if (owner !== this._owner || !owner) {
            this._owner = owner; this._cursor = null; this._returnId = '';
            this.setData({ guest: !owner, entries: [], total: 0, hasMore: false, error: '', moreError: '', notice: '', loading: false, moreBusy: false, removing: '' });
            if (owner) void this.load();
        } else if (this._returnId) void this.reconcile();
        else if (!this.data.entries.length) void this.load();
    },
    onHide() { this.stop(); }, onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._read?.abort(); this.setData({ loading: false, moreBusy: false, removing: '' }); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    onReachBottom() { if (this.data.hasMore) void this.load(true); },
    async load(more = false) {
        if (this.data.loading || this.data.moreBusy || this.data.removing || !this._owner) return;
        const ticket = ++this._ticket, owner = this._owner; this._read?.abort();
        this.setData({ loading: !more, moreBusy: more, error: '', moreError: '', notice: '' });
        const params: Record<string, number> = {};
        if (more && this._cursor) params.before = this._cursor;
        this._read = getJson<Favorites>('/api/mini/v1/auth/favorites', params, true);
        try {
            const result = await this._read.promise;
            if (!this._active || ticket !== this._ticket || owner !== this.owner()) return;
            if (!Array.isArray(result?.items) || !Number.isInteger(result.total) || typeof result.has_more !== 'boolean'
                || (result.has_more && (!Number.isInteger(result.next_cursor) || Number(result.next_cursor) <= 0))
                || result.items.some(item => typeof item.id !== 'string' || typeof item.title !== 'string' || typeof item.available !== 'boolean')) throw new Error('收藏数据暂不可用，请重试。');
            const seen = new Set(this.data.entries.map(item => item.id));
            this._cursor = result.next_cursor;
            this.setData({ entries: more ? this.data.entries.concat(result.items.filter(item => !seen.has(item.id))) : result.items,
                total: result.total, hasMore: result.has_more });
        } catch (error) {
            if (this._active && ticket === this._ticket && owner === this.owner()) this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '收藏未能加载，请重试。' });
        } finally { if (this._active && owner !== this.owner()) this.onShow(); else if (this._active && ticket === this._ticket) this.setData({ loading: false, moreBusy: false }); }
    },
    more() { if (this.data.hasMore) void this.load(true); },
    retry() { void this.load(); },
    async remove(event: WechatMiniprogram.TouchEvent) {
        const id = String(event.currentTarget.dataset.id);
        if (this.data.removing || this.data.loading || this.data.moreBusy || !this.data.entries.some(item => item.id === id)) return;
        const ticket = ++this._ticket, owner = this._owner; this.setData({ removing: id, notice: '' });
        try {
            await setInteraction(id, 'favorite', false);
            if (this._active && ticket === this._ticket && owner === this.owner()) this.setData({ entries: this.data.entries.filter(item => item.id !== id), total: Math.max(0, this.data.total - 1), notice: '已取消收藏' });
        } catch (error) { if (this._active && ticket === this._ticket && owner === this.owner()) this.setData({ notice: error instanceof Error ? error.message : '取消未确认，请刷新核对。' }); }
        finally {
            if (this._active && owner !== this.owner()) this.onShow();
            else if (this._active && ticket === this._ticket) { this.setData({ removing: '' }); if (!this.data.entries.length && this.data.hasMore) void this.load(true); }
        }
    },
    open(event: WechatMiniprogram.TouchEvent) {
        const id = String(event.currentTarget.dataset.id);
        if (this.data.entries.some(item => item.id === id && item.available)) { this._returnId = id; wx.navigateTo({ url: '/pages/photo/index?id=' + encodeURIComponent(id) }); }
    },
    async reconcile() {
        const id = this._returnId, ticket = ++this._ticket, owner = this._owner; this._returnId = '';
        try {
            const state = await getJson<{ favorite: boolean }>('/api/mini/v1/auth/photos/' + id + '/interaction', {}, true).promise;
            if (this._active && ticket === this._ticket && owner === this.owner() && state.favorite === false)
                this.setData({ entries: this.data.entries.filter(item => item.id !== id), total: Math.max(0, this.data.total - 1) });
        } catch { /* 保留原列表及滚动位置；下拉刷新可重新核对失效内容。 */ }
    },
    async imageError(event: WechatMiniprogram.ImageError) {
        const id = String(event.currentTarget.dataset.id), source = this.data.entries.find(item => item.id === id)?.image_url;
        const ticket = this._ticket, owner = this._owner;
        const local = await readQaImage(source);
        if (!this._active || ticket !== this._ticket || owner !== this.owner()) return;
        this.setData({ entries: this.data.entries.map(item => item.id === id && item.image_url === source ? { ...item, image_url: local } : item) });
    },
    browse() { wx.navigateTo({ url: '/pages/gallery/index' }); },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/home/index' }); },
});
