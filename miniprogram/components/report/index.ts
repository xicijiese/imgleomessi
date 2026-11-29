import { apiOrigin } from '../../utils/config';
import { hasAccount } from '../../utils/interactions';
import { submitReport } from '../../utils/report';

const fields = [{value:'',label:'请选择举报原因'},{value:'spam',label:'垃圾广告'},{value:'abuse',label:'攻击辱骂'},{value:'copyright',label:'版权或来源问题'},{value:'misleading',label:'误导或不实信息'},{value:'other',label:'其他'}];
Component({
    properties: { photoId: { type: String, value: '', observer() { this.reset(); } }, theme: { type: String, value: 'dark' } },
    options: { pureDataPattern: /^_/ },
    data: { visible: false, expanded: false, fields, selected: fields[0], content: '', busy: false, error: '', result: '',
        _owner: '', _ticket: 0, _commentId: 0, _submission: null as { key: string; content: string; field: string } | null },
    lifetimes: { detached() { this.reset(); } },
    pageLifetimes: { hide() { this.reset(); } },
    methods: {
        ignoreTap() {},
        owner() { return hasAccount() ? apiOrigin() + '|' + String(wx.getStorageSync('mini_token')) : ''; },
        reset() { this.data._ticket++; this.data._submission = null; this.data._owner = ''; this.setData({ visible: false, expanded: false, content: '', busy: false, error: '', result: '' }); },
        open(comment: number) {
            const owner = this.owner();
            if (!owner) { wx.navigateTo({ url: '/pages/login/index' }); return; }
            if (owner !== this.data._owner) this.reset();
            if (!Number.isInteger(comment) || comment <= 0) return;
            if (this.data._commentId !== comment) this.reset();
            this.data._commentId = comment; this.data._owner = owner; this.setData({ visible: true });
        },
        close() { if (!this.data.busy) this.setData({ visible: false, expanded: false }); },
        noop() {}, toggle() { if (!this.data.busy) this.setData({ expanded: !this.data.expanded }); },
        select(event: WechatMiniprogram.TouchEvent) {
            const selected = fields.find(f => f.value === event.currentTarget.dataset.value);
            if (selected && !this.data.busy) this.setData({ selected, expanded: false, error: '', result: '' });
        },
        input(event: WechatMiniprogram.Input) { this.setData({ content: event.detail.value, error: '', result: '' }); },
        async submit() {
            if (this.data.busy) return;
            if (!this.owner() || this.owner() !== this.data._owner) { this.reset(); wx.navigateTo({ url: '/pages/login/index' }); return; }
            const content = this.data.content.trim(), field = this.data.selected.value, ticket = this.data._ticket, owner = this.data._owner;
            if (!field || content.length > 500) { this.setData({ error: '请选择举报原因，补充说明最多500字。' }); return; }
            const old = this.data._submission;
            if (!old || old.content !== content || old.field !== field) {
                const key = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const n = Math.floor(Math.random() * 16); return (c === 'x' ? n : (n & 3) | 8).toString(16); });
                this.data._submission = { key, content, field };
            }
            this.setData({ busy: true, error: '', result: '' });
            try {
                const status = await submitReport(this.properties.photoId, this.data._commentId, { request_id: this.data._submission!.key, reason: field, details: content });
                if (ticket !== this.data._ticket || owner !== this.owner()) return;
                this.data._submission = null;
                this.setData({ content: '', result: status === 'pending' ? '举报已提交，等待处理。' : '本次提交已确认，请在本人记录中查看当前处理状态。' });
            } catch (error) { if (ticket === this.data._ticket && owner === this.owner()) this.setData({ error: error instanceof Error ? error.message : '提交未确认，请保留原文重试。' }); }
            finally { if (ticket === this.data._ticket && owner === this.owner()) this.setData({ busy: false }); }
        },
    },
});
