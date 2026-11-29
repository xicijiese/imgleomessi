import { readQaImage } from '../../utils/qa-image';
import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson } from '../../utils/request';

interface Center { user: { id: number; name: string; avatar: string | null; identity: string }; summary: { favorites_count: number; unread_notifications_count: number } }
const shortcuts = [
    { title: '我的收藏', icon: 'bookmark', page: 'M11' }, { title: '评论与纠错', icon: 'message-circle', page: 'M12' },
    { title: '我的举报', icon: 'flag', page: 'M13' }, { title: '通知中心', icon: 'bell', page: 'M14' },
    { title: '勋章', icon: 'award', page: 'M15' }, { title: '分享推广', icon: 'share-2', page: 'M16' },
    { title: '个人资料', icon: 'user-round', page: 'M18' }, { title: '设置', icon: 'settings', page: 'M19' },
];
Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, loading: false, error: '', guest: true,
        center: null as Center | null, shortcuts, avatarFailed: false },
    _active: true, _ticket: 0, _owner: '', _read: null as ReturnType<typeof getJson<Center>> | null,
    owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
    onLoad() {
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        this.setData({ top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height), capsuleWidth: system.windowWidth - capsule.left + 8 });
    },
    onShow() {
        this._active = true;
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        void this.load();
    },
    onHide() { this.stop(); }, onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._read?.abort(); this.setData({ loading: false }); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    async load() {
        const keep = this._owner === this.owner() && !!this.data.center;
        const ticket = ++this._ticket; this._read?.abort(); this._owner = this.owner();
        const owner = this._owner;
        this.setData({ guest: !owner, center: keep ? this.data.center : null, loading: !!owner && !keep, error: '', avatarFailed: false });
        if (!owner) return;
        this._read = getJson<Center>('/api/mini/v1/auth/center', {}, true);
        try {
            const center = await this._read.promise;
            if (!this._active || ticket !== this._ticket || owner !== this.owner()) return;
            if (!Number.isInteger(center?.user?.id) || typeof center.user.name !== 'string' || typeof center.user.identity !== 'string'
                || !Number.isInteger(center.summary?.favorites_count) || center.summary.favorites_count < 0) throw new Error('个人资料数据无效，请重新读取。');
            const local = await readQaImage(center.user.avatar);
            if (!this._active || ticket !== this._ticket || owner !== this.owner()) return;
            if (local) center.user.avatar = local;
            this.setData({ center });
        } catch (error) {
            if (this._active && ticket === this._ticket && owner === this.owner()) this.setData({ error: keep ? '' : error instanceof Error ? error.message : '个人资料暂时未能加载，请重试。' });
        } finally {
            if (this._active && ticket === this._ticket) {
                if (owner !== this.owner()) { this.setData({ center: null, guest: !this.owner(), loading: false }); if (this.owner()) void this.load(); }
                else this.setData({ loading: false });
            }
        }
    },
    open(event: WechatMiniprogram.TouchEvent) {
        const page = String(event.currentTarget.dataset.page);
        if (page === 'M23' || page === 'M24') { wx.navigateTo({ url: '/pages/' + (page === 'M23' ? 'support' : 'thanks') + '/index' }); return; }
        if (page === 'M09') { wx.navigateTo({ url: '/pages/login/index' }); return; }
        if (page === 'M19') { wx.navigateTo({ url: '/pages/settings/index' }); return; }
        if (page === 'about' || page === 'privacy') { wx.navigateTo({ url: '/pages/about/index?section=' + (page === 'about' ? 'about' : 'privacy') }); return; }
        const privatePage = shortcuts.some(item => item.page === page);
        if (privatePage && !this.data.center && (this.data.loading || this.data.error)) { wx.showToast({ title: '请先重新读取个人资料', icon: 'none' }); return; }
        if (privatePage && (!this.data.center || this._owner !== this.owner())) { wx.navigateTo({ url: '/pages/login/index' }); return; }
        if (page === 'M11') { wx.navigateTo({ url: '/pages/favorites/index' }); return; }
        if (page === 'M15') { wx.navigateTo({ url: '/pages/badges/index' }); return; }
        if (page === 'M14') { wx.navigateTo({ url: '/pages/notifications/index' }); return; }
        if (page === 'M13') { wx.navigateTo({ url: '/pages/reports/index' }); return; }
        if (page === 'M12') { wx.navigateTo({ url: '/pages/contributions/index' }); return; }
        if (page === 'M18') { const profileOwner=this.owner(); wx.navigateTo({ url: '/pages/profile/index', events: { profileSaved: (profile: {name:string;avatar:string}) => { if (this.data.center && this._owner === this.owner() && profileOwner === this.owner()) this.setData({ 'center.user.name': profile.name, 'center.user.avatar': profile.avatar, avatarFailed: false }); } } }); return; }
        if (page === 'M16') { wx.navigateTo({ url: '/pages/shares/index' }); return; }
        wx.showToast({ title: '该功能正在按开发计划接入', icon: 'none' });
    },
    navigate(event: WechatMiniprogram.TouchEvent) {
        const routes: Record<string, string> = { M01: 'home', M02: 'gallery', M03: 'albums', M04: 'topics' };
        const page = routes[String(event.currentTarget.dataset.page)];
        if (page) wx.redirectTo({ url: '/pages/' + page + '/index' });
    },
    async avatarError(event: WechatMiniprogram.ImageError) {
        const source = String(event.currentTarget.dataset.src || ''), owner = this.owner(), ticket = this._ticket;
        if (!source || source !== (this.data.center?.user.avatar)) return;
        const local = await readQaImage(source);
        if (!this._active || ticket !== this._ticket || owner !== this.owner() || source !== (this.data.center?.user.avatar)) return;
        this.setData(local ? { 'center.user.avatar': local, avatarFailed: false } : { avatarFailed: true });
    },
});
