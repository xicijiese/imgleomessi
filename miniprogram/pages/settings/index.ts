import { PREVIEW_BUILD } from '../../utils/build';
import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { accountRequest } from '../../utils/account';
import { readTheme, applyTheme, clearLocalRecords, localRecordCount } from '../../utils/preferences';

Page({
    ignoreTap() {},
    data: { previewBuild: '', theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, guest: true, busy: false, count: 0, cacheFailed: false, feedback: '' },
    _active: true, _ticket: 0, _write: null as ReturnType<typeof accountRequest> | null,
    owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
    onLoad() { const c = wx.getMenuButtonBoundingClientRect(), s = wx.getWindowInfo(); this.setData({ top: s.statusBarHeight, navHeight: Math.max(44, (c.top - s.statusBarHeight) * 2 + c.height), capsuleWidth: s.windowWidth - c.left + 8 }); },
    onShow() { this._active = true; this.setData({previewBuild:typeof wx.getAccountInfoSync === 'function' && wx.getAccountInfoSync().miniProgram.envVersion === 'develop' ? PREVIEW_BUILD : ''}); const { theme, failed } = readTheme(); this.setData({ theme, guest: !this.owner(), feedback: failed ? '外观读取失败，暂用深色，仍可继续使用。' : '' }); applyTheme(theme); this.readCache(); },
    onHide() { this.stop(); }, onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._write?.abort(); this.setData({ busy: false }); },
    readCache() { try { this.setData({ count: localRecordCount(), cacheFailed: false }); } catch { this.setData({ cacheFailed: true }); } },
    open(event: WechatMiniprogram.TouchEvent) {
        if (this.data.busy) return;
        const page = String(event.currentTarget.dataset.page), routes: Record<string, string> = { appearance: 'appearance', security: 'security', password: 'password', login: 'login' };
        if ((page === 'security' || page === 'password') && !this.owner()) { wx.navigateTo({ url: '/pages/login/index' }); return; }
        if (routes[page]) wx.navigateTo({ url: '/pages/' + routes[page] + '/index' });
        else if (page === 'about' || page === 'privacy') wx.navigateTo({ url: '/pages/about/index?section=' + page });
    },
    askClear() {
        if (this.data.busy) return;
        if (this.data.cacheFailed) { this.readCache(); return; }
        const ticket = this._ticket;
        wx.showModal({ title: '清理本机缓存？', content: '清除本机搜索记录等可恢复记录，不删除云端收藏、评论或账号，不退出登录，不重置配色。微信系统管理的图片缓存不在此清理。', confirmText: '确认清理', success: r => {
            if (!r.confirm || !this._active || ticket !== this._ticket || this.data.busy) return;
            try { clearLocalRecords(); this.readCache(); this.setData({ feedback: '本机记录已清理，账号、云端内容和配色保持。' }); }
            catch { this.setData({ feedback: '清理未完成，请重试；登录和配色保持。' }); }
        } });
    },
    askLogout() {
        if (this.data.busy || !this.owner()) return;
        const owner = this.owner(), ticket = this._ticket;
        wx.showModal({ title: '退出当前小程序登录？', content: '仅退出当前小程序，网站及其他设备保持原登录。云端收藏和评论保留，配色保留。', confirmText: '确认退出', success: r => {
            if (r.confirm && this._active && ticket === this._ticket && owner === this.owner()) void this.logout(owner);
        } });
    },
    async logout(owner: string) {
        if (this.data.busy || owner !== this.owner()) return;
        const ticket = ++this._ticket; this.setData({ busy: true, feedback: '' }); this._write = accountRequest('logout');
        try { await this._write.promise; if (this._active && ticket === this._ticket && (!this.owner() || owner === this.owner())) { try { clearLocalRecords(); } catch { /* 已退出的账号凭据不因缓存清理失败恢复。 */ } this.setData({ guest: true, feedback: '已退出当前小程序登录，配色保留。' }); this.readCache(); } }
        catch (e) { if (this._active && ticket === this._ticket && owner === this.owner()) this.setData({ feedback: e instanceof Error ? e.message : '退出结果未确认，请重新核对。' }); }
        finally { if (this._active && ticket === this._ticket) this.setData({ busy: false, guest: !this.owner() }); }
    },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/me/index' }); },
});
