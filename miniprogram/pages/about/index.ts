import { Agreement } from '../../utils/auth';
import { getJson } from '../../utils/request';

const tabs = [{ id: 'about', title: '关于' }, { id: 'terms', title: '用户协议' },
    { id: 'privacy', title: '隐私政策' }, { id: 'contact', title: '联系与反馈' }];

type SiteInfo = Record<'lead'|'background'|'collect'|'details'|'community'|'copyright'|'operator'|'email'|'wechat', string> & { recruit_intro?: string; recruit_conditions?: string };
Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, tabs,
        section: 'about', loading: false, error: '', agreement: null as Agreement | null, info: null as SiteInfo | null },
    _active: true, _ticket: 0,
    _request: null as ReturnType<typeof getJson<Agreement[]>> | null,
    _infoRequest: null as ReturnType<typeof getJson<SiteInfo>> | null,
    onLoad(options: Record<string, string | undefined>) {
        const capsule = wx.getMenuButtonBoundingClientRect(), system = wx.getWindowInfo();
        const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark';
        const section = options.section === 'recruit' ? 'recruit' : tabs.some(tab => tab.id === options.section) ? options.section! : 'about';
        this.setData({ theme, section, top: system.statusBarHeight,
            navHeight: Math.max(44, (capsule.top - system.statusBarHeight) * 2 + capsule.height),
            capsuleWidth: system.windowWidth - capsule.left + 8 });
        wx.setNavigationBarColor({ frontColor: theme === 'dark' ? '#ffffff' : '#000000', backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
        wx.setBackgroundColor({ backgroundColor: theme === 'dark' ? '#171717' : '#fffdf7' });
    },
    onShow() { this._active = true; void this.load(); },
    onHide() { this.stop(); },
    onUnload() { this.stop(); },
    stop() { this._active = false; this._ticket++; this._request?.abort(); this._infoRequest?.abort(); this.setData({ loading: false }); },
    choose(event: WechatMiniprogram.TouchEvent) {
        const section = String(event.currentTarget.dataset.section);
        if (!tabs.some(tab => tab.id === section) || section === this.data.section) return;
        this.setData({ section }); wx.pageScrollTo({ scrollTop: 0, duration: 0 }); void this.load();
    },
    async load() {
        const ticket = ++this._ticket; this._request?.abort(); this._infoRequest?.abort();
        const section = this.data.section;
        this.setData({ agreement: null, info: null, error: '', loading: false });
        if (section !== 'terms' && section !== 'privacy') {
            this.setData({ loading: true }); this._infoRequest = getJson<SiteInfo>('/api/mini/v1/auth/site-info');
            try {
                const info = await this._infoRequest.promise;
                if (!this._active || ticket !== this._ticket) return;
                if (!info || !['lead','background','collect','details','community','copyright','operator','email','wechat'].every(key => typeof info[key as keyof SiteInfo] === 'string' && info[key as keyof SiteInfo]?.trim())) throw new Error('说明无效');
                if (section === 'recruit' && (!info.recruit_intro?.trim() || !info.recruit_conditions?.trim())) throw new Error('招募说明未就绪');
                this.setData({ info, loading: false });
            } catch { if (this._active && ticket === this._ticket) this.setData({ loading: false, error: '站点说明暂时未能读取，请稍后重试。' }); }
            return;
        }
        this.setData({ loading: true });
        const request = getJson<Agreement[]>('/api/mini/v1/auth/agreements'); this._request = request;
        try {
            const agreements = await request.promise;
            if (!this._active || ticket !== this._ticket) return;
            const agreement = Array.isArray(agreements) ? agreements.find(item => item.type === section) : null;
            if (!agreement || !Number.isInteger(agreement.id) || typeof agreement.version !== 'string' ||
                typeof agreement.content !== 'string' || !agreement.content.trim()) throw new Error('协议内容无效');
            this.setData({ agreement, loading: false });
        } catch {
            if (this._active && ticket === this._ticket) this.setData({ loading: false, agreement: null,
                error: '正式文本尚未发布或暂时不可读取，请稍后重试。阅读此提示不代表已同意任何协议。' });
        }
    },
    back() {
        if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/home/index' });
    },
});
