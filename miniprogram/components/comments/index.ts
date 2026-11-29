import { readQaImage } from '../../utils/qa-image';
import { getJson } from '../../utils/request';
import { hasAccount } from '../../utils/interactions';
import { apiOrigin } from '../../utils/config';
import { setCommentLike, submitComment } from '../../utils/comment-like';

interface Entry { id: number; display_content: string; segments: {text: string; image_url: string | null}[]; created_at: string; like_count: number; liked: boolean; reply_to: string | null;
    author: { name: string; avatar: string | null; badges: { id: number; name: string; image_url: string | null }[] };
    reply_count?: number; children?: Entry[]; expanded?: boolean; replyPage?: number; replyMore?: boolean; replyBusy?: boolean; replyError?: string }
interface Batch { data: Entry[]; page: number; has_more: boolean; total: number; pending?: {id: number; text: string; created_at: string; is_reply: boolean}[]; pending_total?: number }
interface Sticker { id: string; name: string; image_url: string | null }

Component({
    properties: { photoId: { type: String, value: '', observer() { if (this.data._active) { this.data._submission = null; this.resetEditor(); this.setData({ editorOpen:false, draft: '', replyTo: 0, replyName: '', submitError: '', submitResult: '' }); void this.load(); } } }, theme: { type: String, value: 'dark' } },
    options: { pureDataPattern: /^_/ },
    data: { entries: [] as Entry[], loading: false, error: '', moreError: '', hasMore: false, total: 0, likeBusy: 0, notice: '',
    editorOpen: false, _editorEpoch: 0, _pendingStickers: [] as Sticker[], _insertingSticker: false, _editor: null as WechatMiniprogram.EditorContext | null, signedIn: false, draft: '', replyTo: 0, replyName: '', sending: false, submitError: '', submitResult: '',
    pending: [] as NonNullable<Batch['pending']>, pendingTotal: 0,
    stickerOpen: false, stickerBusy: false, stickerError: '', stickerItems: [] as Sticker[], stickerMore: false, stickerTotal: 0, stickerScrollTarget: '',
    _stickers: [] as Sticker[], _stickerCount: 24, _stickerRequest: null as ReturnType<typeof getJson<{items: Sticker[]}>> | null,
    _submission: null as { key: string; content: string; reply: number; owner: string } | null,
    _active: false, _ticket: 0, _page: 0, _owner: '', _likeUncertain: false,
    _request: null as ReturnType<typeof getJson<Batch>> | null,
    _replies: {} as Record<number, ReturnType<typeof getJson<Batch>>> },
    lifetimes: { attached() { this.data._active = true; void this.load(); }, detached() { this.stop(); } },
    pageLifetimes: { show() { if (this.data._active && this.owner() !== this.data._owner) void this.load(); } },
    methods: {
        ignoreTap() {},
        owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
        prefix() { return this.data._owner ? '/api/mini/v1/auth/photos/' : '/api/mini/v1/photos/'; },
        stop() { this.resetEditor(); this.data._active = false; this.data._ticket++; this.data._request?.abort(); this.data._stickerRequest?.abort(); Object.values(this.data._replies).forEach(r => r.abort()); this.data._replies = {}; },
        async load(more = false) {
            if (!this.data._active || !this.properties.photoId || (more && (this.data.loading || !this.data.hasMore))) return;
            const ticket = ++this.data._ticket, id = this.properties.photoId; this.data._request?.abort();
            if (!more && this.data._owner !== this.owner()) { this.resetEditor(); this.setData({ editorOpen:false, draft: '', replyTo: 0, replyName: '', submitError: '', submitResult: '' }); }
            if (!more) { Object.values(this.data._replies).forEach(r => r.abort()); this.data._replies = {}; this.data._page = 0; this.data._owner = this.owner(); this.data._likeUncertain = false; }
            const owner = this.data._owner;
            if (this.data.signedIn !== !!owner) this.setData({ signedIn: !!owner });
            if (this.data._submission && this.data._submission.owner !== owner) { this.data._submission = null; this.resetEditor(); this.setData({ editorOpen:false, draft: '', replyTo: 0, replyName: '', submitError: '', submitResult: '' }); }
            this.setData({ loading: true, error: '', moreError: '', likeBusy: 0, notice: '', ...(!more ? { entries: [], total: 0, hasMore: false, pending: [], pendingTotal: 0 } : {}) });
            this.data._request = getJson<Batch>(this.prefix() + encodeURIComponent(id) + '/comments', { comment_page: this.data._page + 1 }, !!owner);
            try {
                const result = await this.data._request.promise;
                if (!this.data._active || ticket !== this.data._ticket || id !== this.properties.photoId || owner !== this.owner()) return;
                if (!Array.isArray(result.data) || !Number.isInteger(result.page) || typeof result.has_more !== 'boolean') throw new Error('评论数据暂不可用');
                const seen = new Set(this.data.entries.map(c => c.id)); this.data._page = result.page;
                this.setData({ entries: more ? this.data.entries.concat(result.data.filter(c => !seen.has(c.id))) : result.data, total: result.total, hasMore: result.has_more,
                    pending: owner ? result.pending ?? [] : [], pendingTotal: owner ? result.pending_total ?? 0 : 0 });
            } catch (error) { if (this.data._active && ticket === this.data._ticket) this.setData({ [more ? 'moreError' : 'error']: error instanceof Error ? error.message : '评论未能读取' }); }
            finally { if (this.data._active && ticket === this.data._ticket) { this.setData({ loading: false }); if (owner !== this.owner()) void this.load(); } }
        },
        more() { void this.load(true); }, retry() { void this.load(); },
        async replies(event: WechatMiniprogram.TouchEvent) {
            const id = Number(event.currentTarget.dataset.id), root = this.data.entries.find(c => c.id === id);
            if (!root || root.replyBusy) return;
            const more = event.currentTarget.dataset.more === true;
            if (!more && root.expanded) { this.update(id, { expanded: false }); return; }
            if (!more && root.children?.length) { this.update(id, { expanded: true }); return; }
            const ticket = this.data._ticket, photo = this.properties.photoId;
            this.update(id, { expanded: true, replyBusy: true, replyError: '' });
            const owner = this.data._owner;
            const request = getJson<Batch>(this.prefix() + encodeURIComponent(photo) + '/comments', { parent: id, reply_page: (more ? root.replyPage ?? 0 : 0) + 1 }, !!owner);
            this.data._replies[id] = request;
            try {
                const result = await request.promise;
                if (!this.data._active || ticket !== this.data._ticket || photo !== this.properties.photoId || owner !== this.owner()) return;
                const old = more ? root.children ?? [] : [], seen = new Set(old.map(c => c.id));
                this.update(id, { children: old.concat(result.data.filter(c => !seen.has(c.id))), replyPage: result.page, replyMore: result.has_more });
            } catch (error) { if (this.data._active && ticket === this.data._ticket) this.update(id, { replyError: error instanceof Error ? error.message : '回复未能读取' }); }
            finally { if (this.data._active && ticket === this.data._ticket) this.update(id, { replyBusy: false }); delete this.data._replies[id]; }
        },
        update(id: number, patch: Partial<Entry>) { this.setData({ entries: this.data.entries.map(c => c.id === id ? { ...c, ...patch } : c) }); },
        input(event: WechatMiniprogram.Input) { this.setData({ draft: event.detail.value, submitError: '', submitResult: '' }); },
        async toggleStickers() {
            if (!hasAccount()) { this.login(); return; }
            if (this.data.stickerOpen && !this.data.stickerError) { this.setData({ stickerOpen: false }); return; }
            this.setData({ stickerOpen: true, stickerError: '' }); this.blurForStickers();
            if (this.data._stickers.length || this.data.stickerBusy) return;
            const owner = this.owner(); this.setData({ stickerBusy: true });
            const request = getJson<{items: Sticker[]}>('/api/mini/v1/comment-stickers'); this.data._stickerRequest = request;
            try {
                const result = await request.promise;
                if (!this.data._active || owner !== this.owner()) return;
                if (!Array.isArray(result.items)) throw new Error('表情目录暂不可用');
                this.data._stickers = result.items;
                this.showStickers();
            } catch (error) { if (this.data._active && owner === this.owner()) this.setData({ stickerError: error instanceof Error ? error.message : '表情加载失败，请重试' }); }
            finally { if (this.data._active) this.setData({ stickerBusy: false }); }
        },
        showStickers() { this.setData({ stickerItems: this.data._stickers.slice(0, this.data._stickerCount), stickerTotal: this.data._stickers.length, stickerMore: this.data._stickerCount < this.data._stickers.length }); },
        moreStickers() {
            if (!this.data.stickerMore) return;
            const start = this.data.stickerItems.length;
            this.data._stickerCount += 24;
            this.showStickers();
            this.setData({stickerScrollTarget:'sticker-' + start});
        },
        editText() { if (!this.data.sending) this.setData({stickerOpen:false}); },
        blurForStickers() {
            if (!this.data.stickerOpen) return;
            this.data._editor?.blur?.();
            if (typeof wx.hideKeyboard === 'function') wx.hideKeyboard();
        },
        openEditor() { if (!this.data.sending && hasAccount()) this.setData({editorOpen:true}); },
        resetEditor() { this.data._editorEpoch++; this.data._editor = null; this.data._pendingStickers = []; this.data._insertingSticker = false; },
        editorReady() {
            const epoch = this.data._editorEpoch;
            this.createSelectorQuery().select('#comment-editor').context(result => {
                if (!this.data._active || epoch !== this.data._editorEpoch) return;
                this.data._editor = result.context as WechatMiniprogram.EditorContext;
                this.flushStickers();
            }).exec();
        },
        flushStickers() {
            const editor = this.data._editor, sticker = this.data._pendingStickers[0];
            if (!editor || !sticker || this.data._insertingSticker || !this.data._active) return;
            const epoch = this.data._editorEpoch;
            this.data._insertingSticker = true;
            this.blurForStickers();
            const finish = () => {
                if (epoch !== this.data._editorEpoch) return;
                this.data._pendingStickers.shift(); this.data._insertingSticker = false; this.flushStickers();
            };
            editor.insertImage({ src: sticker.image_url!, width:'32px', height:'32px', alt:sticker.name, nowrap:true, data:{miniStickerId:sticker.id},
                success: () => {
                    if (epoch !== this.data._editorEpoch) return;
                    this.blurForStickers();
                    editor.getContents({ success: result => {
                        if (epoch === this.data._editorEpoch) this.editorInput({ detail: { html: result.html } } as WechatMiniprogram.CustomEvent<{html:string}>);
                    }, complete: finish });
                },
                fail: () => {
                    if (epoch !== this.data._editorEpoch) return;
                    this.setData({submitError:'表情未能插入，请重新选择。'}); finish();
                },
            });
        },
        editorInput(event: WechatMiniprogram.CustomEvent<{html:string}>) {
            const html = event.detail.html || '';
            const content = html.replace(/<img\b[^>]*>/gi, tag => {
                const source = /src=["']([^"']+)["']/.exec(tag)?.[1];
                const custom = /data-custom=["']([^"']*)["']/i.exec(tag)?.[1] || '';
                const id = /(?:^|;)miniStickerId=([a-f0-9]{16})(?:;|$)/i.exec(custom)?.[1];
                const sticker = this.data._stickers.find(s => (id ? s.id === id : s.image_url === source));
                return sticker ? '[dy:' + sticker.id + ']' : '';
            }).replace(/<br\s*\/?>(?:\r?\n)?/gi, '\n').replace(/<\/p>/gi, '\n').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&').replace(/\n$/, '');
            this.setData({draft:content, submitError:content.length > 1000 ? '评论最多1000字，请删减后再提交。' : ''});
        },
        chooseSticker(event: WechatMiniprogram.TouchEvent) {
            const id = String(event.currentTarget.dataset.id);
            if (this.data.sending || !hasAccount() || !this.data._stickers.some(s => s.id === id)) return;
            if (this.data._owner !== this.owner()) { void this.load(); return; }
            const text = '[dy:' + id + ']';
            if ((this.data.draft.match(/\[dy:[^\]]+\]/g) ?? []).length + this.data._pendingStickers.length >= 20 || this.data.draft.length + (this.data._pendingStickers.length + 1) * text.length > 1000) { this.setData({ submitError: '每条评论最多20个图片表情，总长度不超过1000字。' }); return; }
            const sticker = this.data._stickers.find(s => s.id === id)!;
            if (!sticker.image_url) { this.setData({submitError:'表情图片暂不可用，请重新选择。'}); return; }
            this.data._pendingStickers.push(sticker);
            this.setData({ editorOpen:true, submitError: '' });
            this.flushStickers();
        },
        report(event: WechatMiniprogram.TouchEvent) { const id=Number(event.currentTarget.dataset.id); if(this.data.entries.flatMap(c=>[c,...(c.children??[])]).some(c=>c.id===id))this.selectComponent('#report-form')?.open(id); },
        login() { wx.navigateTo({ url: '/pages/login/index' }); },
        reply(event: WechatMiniprogram.TouchEvent) {
            if (!hasAccount()) { this.login(); return; }
            const id = Number(event.currentTarget.dataset.id), entry = this.data.entries.flatMap(c => [c, ...(c.children ?? [])]).find(c => c.id === id);
            if (entry && !this.data.sending) {
                const owner = this.owner();
                this.setData({ editorOpen:true, replyTo: id, replyName: entry.author.name, submitError: '', submitResult: '' }, () => {
                    if (this.data._active && this.data.replyTo === id && owner === this.owner()) this.triggerEvent('replyfocus');
                });
            }
        },
        cancelReply() { if (!this.data.sending) this.setData({ replyTo: 0, replyName: '' }); },
        async submit() {
            if (this.data._pendingStickers.length) return;
            if (this.data.sending) return;
            if (!hasAccount()) { this.login(); return; }
            if (this.data._owner !== this.owner()) { await this.load(); return; }
            const content = this.data.draft.trim(), reply = this.data.replyTo, owner = this.owner(), ticket = this.data._ticket;
            if (!content) { this.setData({ submitError: '请填写评论内容。' }); return; }
            if (content.length > 1000) { this.setData({submitError:'评论最多1000字，请删减后再提交。'}); return; }
            const old = this.data._submission;
            if (!old || old.content !== content || old.reply !== reply || old.owner !== owner) {
                // 仅作同一次提交的去重标识，不是登录凭据。
                const key = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const n = Math.floor(Math.random() * 16); return (c === 'x' ? n : (n & 3) | 8).toString(16); });
                this.data._submission = { key, content, reply, owner };
            }
            this.setData({ sending: true, submitError: '', submitResult: '' });
            try {
                const status = await submitComment(this.properties.photoId, { request_id: this.data._submission!.key, content, ...(reply ? { reply_to: reply } : {}) });
                if (!this.data._active || ticket !== this.data._ticket || owner !== this.owner()) return;
                this.data._submission = null;
                this.data._editor?.clear(); this.setData({ draft: '', replyTo: 0, replyName: '', submitResult: status === 'published' ? '评论已发布。' : '本次提交已确认，当前未公开。' });
                await this.load();
            } catch (error) { if (this.data._active && ticket === this.data._ticket && owner === this.owner()) this.setData({ submitError: error instanceof Error ? error.message : '提交未确认，请保留原文重试。' }); }
            finally { if (this.data._active && owner === this.owner()) this.setData({ sending: false }); }
        },
        async like(event: WechatMiniprogram.TouchEvent) {
            if (this.data.likeBusy || this.data.loading) return;
            if (!hasAccount()) { wx.navigateTo({ url: '/pages/login/index' }); return; }
            if (this.data._owner !== this.owner() || this.data._likeUncertain) { await this.load(); return; }
            const id = Number(event.currentTarget.dataset.id), entry = this.data.entries.flatMap(c => [c, ...(c.children ?? [])]).find(c => c.id === id);
            if (!entry) return;
            const ticket = this.data._ticket, owner = this.data._owner;
            this.setData({ likeBusy: id, notice: '' });
            try {
                const result = await setCommentLike(this.properties.photoId, id, !entry.liked);
                if (!this.data._active || ticket !== this.data._ticket || owner !== this.owner()) return;
                this.setData({ entries: this.data.entries.map(c => c.id === id ? { ...c, ...result } : { ...c, children: c.children?.map(r => r.id === id ? { ...r, ...result } : r) }) });
            } catch (error) { if (this.data._active && ticket === this.data._ticket && owner === this.owner()) { this.data._likeUncertain = true; this.setData({ notice: error instanceof Error ? error.message : '点赞未确认' }); } }
            finally { if (this.data._active && ticket === this.data._ticket) this.setData({ likeBusy: 0 }); }
        },
        async mediaError(event: WechatMiniprogram.ImageError) {
            const source = event.currentTarget.dataset.src, key = String(event.currentTarget.dataset.key), ticket = this.data._ticket;
            const local = await readQaImage(source);
            if (!this.data._active || ticket !== this.data._ticket) return;
            if (local) this.data._stickers = this.data._stickers.map(item => item.image_url === source ? { ...item, image_url: local } : item);
            this.setData({ [key]: local });
        },
    },
});
