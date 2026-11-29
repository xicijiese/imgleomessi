import { PREVIEW_BUILD } from './utils/build';
import { resolveSharedLaunch } from './utils/shares';
import { getJson } from './utils/request';
import { readTheme, applyTheme } from './utils/preferences';
import { shareVisitVisibility, mergeShareVisit } from './utils/share-visit';

App({
    globalData: { previewBuild: PREVIEW_BUILD, shareVisitVisibility, mergeShareVisit },
    onShow(options) {
        shareVisitVisibility(true);
        void mergeShareVisit();
        void resolveSharedLaunch(options.query || {});
        void getJson<{theme: string}>('/api/mini/v1/appearance').promise.then(result => {
            if (result.theme !== 'light' && result.theme !== 'dark') return;
            try { wx.setStorageSync('mini_default_theme', result.theme); } catch { return; }
            const page = getCurrentPages().slice(-1)[0];
            // 后台默认不覆盖设备手动选择；异步读取只更新当前可见页面。
            if (page) { const theme = readTheme().theme; page.setData({ theme }); applyTheme(theme); }
        }).catch(() => { /* 配置暂不可用时保留已有外观，不阻断内容浏览。 */ });
    },
    onHide() { shareVisitVisibility(false); },
});
