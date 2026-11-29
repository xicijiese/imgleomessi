import { readTheme, applyTheme, Theme } from '../../utils/preferences';

Page({
    ignoreTap() {},
    data: { theme: 'dark', top: 24, navHeight: 44, capsuleWidth: 100, readFailed: false, feedback: '' },
    onLoad() { const c = wx.getMenuButtonBoundingClientRect(), s = wx.getWindowInfo(); this.setData({ top: s.statusBarHeight, navHeight: Math.max(44, (c.top - s.statusBarHeight) * 2 + c.height), capsuleWidth: s.windowWidth - c.left + 8 }); },
    onShow() { const result = readTheme(); this.setData({ theme: result.theme, readFailed: result.failed, feedback: '' }); applyTheme(result.theme); },
    choose(event: WechatMiniprogram.TouchEvent) {
        const value = event.currentTarget.dataset.theme;
        if (value !== 'light' && value !== 'dark') return;
        try { wx.setStorageSync('mini_theme', value); this.setData({ theme: value, readFailed: false, feedback: '已切换为' + (value === 'light' ? '浅色' : '深色') + '，已记住本设备选择。' }); applyTheme(value as Theme); }
        catch { this.setData({ feedback: '保存失败，仍保持原来的外观，请重试。' }); }
    },
    back() { if (getCurrentPages().length > 1) wx.navigateBack(); else wx.redirectTo({ url: '/pages/settings/index' }); },
});
