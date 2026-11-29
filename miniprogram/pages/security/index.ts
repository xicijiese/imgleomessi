import { accountRequest, SecuritySummary } from '../../utils/account';
import { wechatCode } from '../../utils/auth';
import { getJson, RequestError } from '../../utils/request';
import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, loading: false, busy: false,
        error: '', summary: null as SecuritySummary | null, dialog: false, password: '', confirmed: false, verified: false, completed: false },
    _active: true, _ticket: 0, _challenge: '', _owner: '',
    owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
    sameOwner() { if (this._owner === this.owner()) return true; this._challenge = ''; this.setData({ summary: null, password: '', dialog: false, verified: false, confirmed: false, busy: false, loading: false, error: '账号已变化，请重新打开账号安全。' }); return false; },
    _read: null as ReturnType<typeof getJson<SecuritySummary>> | null,
    _write: null as ReturnType<typeof accountRequest<{ challenge: string }>> | null,
    onLoad() {
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height),
            capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { this._active = true; this._owner = this.owner(); if (!this.data.completed) void this.load(); },
    onHide() { this.stop(); }, onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._read?.abort(); this._write?.abort(); this._challenge = '';
        this.setData({ password: '', confirmed: false, verified: false, busy: false, dialog: false, summary: null }); },
    async load() {
        this._owner = this.owner();
        const ticket = ++this._ticket; this._read?.abort(); this.setData({ loading: true, error: '', summary: null });
        this._read = getJson<SecuritySummary>('/api/mini/v1/auth/security', {}, true);
        try {
            const summary = await this._read.promise;
            if (!this._active || ticket !== this._ticket || !this.sameOwner()) return;
            if (typeof summary?.can_unlink !== 'boolean' || typeof summary?.phone !== 'string' || typeof summary?.email !== 'string') throw new Error('安全信息无效');
            this.setData({ summary, loading: false });
        } catch (error) { if (this._active && ticket === this._ticket && this.sameOwner()) this.setData({ loading: false, error: error instanceof Error ? error.message : '账号信息未能加载，请重试。' }); }
    },
    startUnlink() {
        if (this.data.busy || !this.data.summary || !this.sameOwner()) return;
        if (!this.data.summary.can_unlink) { wx.showModal({ title: '暂不能解除关联', content: '请先在个人资料中完成可靠邮箱验证并设置密码。未验证的手机号不能作为备用登录方式。', showCancel: false }); return; }
        this._challenge = ''; this.setData({ dialog: true, password: '', confirmed: false, verified: false, error: '' });
    },
    close() { if (!this.data.busy) { this._challenge = ''; this.setData({ dialog: false, password: '', confirmed: false, verified: false, error: '' }); } },
    input(event: WechatMiniprogram.Input) { this.setData({ password: event.detail.value }); },
    confirm(event: WechatMiniprogram.CheckboxGroupChange) { this.setData({ confirmed: event.detail.value.includes('confirm') }); },
    async verify() {
        if (this.data.busy || !this.data.dialog || !this.sameOwner()) return;
        const ticket = ++this._ticket; this.setData({ busy: true, verified: false, error: '' }); this._challenge = '';
        try {
            const code = await wechatCode(); if (!this._active || ticket !== this._ticket || !this.sameOwner()) return;
            this._write = accountRequest('verify', { code, purpose: 'unlink' });
            const result = await this._write.promise;
            if (!this._active || ticket !== this._ticket || !this.sameOwner()) return;
            if (typeof result?.challenge !== 'string' || !/^[A-Za-z0-9]{64}$/.test(result.challenge)) throw new Error('微信验证结果无效');
            this._challenge = result.challenge; this.setData({ verified: true, busy: false });
        } catch (error) { if (this._active && ticket === this._ticket && this.sameOwner()) this.setData({ busy: false, error: error instanceof Error ? error.message : '微信验证失败。' }); }
    },
    async unlink() {
        if (this.data.busy || !this.data.dialog || !this.sameOwner()) return;
        if (!this._challenge || !this.data.password || !this.data.confirmed) { this.setData({ error: '请填写原密码、重新验证当前微信，并确认解绑影响。' }); return; }
        const ticket = ++this._ticket; this.setData({ busy: true, error: '' });
        const challenge = this._challenge; this._challenge = '';
        this._write = accountRequest('unlink', { challenge, current_password: this.data.password, confirmed: true });
        try { await this._write.promise; if (this._active && ticket === this._ticket && (!this.owner() || this.sameOwner())) this.setData({ completed: true, dialog: false, busy: false, password: '', verified: false, confirmed: false, summary: null }); }
        catch (error) { if (this._active && ticket === this._ticket && this.sameOwner()) this.setData({ busy: false, password: '', verified: false, confirmed: false, error: error instanceof RequestError ? error.message : '结果未确认，请重新登录核查。' }); }
    },
    login() { wx.redirectTo({ url: '/pages/login/index' }); },
    password() { wx.navigateTo({ url: '/pages/password/index' }); },
    profile() { wx.navigateTo({ url: '/pages/profile/index' }); },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/home/index' }); },
});
