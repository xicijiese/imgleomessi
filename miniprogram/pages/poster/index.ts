import { createShare, friendShare, posterImage, PosterState, shareOwner, shareRequest, ShareMaterial, ShareType, targetPath } from '../../utils/shares';
import { readTheme, applyTheme } from '../../utils/preferences';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, title: '', targetLabel: '', showTarget: false, image: '', status: 'pending', busy: false, error: '', guest: true },
    _poll: null as ReturnType<typeof setTimeout> | null, _polls: 0,
    stopCheck() { if (this._poll !== null) clearTimeout(this._poll); this._poll = null; },
    scheduleCheck() {
        this.stopCheck();
        if (this.data.status !== 'pending' || this._polls >= 20) return;
        const ticket = this._ticket;
        this._poll = setTimeout(() => { this._poll = null; if (ticket === this._ticket && this._owner === shareOwner()) { this._polls++; void this.check(); } }, 1000);
    },
    _type: 'home' as ShareType, _key: 'home', _ticket: 0, _owner: '', _share: null as ShareMaterial | null,
    onLoad(options: Record<string, string | undefined>) {
        const c = wx.getMenuButtonBoundingClientRect(), s = wx.getWindowInfo();
        const theme = readTheme().theme;
        this.setData({ theme, top: s.statusBarHeight, navHeight: Math.max(44, (c.top - s.statusBarHeight) * 2 + c.height), capsuleWidth: s.windowWidth - c.left + 8 }); applyTheme(theme);
        if (!['home', 'photo', 'album', 'topic'].includes(options.type || '') || !options.key || options.key.length > 180) { this.setData({ status: 'unavailable', error: '分享目标无效，请返回原页面。' }); return; }
        this._type = options.type as ShareType; this._key = options.key;
        this.setData({ showTarget: this._type !== 'home', targetLabel: ({ home: '小程序首页', photo: '图片详情', album: '相册详情', topic: '专题详情' } as Record<ShareType, string>)[this._type as ShareType] });
        void this.generate();
    },
    onShow() {
        if (this._owner && this._owner !== shareOwner()) { this.stopCheck(); this._ticket++; this._share = null; this.setData({ image: '', busy: false, status: 'expired', error: '登录或连接环境已变化，请重新生成。' }); }
    },
    onHide() { this.stopCheck(); this._ticket++; this.setData({ busy: false }); },
    onUnload() { this.stopCheck(); this._ticket++; this._share = null; },
    async generate() {
        if (this.data.busy || this.data.status === 'unavailable') return;
        this.stopCheck(); this._polls = 0;
        const ticket = ++this._ticket; this._owner = shareOwner(); this._share = null;
        this.setData({ busy: true, image: '', error: '', status: 'pending', guest: this._owner.endsWith('|guest') });
        try {
            const share = await createShare(this._type, this._key);
            if (ticket !== this._ticket || this._owner !== shareOwner()) return;
            this._share = share; this.setData({ title: share.title });
            await this.readState('POST', ticket);
        } catch (error) { this.showError(error, ticket); }
        finally { if (ticket === this._ticket) { this.setData({ busy: false }); this.scheduleCheck(); } }
    },
    async check() {
        if (this.data.busy) return;
        if (!this._share) { void this.generate(); return; }
        this.stopCheck();
        const ticket = ++this._ticket; this.setData({ busy: true, error: '' });
        try { await this.readState('GET', ticket); } catch (error) { this.showError(error, ticket); }
        finally { if (ticket === this._ticket) { this.setData({ busy: false }); this.scheduleCheck(); } }
    },
    async readState(method: 'GET' | 'POST', ticket: number) {
        const share = this._share; if (!share) return;
        const state = await shareRequest<PosterState>('shares/' + share.code + '/poster', method, { theme: this.data.theme }, share.poster_token);
        if (ticket !== this._ticket || this._owner !== shareOwner()) return;
        if (!['pending', 'ready', 'failed', 'expired', 'none'].includes(state.status) || state.path !== targetPath(this._type, this._key)) throw new Error('海报状态无效，请重新生成。');
        this.setData({ status: state.status, title: state.title, image: '' });
        if (state.status === 'ready' && state.image_path) {
            const image = await posterImage(state.image_path, share.poster_token);
            if (ticket === this._ticket && this._owner === shareOwner()) this.setData({ image });
        }
    },
    showError(error: unknown, ticket: number) { if (ticket === this._ticket) this.setData({ image: '', status: 'failed', error: error instanceof Error ? error.message : '海报未能生成，请稍后重试。' }); },
    viewTarget() { if (this.data.status !== 'unavailable') wx.redirectTo({ url: targetPath(this._type, this._key) }); },
    preview() { if (this.data.image) wx.previewImage({ urls: [this.data.image], current: this.data.image, showmenu: false }); },
    onShareAppMessage() { return friendShare(this._type, this._key, this.data.title || '球王影像'); },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.reLaunch({ url: '/pages/home/index' }); },
});
