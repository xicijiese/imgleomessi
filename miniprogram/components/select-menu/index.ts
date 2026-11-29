import { dropdownLayout } from '../../utils/dropdown';

Component({
    properties: { options: { type: Array, value: [] }, value: { type: Number, value: 0 }, anchor: { type: Object, value: { left: 0, top: 0, width: 160, height: 44 } }, theme: { type: String, value: 'dark' } },
    data: { layout: { left: 12, top: 0, width: 160, height: 44, up: false } },
    lifetimes: { attached() { this.place(); } },
    observers: { 'anchor, options'() { this.place(); } },
    methods: {
        ignoreTap() {},
        place() {
            const window = wx.getWindowInfo();
            this.setData({ layout: dropdownLayout(this.data.anchor, this.data.options.length, window.windowWidth, window.windowHeight, window.statusBarHeight + 44) });
        },
        choose(event: WechatMiniprogram.TouchEvent) {
            const index = Number(event.currentTarget.dataset.index);
            if (Number.isInteger(index) && index >= 0 && index < this.data.options.length) this.triggerEvent('change', { index });
        },
        close() { this.triggerEvent('close'); }, preventMove() {},
    },
});
