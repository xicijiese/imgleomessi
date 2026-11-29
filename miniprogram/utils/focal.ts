// 将原图等比铺满封面框，焦点百分比决定超出部分从哪一侧裁去。
export function focalLayout(width: number, height: number, boxWidth: number, boxHeight: number, x = 50, y = 50): string {
    if (![width, height, boxWidth, boxHeight].every(value => Number.isFinite(value) && value > 0)) return 'width:100%;height:100%;left:0;top:0';
    const scale = Math.max(boxWidth / width, boxHeight / height);
    const w = width * scale, h = height * scale;
    const clamp = (value: number) => Number.isFinite(value) ? Math.max(0, Math.min(100, value)) : 50;
    return `width:${w}px;height:${h}px;left:${(boxWidth - w) * clamp(x) / 100}px;top:${(boxHeight - h) * clamp(y) / 100}px`;
}
