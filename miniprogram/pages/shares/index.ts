import { getJson } from '../../utils/request';
import { hasAccount } from '../../utils/interactions';
import { friendShare, shareOwner } from '../../utils/shares';
import { readTheme, applyTheme } from '../../utils/preferences';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, guest: true, loading: false, error: '', count: 0, percent: 0, remaining: 50, ready: false, rulesOpen: false },
    _ticket: 0, _active: false, _owner: '', _read: null as ReturnType<typeof getJson<{effective_count: number; goal: number}>> | null,
    onLoad() { const s = wx.getWindowInfo(), c = wx.getMenuButtonBoundingClientRect(); this.setData({ top: s.statusBarHeight, navHeight: Math.max(44, (c.top - s.statusBarHeight) * 2 + c.height), capsuleWidth: s.windowWidth - c.left + 8 }); },
    onShow() { this._active = true; const theme = readTheme().theme; this.setData({ theme }); applyTheme(theme); void this.load(); },
    onHide() { this.stop(); }, onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._read?.abort(); this.setData({ ready: false, loading: false }); },
    onPullDownRefresh() { void this.load().finally(() => wx.stopPullDownRefresh()); },
    async load() {
        const ticket = ++this._ticket; this._read?.abort(); this._owner = shareOwner();
        this.setData({ guest: !hasAccount(), ready: false, count: 0, percent: 0, remaining: 50, loading: hasAccount(), error: '' });
        if (!hasAccount()) return;
        const read = getJson<{effective_count: number; goal: number}>('/api/mini/v1/auth/promotion', {}, true); this._read = read;
        try {
            const result = await read.promise;
            if (!this._active || ticket !== this._ticket || this._owner !== shareOwner()) return;
            if (!Number.isInteger(result.effective_count) || result.effective_count < 0 || result.goal !== 50) throw new Error('推广数据无效，请重新读取。');
            this.setData({ count: result.effective_count, percent: Math.min(100, result.effective_count * 2), remaining: Math.max(0, 50 - result.effective_count), ready: true });
        } catch (error) { if (this._active && ticket === this._ticket && this._owner === shareOwner()) this.setData({ error: error instanceof Error ? error.message : '推广进度未能读取，请重试。' }); }
        finally { if (ticket === this._ticket) this.setData({ loading: false }); }
    },
    login() { wx.navigateTo({ url: '/pages/login/index' }); },
    badges() { wx.navigateTo({ url: '/pages/badges/index' }); },
    poster() { if (this.data.ready && this._owner === shareOwner()) wx.navigateTo({ url: '/pages/poster/index?type=home&key=home' }); },
    toggleRules() { this.setData({ rulesOpen: !this.data.rulesOpen }); },
    onShareAppMessage() { return friendShare('home', 'home', '球王影像'); },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/me/index' }); },
});
