export type AvatarCrop = { width: number; height: number; side: number; scale: number; base: number; x: number; y: number };

export function cropBounds(crop: AvatarCrop): AvatarCrop {
    return { ...crop, x: Math.min(0, Math.max(crop.side - crop.width * crop.scale, crop.x)), y: Math.min(0, Math.max(crop.side - crop.height * crop.scale, crop.y)) };
}

export function startCrop(width: number, height: number, side: number): AvatarCrop {
    const base = Math.max(side / width, side / height);
    return { width, height, side, base, scale: base, x: (side - width * base) / 2, y: (side - height * base) / 2 };
}

// 以手指中心为缩放锚点，再约束图片覆盖选框。
export function zoomCrop(crop: AvatarCrop, zoom: number, fromX = crop.side / 2, fromY = crop.side / 2, toX = fromX, toY = fromY): AvatarCrop {
    const scale = crop.base * Math.max(1, Math.min(6, zoom)), ratio = scale / crop.scale;
    return cropBounds({ ...crop, scale, x: toX - (fromX - crop.x) * ratio, y: toY - (fromY - crop.y) * ratio });
}

export function cropRegion(crop: AvatarCrop) {
    const size = Math.min(crop.width, crop.height, crop.side / crop.scale);
    return { x: Math.max(0, Math.min(crop.width - size, -crop.x / crop.scale)), y: Math.max(0, Math.min(crop.height - size, -crop.y / crop.scale)), size, pixels: Math.min(512, Math.floor(size + 1e-6)) };
}
