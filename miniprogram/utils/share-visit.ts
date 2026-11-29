import { shareOwner, shareRequest } from './shares';

let pending: { code: string; path: string } | null = null;
let timer: ReturnType<typeof setInterval> | null = null;
let foreground = true, interrupted = true, busy = false, epoch = 0;
let visit: { id: string; receipt: string } | null = null;
let owner = '', device = '';
let merging = false;

function rememberProof() {
    if (!visit || !owner.endsWith('|guest')) return;
    try { wx.setStorageSync('mini_share_proof:' + owner.split('|')[0], { ...visit, device, expires: Date.now() + 30 * 60 * 1000 }); } catch { /* 不影响普通浏览。 */ }
}

export async function mergeShareVisit() {
    if (merging || shareOwner().endsWith('|guest')) return;
    const key = 'mini_share_proof:' + shareOwner().split('|')[0];
    let proof: {id: string; receipt: string; device: string; expires: number};
    try { proof = wx.getStorageSync(key); } catch { return; }
    if (!proof || proof.expires <= Date.now()) return;
    merging = true;
    try {
        await shareRequest('auth/promotion/merge', 'POST', { id: proof.id, receipt: proof.receipt, device: proof.device });
        if (wx.getStorageSync(key)?.receipt === proof.receipt) wx.removeStorageSync(key);
    } catch { /* 合并失败不伪报计入，不清除更新后的其他凭证；后续显示服务端真实累计。 */ }
    finally { merging = false; }
}

export function stopShareVisit() {
    epoch++; if (timer) clearInterval(timer); timer = null; pending = null; visit = null; busy = false;
}

export function shareVisitVisibility(visible: boolean) { foreground = visible; interrupted = true; }

export function beginShareVisit(code: string, path: string) {
    stopShareVisit(); pending = { code, path }; owner = shareOwner(); interrupted = true;
    try {
        const storageKey = 'mini_share_device:' + owner.split('|')[0];
        device = String(wx.getStorageSync(storageKey) || '');
        // 匿名去重线索，不作为身份或安全凭证；安全凭证由服务端另行签发。
        if (!/^[0-9a-f-]{36}$/i.test(device)) { device = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => { const r = Math.floor(Math.random() * 16); return (c === 'x' ? r : (r & 3) | 8).toString(16); }); wx.setStorageSync(storageKey, device); }
    } catch { stopShareVisit(); return; }
    timer = setInterval(() => { void pulse(); }, 2000);
}

function targetVisible(): boolean {
    const page = getCurrentPages().slice(-1)[0];
    if (!page || !pending || !foreground) return false;
    const route = '/' + page.route;
    if (route !== pending.path.split('?')[0] || page.data.loading || page.data.error || page.data.unavailable) return false;
    if (route === '/pages/home/index') return !!page.data.home;
    const resource = page.data.response?.photo?.id || page.data.response?.album?.slug || page.data.response?.topic?.slug;
    return !!resource && pending.path.split('=')[1] === encodeURIComponent(resource);
}

export async function pulse() {
    if (!pending || busy) return;
    if (owner !== shareOwner()) { stopShareVisit(); return; }
    const visible = targetVisible(); if (!visible) interrupted = true;
    if (!visit && !visible) return;
    const ticket = epoch; busy = true;
    try {
        if (!visit) {
            const result = await shareRequest<{id: string; receipt: string}>('share-visits', 'POST', { code: pending.code, device });
            if (ticket !== epoch) return;
            if (!/^[0-9a-f-]{36}$/i.test(result.id) || !/^[a-zA-Z0-9]{48}$/.test(result.receipt)) throw new Error('访问凭证无效');
            visit = result; interrupted = true; rememberProof();
        } else {
            const active = visible && !interrupted; interrupted = !visible;
            const result = await shareRequest<{done: boolean; receipt?: string}>('share-visits/' + visit.id + '/tick', 'POST', { device, receipt: visit.receipt, visible: active });
            if (ticket !== epoch) return;
            if (result.receipt) { visit.receipt = result.receipt; rememberProof(); }
            if (result.done) { stopShareVisit(); return; }
            if (!result.receipt || !/^[a-zA-Z0-9]{48}$/.test(result.receipt)) throw new Error('访问凭证失效');
            visit.receipt = result.receipt;
        }
    } catch { if (ticket === epoch) stopShareVisit(); /* 写请求结果不明时不重放，也不伪报推广成功。 */ }
    finally { if (ticket === epoch) busy = false; }
}
