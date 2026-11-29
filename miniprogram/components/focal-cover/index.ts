import { focalLayout } from '../../utils/focal';

Component({
    properties: { src: { type: String, value: '' }, focal: { type: Object, value: { x: 50, y: 50 } } },
    data: { imageStyle: 'width:100%;height:100%;left:0;top:0', imageWidth: 0, imageHeight: 0 },
    observers: { focal() { this.measure(); }, src() { this.setData({ imageWidth: 0, imageHeight: 0, imageStyle: 'width:100%;height:100%;left:0;top:0' }); } },
    lifetimes: { ready() { this.measure(); } },
    methods: {
        ignoreTap() {},
        loaded(event: WechatMiniprogram.CustomEvent<{ width: number; height: number }>) {
            if (event.currentTarget.dataset.src !== this.data.src) return;
            this.setData({ imageWidth: event.detail.width, imageHeight: event.detail.height }); this.measure();
        },
        measure() {
            const src = this.data.src;
            this.createSelectorQuery().select('.focal-box').boundingClientRect(rect => {
                if (!rect || Array.isArray(rect) || src !== this.data.src) return;
                this.setData({ imageStyle: focalLayout(this.data.imageWidth, this.data.imageHeight, rect.width, rect.height, Number(this.data.focal?.x ?? 50), Number(this.data.focal?.y ?? 50)) });
            }).exec();
        },
        failed() { this.triggerEvent('error'); },
    },
});
