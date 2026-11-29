export type Theme = 'light' | 'dark';

export function readTheme(): { theme: Theme; failed: boolean } {
    try { const chosen = wx.getStorageSync('mini_theme'); const fallback = wx.getStorageSync('mini_default_theme'); return { theme: (chosen === 'light' || chosen === 'dark' ? chosen : fallback === 'light' ? 'light' : 'dark'), failed: false }; }
    catch { return { theme: 'dark', failed: true }; }
}

export function applyTheme(theme: Theme) {
    const backgroundColor = theme === 'light' ? '#fffdf7' : '#171717';
    wx.setNavigationBarColor({ frontColor: theme === 'light' ? '#000000' : '#ffffff', backgroundColor });
    wx.setBackgroundColor({ backgroundColor });
}

// 只清本程序明确拥有的可恢复记录，不能全清存储误删登录、配色或开发入口。
export function clearLocalRecords() { wx.removeStorageSync('mini_gallery_history'); }
export function localRecordCount(): number { return wx.getStorageInfoSync().keys.includes('mini_gallery_history') ? 1 : 0; }
