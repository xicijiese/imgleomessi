import { apiOrigin } from './config';
import { clearAccount } from './account';
import { RequestError } from './request';

export interface Profile {
    pending_email?: string | null;
    email_binding_enabled?: boolean;
    name: string; avatar: string; has_avatar: boolean; profile_bio: string | null;
    profile_public: boolean; profile_version: number; phone: string | null; email: string | null;
    phone_verified: boolean; email_verified: boolean;
}
export function validProfile(value: Profile): boolean {
    return !!value && typeof value.name === 'string' && typeof value.avatar === 'string'
        && typeof value.has_avatar === 'boolean' && (value.profile_bio === null || typeof value.profile_bio === 'string')
        && typeof value.profile_public === 'boolean' && Number.isSafeInteger(value.profile_version) && value.profile_version >= 0
        && (value.phone === null || typeof value.phone === 'string') && (value.email === null || typeof value.email === 'string')
        && typeof value.phone_verified === 'boolean' && typeof value.email_verified === 'boolean';
}
// 写入只发一次；网络中断可能发生在服务端保存后，必须重读确认，不能自动重发。
export function saveProfile(data: { name: string; profile_bio: string; profile_public: boolean; profile_version: number; remove_avatar: boolean }) {
    return writeProfile<Profile>(data, '', validProfile);
}
export function savePhone(data: { phone: string; current_password: string; profile_version: number }) {
    return writeProfile<Profile>(data, '/phone', validProfile);
}
export interface PendingEmail { pending_email: string; delivery: 'local' | 'sent' }
export function startEmail(data: { email: string; current_password: string; profile_version: number }) {
    return writeProfile<PendingEmail>(data, '/email', value => !!value && typeof value.pending_email === 'string' && ['local', 'sent'].includes(value.delivery));
}
function writeProfile<T>(data: Record<string, unknown>, suffix: string, valid: (value: T) => boolean) {
    const origin = apiOrigin(), token = wx.getStorageSync('mini_token_origin') === origin ? String(wx.getStorageSync('mini_token') || '') : '';
    let task: WechatMiniprogram.RequestTask | undefined, cancelled = false;
    let rejectPending: (error: RequestError) => void = () => {};
    const promise = new Promise<T>((resolve, reject) => {
        rejectPending = reject;
        if (!token) { reject(new RequestError('401', '请先登录。')); return; }
        task = wx.request<{ data?: T; errors?: { phone?: string[] } }>({ url: origin + '/api/mini/v1/auth/profile' + suffix, method: suffix === '/email' ? 'POST' : 'PUT', data, timeout: 10000,
            header: { Accept: 'application/json', Authorization: 'Bearer ' + token },
            success(response) {
                if (cancelled) return;
                if (apiOrigin() !== origin || wx.getStorageSync('mini_token_origin') !== origin || wx.getStorageSync('mini_token') !== token) {
                    reject(new RequestError('ENV_CHANGED', '账号或连接环境已变化，请重新打开页面。')); return;
                }
                if (response.statusCode === 200 && valid(response.data?.data as T)) { resolve(response.data.data!); return; }
                if (response.statusCode === 401) clearAccount(origin, token);
                const message: Record<number, string> = { 401: '登录已失效，请重新登录。', 409: '资料或协议已更新，请重新读取后再修改；若仍提示协议变化，请重新登录。',
                    422: '请检查昵称、简介和公开设置后重试。', 429: '操作频繁，请稍后重试。', 503: '资料服务暂不可用，请稍后再试。' };
                if (suffix === '/email') message[422] = '请核对原账号密码与邮箱地址；邮箱不能被其他账号占用。';
                if (suffix === '/phone') message[422] = response.data?.errors?.phone ? '该手机号不可用，请检查格式或更换号码。' : '请核对原账号密码和新手机号后重试。';
                reject(new RequestError(String(response.statusCode), message[response.statusCode] || '保存结果未能确认，请重新读取资料后再操作。'));
            },
            fail() { if (!cancelled) reject(new RequestError('NETWORK', '保存结果未能确认，请重新读取资料后再操作。')); },
        });
    });
    return { promise, abort() { cancelled = true; task?.abort(); rejectPending(new RequestError('ABORTED', '操作已取消。')); } };
}

export function uploadProfile(data: Record<string, string | number | boolean>, path: string) {
    const origin = apiOrigin(), token = String(wx.getStorageSync('mini_token') || '');
    let task: WechatMiniprogram.UploadTask | undefined, rejectPending: (e: RequestError) => void = () => {}, cancelled = false;
    const promise = new Promise<Profile>((resolve, reject) => {
        rejectPending = reject;
        if (!token || wx.getStorageSync('mini_token_origin') !== origin) { reject(new RequestError('401', '请先登录。')); return; }
        task = wx.uploadFile({ url: origin + '/api/mini/v1/auth/profile/avatar', filePath: path, name: 'avatar',
            formData: Object.fromEntries(Object.entries(data).map(([k,v])=>[k, typeof v === 'boolean' ? (v?'1':'0') : String(v)])),
            timeout: 30000, header: { Accept: 'application/json', Authorization: 'Bearer ' + token },
            success(r) {
                if (cancelled) return;
                if (apiOrigin() !== origin || wx.getStorageSync('mini_token') !== token || wx.getStorageSync('mini_token_origin') !== origin) { reject(new RequestError('ENV_CHANGED','账号或环境已变化，请重新读取。')); return; }
                if (r.statusCode === 401) clearAccount(origin, token);
                if (r.statusCode === 413) { reject(new RequestError('413','上传文件或请求过大，请选择更小的头像（最大2MB）。')); return; }
                let value: {data?:Profile; message?:unknown; errors?:Record<string,unknown>}; try {value=JSON.parse(r.data);} catch { reject(new RequestError('RESULT','保存结果未确认，请重新读取。')); return; }
                if (r.statusCode===200 && validProfile(value.data as Profile)) {resolve(value.data!);return;}
                const messages:Record<number,string>={401:'登录已失效，请重新登录。',403:'账号暂不可用，请联系管理员。',422:'提交资料未通过校验，请核对头像、昵称、简介及公开设置。',409:'资料已更新，请重新读取后修改。',503:'头像内容检查暂不可用，原头像保持不变。',429:'操作频繁，请稍后重试。'};
                if (r.statusCode === 422 && value.errors && typeof value.errors === 'object') {
                    const fields = ['avatar','name','profile_bio','profile_public','profile_version','remove_avatar'];
                    const errors = fields.flatMap(field => Array.isArray(value.errors?.[field]) ? value.errors![field] as unknown[] : [])
                        .filter((message): message is string => typeof message === 'string' && /[\u3400-\u9fff]/.test(message) && !message.includes('validation.'));
                    if (errors.length) messages[422] = errors.slice(0, 3).join('；');
                } else if (r.statusCode === 422 && value.message === '图片未通过内容检查，请选择其他头像。') {
                    messages[422] = value.message;
                }
                reject(new RequestError(String(r.statusCode), messages[r.statusCode]||'保存结果未确认，请重新读取。'));
            }, fail(){if(!cancelled) reject(new RequestError('NETWORK','保存结果未确认，请重新读取。'));}
        });
    });
    return {promise,abort(){cancelled=true;task?.abort();rejectPending(new RequestError('ABORTED','已取消'));}};
}
