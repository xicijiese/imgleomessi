import { Agreement, authRequest, LoginResult, passwordBytes, restoreLogin, saveLogin, wechatCode } from './auth';
import { getJson, RequestError } from './request';
import { accountRequest } from './account';

function definePage<D extends WechatMiniprogram.Page.DataOption, C extends WechatMiniprogram.Page.CustomOption>(options: WechatMiniprogram.Page.Options<D, C>) {
    return options;
}

// M09与M10共用原生表单行为；密码只留在当前页，离页即清除。
export function authPage(mode: 'login' | 'bind') {
    return definePage({
        data: {
            mode, step: 'entry', theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100,
            name: '', phone: '', identifier: '', password: '', confirmation: '', reveal: false, revealConfirmation: false,
            agreed: false, confirmed: false, busy: false, error: '', agreementsError: '', agreementsLoading: false,
            agreements: [] as Agreement[], userName: '',
        },
        _ticket: 0, _active: true, _returningFromPolicy: false, _consentIds: [] as number[], _restored: false,
        _restore: null as ReturnType<typeof restoreLogin>,
        _request: null as ReturnType<typeof authRequest<LoginResult>> | null,
        _agreements: null as ReturnType<typeof getJson<Agreement[]>> | null,
        onLoad() {
            this._consentIds = [];
            const channel = mode === 'bind' ? this.getOpenerEventChannel() : null;
            if (channel?.on) channel.on('mini-consent', (value: { accepted?: boolean; ids?: number[] }) => {
                if (value?.accepted === true && Array.isArray(value.ids) && value.ids.length === 2 &&
                    value.ids.every(id => Number.isInteger(id) && id > 0) && value.ids[0] !== value.ids[1]) this._consentIds = value.ids.slice();
            });
            const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
            const theme = wx.getStorageSync('mini_theme') === 'light' ? 'light' : 'dark';
            this.setData({ theme, top: system.statusBarHeight,
                navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height),
                capsuleWidth: system.windowWidth - capsule.left + 8 });
            wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
            wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
            if (mode === 'login') void this.loadAgreements();
        },
        onShow() {
            this._active = true;
            if (mode === 'login' && !this._restored && ['entry', 'success'].includes(this.data.step)) void this.restoreAccount();
            if (mode === 'login' && this._returningFromPolicy) { this._returningFromPolicy = false; void this.loadAgreements(true); }
            else if (mode === 'login' && !this.data.agreements.length && !this.data.agreementsLoading) void this.loadAgreements();
        },
        onHide() { this.cancel(); },
        onUnload() { this.cancel(); },
        cancel() {
            this._active = false; this._ticket++; this._request?.abort(); this._agreements?.abort(); this._restore?.abort(); this._restored = false;
            this.setData({ password: '', confirmation: '', reveal: false, revealConfirmation: false, busy: false, agreementsLoading: false });
        },
        async restoreAccount() {
            const request = restoreLogin(); this._restored = true;
            if (!request) return;
            const ticket = ++this._ticket; this._restore = request;
            this.setData({ step: 'entry', userName: '', busy: true, error: '' });
            try {
                const session = await request.promise;
                if (!this._active || ticket !== this._ticket) return;
                if (!Number.isInteger(session?.user?.id) || session.user.id <= 0 || typeof session.user.name !== 'string' || typeof session.agreements_current !== 'boolean')
                    throw new RequestError('VERSION', '登录状态暂无法确认，请重新验证。');
                if (session.agreements_current) this.setData({ step: 'success', userName: session.user.name, busy: false });
                else {
                    this.setData({ step: 'entry', userName: '', agreed: false, busy: false, error: '请阅读并同意当前协议，再重新微信登录。' });
                    void this.loadAgreements();
                }
            } catch (error) {
                if (!this._active || ticket !== this._ticket) return;
                this.setData({ step: 'entry', userName: '', busy: false, error: error instanceof RequestError && error.code === '401'
                    ? '登录已失效，请重新微信登录。' : '暂时无法确认登录状态，请检查网络后重新验证。' });
            }
        },
        async loadAgreements(preserveConsent: unknown = false) {
            this._agreements?.abort();
            const previous = this.data.agreements.map(item => item.type + ':' + item.id).sort().join('|');
            const agreed = preserveConsent === true && this.data.agreed;
            this.setData({ agreementsLoading: true, agreementsError: '', agreed: false });
            const request = getJson<Agreement[]>('/api/mini/v1/auth/agreements'); this._agreements = request;
            try {
                const agreements = await request.promise;
                if (!this._active || this._agreements !== request) return;
                if (!Array.isArray(agreements) || agreements.length !== 2 ||
                    !['terms', 'privacy'].every(type => agreements.some(item => item.type === type && Number.isInteger(item.id) && typeof item.content === 'string' && item.content.length > 0)))
                    throw new Error('正式协议暂不可读取。');
                const unchanged = previous === agreements.map(item => item.type + ':' + item.id).sort().join('|');
                this.setData({ agreements, agreementsLoading: false, agreed: agreed && unchanged,
                    ...(preserveConsent === true && previous && !unchanged ? { error: '协议已更新，请重新阅读并确认。' } : {}) });
            } catch {
                if (this._active && this._agreements === request) this.setData({ agreements: [], agreementsLoading: false, agreementsError: '正式协议暂不可读取，暂不能新建账号。请稍后重试。' });
            }
        },
        input(event: WechatMiniprogram.Input) {
            const field = String(event.currentTarget.dataset.field);
            if (['name', 'phone', 'identifier', 'password', 'confirmation'].includes(field)) this.setData({ [field]: event.detail.value });
        },
        consent(event: WechatMiniprogram.CheckboxGroupChange) { this.setData({ agreed: event.detail.value.includes('agree'), error: '' }); },
        confirmBind(event: WechatMiniprogram.CheckboxGroupChange) { this.setData({ confirmed: event.detail.value.includes('bind'), error: '' }); },
        togglePassword() { this.setData({ reveal: !this.data.reveal }); },
        toggleConfirmation() { this.setData({ revealConfirmation: !this.data.revealConfirmation }); },
        policy(event: WechatMiniprogram.TouchEvent) {
            const type = event.currentTarget.dataset.type;
            if (type !== 'terms' && type !== 'privacy') return;
            if (this.data.busy) return;
            this._returningFromPolicy = true;
            wx.navigateTo({ url: '/pages/about/index?section=' + type,
                fail: () => { this._returningFromPolicy = false; this.setData({ error: '说明页面暂无法打开，请稍后重试。' }); } });
        },
        bind() {
            if (this.data.busy) return;
            if (!this.data.agreed || this.data.agreementsLoading || this.data.agreements.length !== 2) {
                this.setData({ error: '请先阅读并同意当前用户协议和隐私政策，再绑定已有账号。' }); return;
            }
            const ids = this.data.agreements.map(item => item.id);
            wx.navigateTo({ url: '/pages/bind/index', success: result => result.eventChannel.emit('mini-consent', { accepted: true, ids }) });
        },
        forgot() { wx.showModal({ title: '找回网站密码', content: '请在 img.leomessi.cn 使用网站现有的邮箱找回入口。没有可用找回方式时联系管理员；不会关闭WEB双重验证。', showCancel: false }); },
        security() { wx.navigateTo({ url: '/pages/security/index' }); },
        favorites() { wx.navigateTo({ url: '/pages/favorites/index' }); },
        async logout() {
            if (this.data.busy) return;
            const ticket = ++this._ticket; this.setData({ busy: true, error: '' });
            const request = accountRequest('logout');
            try { await request.promise;
                if (this._active && ticket === this._ticket) this.setData({ busy: false, step: 'entry', userName: '', password: '', confirmation: '', agreed: false, confirmed: false });
            } catch (error) { if (this._active && ticket === this._ticket) this.setData({ busy: false, error: error instanceof Error ? error.message : '退出结果未确认，请重试。' }); }
        },
        back() {
            if (mode === 'login' && this.data.step === 'complete') { this.cancel(); this._active = true; this.setData({ step: 'entry', error: '' }); return; }
            const pages = getCurrentPages();
            const delta = this.data.step === 'success' && mode === 'bind' && pages[pages.length - 2]?.route === 'pages/login/index' ? 2 : 1;
            if (pages.length > delta) wx.navigateBack({ delta }); else wx.redirectTo({ url: '/pages/home/index' });
        },
        async submit() {
            if (this.data.busy) return;
            const complete = mode === 'login' && this.data.step === 'complete';
            if (mode === 'login' && (!this.data.agreed || this.data.agreements.length !== 2)) {
                this.setData({ error: '请先阅读并同意当前用户协议和隐私政策；协议未就绪时暂不能注册。' }); return;
            }
            if (complete) {
                const name = this.data.name.trim();
                if (!name || Array.from(name).length > 30 || /[\x00-\x1f\x7f]/.test(this.data.name)) {
                    this.setData({ error: '请选择微信昵称或填写昵称，最多30个字符，不能包含换行或控制字符。' }); return;
                }
                if (!/^1[3-9]\d{9}$/.test(this.data.phone.trim())) { this.setData({ error: '请填写有效的11位中国大陆手机号码。' }); return; }
                if (Array.from(this.data.password).length < 8 || passwordBytes(this.data.password) > 72 || this.data.password.includes('\0')) {
                    this.setData({ error: '密码至少8个字符，最多72字节；中文通常占3字节，不可包含空字符。' }); return;
                }
                if (this.data.password !== this.data.confirmation) { this.setData({ error: '两次输入的密码不一致。' }); return; }
            }
            if (mode === 'bind') {
                if (this._consentIds.length !== 2) { this.setData({ error: '请先返回微信登录，阅读并同意当前协议后再绑定。' }); return; }
                const identifier = this.data.identifier.trim();
                if (!identifier || !this.data.password || !this.data.confirmed) { this.setData({ error: '请填写原网站账号和密码，并确认绑定当前微信。' }); return; }
            }
            const ticket = ++this._ticket;
            this.setData({ busy: true, error: '' });
            try {
                // 每次提交重新核验微信；失败后的单次挑战不复用。
                const code = await wechatCode();
                if (!this._active || ticket !== this._ticket) return;
                const consent = { accepted: true, agreement_ids: mode === 'bind' ? this._consentIds.slice() : this.data.agreements.map(item => item.id) };
                let request = authRequest<LoginResult>('wechat', { code, ...consent }); this._request = request;
                let result = await request.promise;
                if (!this._active || ticket !== this._ticket) return;
                if (result.state === 'complete_profile') {
                    if (!/^[a-zA-Z0-9]{64}$/.test(result.challenge)) throw new RequestError('VERSION', '登录凭证无效，请重新登录。');
                    if (mode === 'login' && !complete) { this.setData({ step: 'complete', busy: false }); return; }
                    request = authRequest<LoginResult>(mode === 'bind' ? 'bind' : 'register', mode === 'bind' ? {
                        challenge: result.challenge, identifier: this.data.identifier.trim(), password: this.data.password, ...consent,
                    } : {
                        challenge: result.challenge, name: this.data.name.trim(), phone: this.data.phone.trim(), password: this.data.password,
                        password_confirmation: this.data.confirmation, accepted: this.data.agreed,
                        agreement_ids: this.data.agreements.map(item => item.id),
                    });
                    this._request = request; result = await request.promise;
                    if (!this._active || ticket !== this._ticket) return;
                }
                const user = saveLogin(result, request.origin);
                this.setData({ step: 'success', userName: user.name, password: '', confirmation: '', busy: false });
            } catch (error) {
                if (!this._active || ticket !== this._ticket) return;
                this.setData({ error: error instanceof RequestError ? error.message : '登录未完成，请重新尝试。', password: '', confirmation: '', busy: false });
                if (error instanceof RequestError && error.code === '409') {
                    if (mode === 'login') void this.loadAgreements(); else this._consentIds = [];
                }
            }
        },
    });
}
