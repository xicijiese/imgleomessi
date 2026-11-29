import { accountRequest, SecuritySummary } from '../../utils/account';
import { passwordBytes, wechatCode } from '../../utils/auth';
import { getJson } from '../../utils/request';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, loading: true, ready: false, busy: false,
        password: '', confirmation: '', showPassword: false, showConfirmation: false,
        confirmed: false, verified: false, error: '', completed: false },
    _active: true, _ticket: 0, _challenge: '', _expires: 0,
    _read: null as ReturnType<typeof getJson<SecuritySummary>> | null,
    _write: null as ReturnType<typeof accountRequest<{ challenge: string; expires_in: number }>> | null,
    onLoad() {
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        this.setData({ theme, top: system.statusBarHeight, navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height),
            capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { this._active = true; if (!this.data.completed) void this.load(); },
    onHide() { this.stop(); }, onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._read?.abort(); this._write?.abort(); this.clear(); this.setData({ busy: false }); },
    clear() { this._challenge = ''; this._expires = 0; this.setData({ password: '', confirmation: '', verified: false,
        confirmed: false, showPassword: false, showConfirmation: false }); },
    async load() {
        const ticket = ++this._ticket; this._read?.abort(); this.setData({ loading: true, ready: false, error: '' });
        this._read = getJson<SecuritySummary>('/api/mini/v1/auth/security', {}, true);
        try { const summary = await this._read.promise;
            if (!this._active || ticket !== this._ticket) return;
            if (typeof summary?.has_password !== 'boolean') throw new Error('账号信息暂不可用');
            this.setData({ loading: false, ready: true });
        } catch (error) { if (this._active && ticket === this._ticket) this.setData({ loading: false, error: error instanceof Error ? error.message : '读取失败，请重试。' }); }
    },
    input(event: WechatMiniprogram.Input) {
        const field = event.currentTarget.dataset.field;
        if (['password', 'confirmation'].includes(field)) this.setData({ [field]: event.detail.value });
    },
    toggle(event: WechatMiniprogram.TouchEvent) {
        const field = event.currentTarget.dataset.field;
        if (field === 'showPassword') this.setData({ showPassword: !this.data.showPassword });
        if (field === 'showConfirmation') this.setData({ showConfirmation: !this.data.showConfirmation });
    },
    confirm(event: WechatMiniprogram.CheckboxGroupChange) { this.setData({ confirmed: event.detail.value.includes('confirm') }); },
    async verify() {
        if (this.data.busy) return;
        const ticket = ++this._ticket; this._challenge = ''; this._expires = 0; this.setData({ busy: true, verified: false, error: '' });
        try {
            const code = await wechatCode(); if (!this._active || ticket !== this._ticket) return;
            this._write = accountRequest('verify', { code, purpose: 'password' });
            const result = await this._write.promise;
            if (!this._active || ticket !== this._ticket) return;
            if (typeof result?.challenge !== 'string' || !/^[A-Za-z0-9]{64}$/.test(result.challenge)
                || !Number.isInteger(result.expires_in) || result.expires_in < 1 || result.expires_in > 300) throw new Error('微信验证结果无效');
            this._challenge = result.challenge; this._expires = Date.now() + result.expires_in * 1000;
            this.setData({ busy: false, verified: true });
        } catch (error) { if (this._active && ticket === this._ticket) this.setData({ busy: false, error: error instanceof Error ? error.message : '微信验证未完成。' }); }
    },
    async submit() {
        if (this.data.busy || this.data.loading || !this.data.ready || this.data.completed) return;
        let error = '';
        if (Array.from(this.data.password).length < 8 || passwordBytes(this.data.password) > 72 || this.data.password.includes('\0')) error = '新密码至少8个字符，最多72字节，不可包含空字符。';
        else if (this.data.password !== this.data.confirmation) error = '两次输入的新密码不一致。';
        else if (!this._challenge || Date.now() >= this._expires) error = '请重新验证当前微信身份。';
        else if (!this.data.confirmed) error = '请确认改密后所有设备退出的影响。';
        if (error) { this.setData({ error }); return; }
        const ticket = ++this._ticket, challenge = this._challenge; this._challenge = ''; this._expires = 0;
        this.setData({ busy: true, error: '' });
        this._write = accountRequest('password', { challenge, mode: 'reset',
            password: this.data.password, password_confirmation: this.data.confirmation, confirmed: true });
        try { await this._write.promise;
            if (!this._active || ticket !== this._ticket) return;
            this.clear(); this.setData({ completed: true, busy: false });
        } catch (error) { if (this._active && ticket === this._ticket) { this.clear(); this.setData({ busy: false, error: error instanceof Error ? error.message : '保存结果未确认，请重新登录核查。' }); } }
    },
    login() { wx.redirectTo({ url: '/pages/login/index' }); },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/security/index' }); },
});
