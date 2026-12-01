import { readQaImage } from '../../utils/qa-image';
import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { getJson, RequestError } from '../../utils/request';
import { Profile, validProfile, saveProfile, savePhone, startEmail, uploadProfile, PendingEmail } from '../../utils/profile';
import { AvatarCrop, startCrop, cropBounds, zoomCrop, cropRegion } from '../../utils/avatar-crop';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, guest: true, loading: false, error: '', feedback: '', busy: false,
        profile: null as Profile | null, name: '', bio: '', public: false, removeAvatar: false, avatarFailed: false,
        phoneLabel: '', emailLabel: '', dirty: false, needsReload: false, contactOpen: false, contactBusy: false, contactPassword: '', contactPhone: '', contactFeedback: '', contactKind: 'phone', avatarPath: '', avatarPreparing: false, cropOpen: false, cropPath: '', cropSide: 300, cropWidth: 0, cropHeight: 0, cropX: 0, cropY: 0, cropZoom: 1, cropPixels: 0, cropFeedback: '', pendingEmail: '' },
    _active: true, _ticket: 0, _owner: '', _read: null as ReturnType<typeof getJson<Profile>> | null, _write: null as ReturnType<typeof saveProfile> | null, _contact: null as ReturnType<typeof savePhone> | null, _contactTicket: 0, _avatarTicket: 0, _email: null as ReturnType<typeof startEmail> | null,
    _choosingAvatar: false, _resumeAvatar: false,
    _crop: null as AvatarCrop | null, _cropPath: '',
    _cropOffset: null as { left: number; top: number } | null,
    _gesture: null as { crop: AvatarCrop; x: number; y: number; distance: number } | null,
    owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
    onLoad() { const c = wx.getMenuButtonBoundingClientRect(), s = wx.getWindowInfo(); this.setData({ top: s.statusBarHeight, navHeight: Math.max(44, (c.top - s.statusBarHeight) * 2 + c.height), capsuleWidth: s.windowWidth - c.left + 8 }); },
    onShow() { this._active = true; const theme = (wx.getStorageSync('mini_theme') || wx.getStorageSync('mini_default_theme')) === 'light' ? 'light' : 'dark'; this.setData({ theme }); wx.setNavigationBarColor({ frontColor: theme === 'light' ? '#000000' : '#ffffff', backgroundColor: theme === 'light' ? '#fffdf7' : '#171717' }); const resume = this._resumeAvatar; this._resumeAvatar = false; if (resume && this._owner === this.owner()) return; void this.load(); },
    onHide() { if (this._choosingAvatar) { this._resumeAvatar = true; this.setData({ contactPassword: '' }); return; } this.stop(); }, onUnload() { this.stop(); },
    clear() { this._crop = null; this._cropPath = ''; this._cropOffset = null; this._gesture = null; this.setData({ profile: null, name: '', bio: '', public: false, removeAvatar: false, phoneLabel: '', emailLabel: '', dirty: false, feedback: '', busy: false, loading: false, needsReload: false, contactOpen: false, contactBusy: false, contactPassword: '', contactPhone: '', contactFeedback: '', avatarPath: '', avatarPreparing: false, cropOpen: false, cropPath: '', cropFeedback: '', pendingEmail: '' }); },
    stop() { this._active = false; this._choosingAvatar = false; this._resumeAvatar = false; this._ticket++; this._read?.abort(); this._write?.abort(); this._contactTicket++; this._contact?.abort(); this._email?.abort(); this._avatarTicket++; this.clear(); },
    current(ticket: number, owner: string) { return this._active && this._ticket === ticket && owner === this.owner(); },
    accept(profile: Profile) {
        this.setData({ avatarPath: '', pendingEmail: profile.pending_email || '', profile, name: profile.name, bio: profile.profile_bio || '', public: profile.profile_public, removeAvatar: false, dirty: false, needsReload: false, avatarFailed: false,
            phoneLabel: profile.phone ? profile.phone.slice(0, 3) + '****' + profile.phone.slice(-4) : '未绑定',
            emailLabel: profile.email ? profile.email.slice(0, 1) + '***@' + profile.email.split('@').slice(1).join('@') : '未绑定' });
    },
    async load() {
        const ticket = ++this._ticket, owner = this.owner(); this._owner = owner; this._read?.abort(); this._write?.abort(); this.clear();
        this.setData({ guest: !owner, loading: !!owner, error: '' }); if (!owner) return;
        this._read = getJson<Profile>('/api/mini/v1/auth/profile', {}, true);
        try { const profile = await this._read.promise; if (!this.current(ticket, owner)) return; if (!validProfile(profile)) throw new Error('资料数据暂不可用，请重新读取。'); this.accept(profile); }
        catch (e) { if (this.current(ticket, owner)) this.setData({ error: e instanceof Error ? e.message : '资料未能加载，请重试。' }); }
        finally { if (this._active && ticket === this._ticket) { if (owner !== this.owner()) { this.clear(); this.setData({ guest: !this.owner() }); } this.setData({ loading: false }); } }
    },
    change(event: WechatMiniprogram.Input) { if (this.data.busy || this._owner !== this.owner() || !this.data.profile) return; const field = String(event.currentTarget.dataset.field); if (field === 'name' || field === 'bio') { this.setData({ [field]: event.detail.value, feedback: '' }); this.changed(); } },
    visibility(event: WechatMiniprogram.SwitchChange) { if (this.data.busy || this._owner !== this.owner() || !this.data.profile) return; this.setData({ public: event.detail.value }); this.changed(); },
    changed() { const p = this.data.profile; this.setData({ dirty: !!p && (this.data.name !== p.name || this.data.bio !== (p.profile_bio || '') || this.data.public !== p.profile_public || this.data.removeAvatar || !!this.data.avatarPath) }); },
    async save() {
        if (this.data.busy || this.data.avatarPreparing || this.data.cropOpen || this.data.contactOpen || !this.data.profile || this.data.needsReload) return;
        const owner = this.owner(); if (!owner || owner !== this._owner) { this.clear(); this.setData({ guest: !owner }); return; }
        if (!this.data.name.trim() || Array.from(this.data.name).length > 255 || Array.from(this.data.bio).length > 240) { this.setData({ feedback: '请填写昵称（最多255字），简介最多240字。' }); return; }
        const ticket = ++this._ticket; this.setData({ busy: true, feedback: '' });
        const data = { name: this.data.name.trim(), profile_bio: this.data.bio, profile_public: this.data.public, profile_version: this.data.profile.profile_version, remove_avatar: this.data.removeAvatar };
        this._write = this.data.avatarPath ? uploadProfile(data, this.data.avatarPath) : saveProfile(data);
        try { const profile = await this._write.promise; if (!this.current(ticket, owner)) return; const local = await readQaImage(profile.avatar); if (!this.current(ticket, owner)) return; if (local) profile.avatar = local; this.accept(profile); this.getOpenerEventChannel?.()?.emit?.('profileSaved', profile); this.setData({ feedback: '资料已保存，两端共用资料已更新。' }); }
        catch (e) {
            if (!this._active || ticket !== this._ticket) return;
            if (owner !== this.owner()) { this.clear(); this.setData({ guest: !this.owner() }); return; }
            const code = e instanceof RequestError ? e.code : '';
            this.setData({ feedback: e instanceof Error ? e.message : '保存结果未能确认，请重新读取。', needsReload: !['422', '429', '503'].includes(code) });
        } finally { if (this._active && ticket === this._ticket) { if (owner !== this.owner()) { this.clear(); this.setData({ guest: !this.owner() }); } this.setData({ busy: false }); } }
    },
    reload() { if (this.data.busy) return; if (!this.data.dirty) { void this.load(); return; } wx.showModal({ title: '重新读取资料', content: '这会放弃当前未保存的修改，读取最新资料。', confirmText: '重新读取', success: r => { if (r.confirm && this._active) void this.load(); } }); },
    avatar() {
        if (this.data.busy || this.data.avatarPreparing || this.data.cropOpen || !this.data.profile || this._owner !== this.owner()) return;
        const owner = this.owner(); wx.showActionSheet({ itemList: ['选择图片', '恢复默认头像'], success: r => {
            if (!this._active || this.data.busy || owner !== this.owner()) return;
            if (r.tapIndex === 0) { this.chooseAvatar(); return; }
            if (this.data.profile?.has_avatar || this.data.avatarPath) { this.setData({ avatarPath: '', removeAvatar: true, avatarFailed: false }); this.changed(); }
        } });
    },
    chooseAvatar() {
        if (this._choosingAvatar || this.data.avatarPreparing || this.data.cropOpen || this.data.busy || this.data.contactOpen || !this.data.profile || this._owner !== this.owner()) return;
        const owner=this.owner(), ticket=++this._avatarTicket; this._choosingAvatar = true;
        wx.chooseMedia({count:1,mediaType:['image'],sourceType:['album','camera'],success:r=>{
            const file=r.tempFiles[0];if(!file||!this._active||ticket!==this._avatarTicket||owner!==this.owner())return;
            this.setData({avatarPreparing:true,feedback:'正在处理头像…'});
            this.prepareAvatar(file.tempFilePath,owner,ticket);
        },complete:()=>{if(ticket===this._avatarTicket)this._choosingAvatar=false;}});
    },
    prepareAvatar(path: string, owner: string, ticket: number) {
        wx.getImageInfo({ src: path, success: image => {
            if (!this._active || ticket !== this._avatarTicket || owner !== this.owner()) return;
            if (!['jpg', 'jpeg', 'png', 'webp'].includes(image.type.toLowerCase()) || image.width < 64 || image.height < 64) {
                this.setData({ avatarPreparing: false, feedback: `请选择JPG、PNG或WebP图片，宽和高均不能小于64像素（当前${image.width}×${image.height}）。` }); return;
            }
            const window = wx.getWindowInfo();
            const side = Math.floor(Math.min(window.windowWidth - 48, Math.max(160, window.windowHeight - this.data.top - this.data.navHeight - 260)));
            this._cropPath = path; this._crop = startCrop(image.width, image.height, side);
            this.setData({ cropOpen: true, cropPath: path, cropSide: side, avatarPreparing: false, feedback: '', cropFeedback: '' }); this.renderCrop();
            this._cropOffset = null;
            wx.nextTick(() => wx.createSelectorQuery().in(this).select('.avatar-crop-stage').boundingClientRect().exec(result => {
                if (this._active && ticket === this._avatarTicket && owner === this.owner() && this.data.cropOpen && result[0]) this._cropOffset = { left: result[0].left, top: result[0].top };
            }));
        }, fail: () => {
            if (this._active && ticket === this._avatarTicket && owner === this.owner()) this.setData({ avatarPreparing: false, feedback: '图片未能读取，请重新选择。' });
        } });
    },
    renderCrop() {
        const crop = this._crop; if (!crop) return;
        const region = cropRegion(crop);
        this.setData({ cropWidth: crop.width * crop.scale, cropHeight: crop.height * crop.scale, cropX: crop.x, cropY: crop.y, cropZoom: crop.scale / crop.base, cropPixels: region.pixels, cropFeedback: region.pixels < 64 ? '当前取景不足64×64像素，请缩小图片或更换清晰图片。' : '' });
    },
    cropTouchStart(event: WechatMiniprogram.TouchEvent) {
        if (!this._crop || !this._cropOffset || this.data.avatarPreparing) return;
        const touches = event.touches;
        if (!touches.length) { this._gesture = null; return; }
        const a = touches[0], b = touches[1];
        this._gesture = { crop: { ...this._crop }, x: b ? (a.clientX + b.clientX) / 2 : a.clientX, y: b ? (a.clientY + b.clientY) / 2 : a.clientY, distance: b ? Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY) : 0 };
    },
    cropTouchMove(event: WechatMiniprogram.TouchEvent) {
        const gesture = this._gesture; if (!gesture || !this._crop || this.data.avatarPreparing || !event.touches.length) return;
        const a = event.touches[0], b = event.touches[1];
        if (!!b !== (gesture.distance > 0)) { this.cropTouchStart(event); return; }
        if (b) {
            const distance = Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY), cx = (a.clientX + b.clientX) / 2, cy = (a.clientY + b.clientY) / 2;
            // 手指中心相对选框的位置从触摸坐标读取，避免页面顶部安全区影响缩放锚点。
            const offsetX = this._cropOffset!.left, offsetY = this._cropOffset!.top;
            this._crop = zoomCrop(gesture.crop, gesture.crop.scale / gesture.crop.base * distance / gesture.distance, gesture.x - offsetX, gesture.y - offsetY, cx - offsetX, cy - offsetY);
        } else this._crop = cropBounds({ ...gesture.crop, x: gesture.crop.x + a.clientX - gesture.x, y: gesture.crop.y + a.clientY - gesture.y });
        this.renderCrop();
    },
    cropZoom(event: WechatMiniprogram.SliderChange) {
        if (!this._crop || this.data.avatarPreparing) return;
        this._gesture = null; this._crop = zoomCrop(this._crop, event.detail.value); this.renderCrop();
    },
    resetCrop() {
        if (!this._crop || this.data.avatarPreparing) return;
        this._gesture = null; this._crop = startCrop(this._crop.width, this._crop.height, this._crop.side); this.renderCrop();
    },
    cancelCrop() {
        this._avatarTicket++; this._crop = null; this._cropPath = ''; this._cropOffset = null; this._gesture = null;
        this.setData({ cropOpen: false, cropPath: '', avatarPreparing: false, cropFeedback: '' });
    },
    confirmCrop() {
        const crop = this._crop, owner = this.owner();
        if (!crop || !this.data.cropOpen || this.data.avatarPreparing || !owner || owner !== this._owner) return;
        const region = cropRegion(crop); if (region.pixels < 64) return;
        const ticket = ++this._avatarTicket, path = this._cropPath;
        const current = () => this._active && ticket === this._avatarTicket && owner === this.owner() && this.data.cropOpen;
        this.setData({ avatarPreparing: true, cropFeedback: '' }); this._gesture = null;
        let finished = false;
        const fail = () => { if (finished) return; finished = true; clearTimeout(timer); if (current()) this.setData({ avatarPreparing: false, cropFeedback: '头像处理失败，请重试或取消后重新选择图片。' }); };
        const timer = setTimeout(fail, 12000);
        wx.createSelectorQuery().in(this).select('#avatar-crop-canvas').fields({ node: true, size: true }).exec(result => {
            if (!current() || finished) { clearTimeout(timer); return; }
            const canvas = result[0]?.node as WechatMiniprogram.Canvas | undefined;
            if (!canvas) { fail(); return; }
            canvas.width = region.pixels; canvas.height = region.pixels;
            const image = canvas.createImage(); image.onerror = fail;
            image.onload = () => {
                if (!current() || finished) { clearTimeout(timer); return; }
                try {
                    const context = canvas.getContext('2d');
                    context.fillStyle = '#fffdf7'; context.fillRect(0, 0, region.pixels, region.pixels);
                    context.drawImage(image, region.x, region.y, region.size, region.size, 0, 0, region.pixels, region.pixels);
                    wx.canvasToTempFilePath({ canvas, x: 0, y: 0, width: region.pixels, height: region.pixels, destWidth: region.pixels, destHeight: region.pixels, fileType: 'jpg', quality: 0.9, success: output => {
                        if (!current() || finished) { clearTimeout(timer); return; }
                        wx.getFileSystemManager().getFileInfo({ filePath: output.tempFilePath, success: file => {
                            if (!current() || finished) { clearTimeout(timer); return; }
                            if (!file.size || file.size > 2 * 1024 * 1024) { fail(); return; }
                            wx.getImageInfo({ src: output.tempFilePath, success: info => {
                                if (!current() || finished) { clearTimeout(timer); return; }
                                if (info.width !== region.pixels || info.height !== region.pixels) { fail(); return; }
                                finished = true; clearTimeout(timer); this._crop = null; this._cropPath = '';
                                this.setData({ cropOpen: false, cropPath: '', avatarPreparing: false, avatarPath: output.tempFilePath, removeAvatar: false, avatarFailed: false, feedback: `头像已裁切为${region.pixels}×${region.pixels}像素，请保存资料。` }); this.changed();
                            }, fail });
                        }, fail });
                    }, fail }, this);
                } catch { fail(); }
            };
            image.src = path;
        });
    },
    contact(event: WechatMiniprogram.TouchEvent) {
        if (this.data.busy || this.data.needsReload || !this.data.profile || this._owner !== this.owner()) return;
        if (event.currentTarget.dataset.kind === 'email' && this.data.profile.email_binding_enabled !== true) { wx.showModal({ title: '邮箱功能已预留', content: '邮件验证暂未开放。已有邮箱或手机号加密码登录，以及已关联微信登录仍可使用。', showCancel: false }); return; }
        this.setData({ contactKind: event.currentTarget.dataset.kind === 'phone' ? 'phone' : 'email', contactOpen: true, contactPassword: '', contactPhone: '', contactFeedback: '' });
    },
    contactInput(event: WechatMiniprogram.Input) {
        if (this.data.contactBusy || !this.data.contactOpen) return;
        const field = String(event.currentTarget.dataset.field);
        if (field === 'contactPassword' || field === 'contactPhone') this.setData({ [field]: event.detail.value, contactFeedback: '' });
    },
    closeContact() { if (this.data.contactBusy) return; this._contactTicket++; this.setData({ contactOpen: false, contactPassword: '', contactPhone: '', contactFeedback: '' }); },
    async saveContact() {
        if (!this.data.contactOpen || this.data.contactBusy || this.data.needsReload || !this.data.profile) return;
        const owner = this.owner(); if (!owner || owner !== this._owner) { this.clear(); this.setData({ guest: !owner }); return; }
        if (!this.data.contactPassword || !(this.data.contactKind === 'phone' ? /^1[3-9]\d{9}$/.test(this.data.contactPhone.trim()) : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.data.contactPhone.trim()))) { this.setData({ contactFeedback: '请填写原账号密码和有效的联系方式。' }); return; }
        const ticket = ++this._contactTicket;
        this.setData({ contactBusy: true, contactFeedback: '' });
        let pending: Promise<Profile | PendingEmail>;
        if (this.data.contactKind === 'phone') { this._contact = savePhone({ current_password: this.data.contactPassword, phone: this.data.contactPhone.trim(), profile_version: this.data.profile.profile_version }); pending = this._contact.promise; }
        else { this._email = startEmail({ current_password: this.data.contactPassword, email: this.data.contactPhone.trim().toLowerCase(), profile_version: this.data.profile.profile_version }); pending = this._email.promise; }
        try {
            const result = await pending;
            if ('delivery' in result) { if (this._active && ticket === this._contactTicket && owner === this.owner()) this.setData({ pendingEmail: result.pending_email, contactFeedback: result.delivery === 'local' ? '本地已生成验证邮件，但未实际投递。原邮箱未改变。' : '验证邮件已发送，点击邮件链接确认后才会启用新邮箱。' }); return; }
            const profile = result;
            if (!this._active || ticket !== this._contactTicket || owner !== this.owner()) return;
            // 独立联系方式保存不覆盖同页尚未保存的公开资料草稿。
            this.setData({ profile, phoneLabel: profile.phone ? profile.phone.slice(0, 3) + '****' + profile.phone.slice(-4) : '未绑定', contactFeedback: '手机号已更新，仍为未验证状态。' }); this.changed();
        } catch (e) {
            if (!this._active || ticket !== this._contactTicket || owner !== this.owner()) return;
            const code = e instanceof RequestError ? e.code : '';
            this.setData({ contactFeedback: e instanceof Error ? e.message : '修改结果未能确认，请重新读取。', needsReload: !['422', '429', '503'].includes(code) });
        } finally {
            if (this._active && ticket === this._contactTicket) {
                this.setData({ contactBusy: false, contactPassword: '' });
                if (owner !== this.owner()) { this.clear(); this.setData({ guest: !this.owner() }); }
            }
        }
    },
    openSecurity(event: WechatMiniprogram.TouchEvent) { const page = event.currentTarget.dataset.page; if (!this.data.busy && (page === 'security' || page === 'password')) wx.navigateTo({url:'/pages/'+page+'/index'}); },
    noop() {},
    async avatarError(event: WechatMiniprogram.ImageError) {
        const source = String(event.currentTarget.dataset.src || ''), owner = this.owner(), ticket = this._ticket;
        if (!source || source !== (this.data.avatarPath || this.data.profile?.avatar)) return;
        const local = await readQaImage(source);
        if (!this._active || ticket !== this._ticket || owner !== this.owner() || source !== (this.data.avatarPath || this.data.profile?.avatar)) return;
        this.setData(local ? { 'profile.avatar': local, avatarFailed: false } : { avatarFailed: true });
    }, login() { wx.navigateTo({ url: '/pages/login/index' }); },
    leave() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/me/index' }); },
    back() { if (this.data.cropOpen) { this.cancelCrop(); return; } if (this.data.contactOpen && !this.data.contactBusy) { this.closeContact(); return; } if (!this.data.dirty && !this.data.busy && !this.data.contactBusy) { this.leave(); return; } wx.showModal({ title: '返回个人中心', content: this.data.busy || this.data.contactBusy ? '保存结果尚未确认，离开后请重新读取资料核对。' : '还有未保存的修改，确定放弃并返回吗？', confirmText: '返回', success: r => { if (r.confirm && this._active) this.leave(); } }); },
});
