function isPrivateHost(host: unknown): host is string {
    if (typeof host !== 'string') return false;
    const parts = host.split('.');
    if (
        parts.length === 4 &&
        parts.every((part) => /^(0|[1-9]\d{0,2})$/.test(part) && Number(part) <= 255)
    ) {
        const [a, b] = parts.map(Number);
        if (a === 10 || (a === 172 && b >= 16 && b <= 31) || (a === 192 && b === 168))
            return true;
    }
    return false;
}

// 本机开发地址仅用于开发版；体验/正式版始终使用已确认的网站域名。
export function apiOrigin(): string {
    if (wx.getAccountInfoSync().miniProgram.envVersion !== 'develop')
        return 'https://img.leomessi.cn';

    // 最近使用冷启动可能不再携带扫码参数，只记住已通过校验的开发地址。
    const host = wx.getLaunchOptionsSync().query?.miniQaHost;
    if (isPrivateHost(host)) {
        try { wx.setStorageSync('mini_qa_host', host); } catch { /* 存储失败不阻断当前扫码预览。 */ }
        return `http://${host}:8018`;
    }
    try {
        const saved = wx.getStorageSync('mini_qa_host');
        if (isPrivateHost(saved)) return `http://${saved}:8018`;
    } catch { /* 无本地记录时沿用电脑模拟器地址。 */ }
    return 'http://127.0.0.1:8017';
}
