import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';
import ts from 'typescript';

const exports = {};
vm.runInNewContext(ts.transpileModule(readFileSync(new URL('../utils/avatar-crop.ts', import.meta.url), 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText, { exports });
const { startCrop, cropBounds, zoomCrop, cropRegion } = exports;

test('长图取景为原图内正方形，大图缩小、小图不放大，64像素边界保留', () => {
    for (const [width, height, pixels] of [[1316, 2156, 512], [240, 320, 240], [64, 120, 64], [120, 64, 64]]) {
        const crop = startCrop(width, height, 342), region = cropRegion(crop);
        assert.equal(region.pixels, pixels);
        assert.equal(region.size, Math.min(width, height));
        assert.ok(region.x >= 0 && region.y >= 0);
        assert.ok(region.x + region.size <= width && region.y + region.size <= height);
    }
});

test('双指缩放以取景中心为锚点，缩小到底无留白，重置回居中', () => {
    const initial = startCrop(1200, 1800, 300), zoomed = zoomCrop(initial, 2, 150, 150);
    assert.equal(cropRegion(zoomed).x + cropRegion(zoomed).size / 2, 600);
    assert.equal(cropRegion(zoomed).y + cropRegion(zoomed).size / 2, 900);
    assert.equal(zoomCrop(zoomed, 0).scale, initial.base);
    assert.equal(startCrop(1200, 1800, 300).y, initial.y);
});

test('不同长宽和拖拽缩放下，裁切区域始终在原图内，输出不超过原取景或512', () => {
    let seed = 17;
    const random = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    for (let i = 0; i < 1000; i++) {
        const width = 64 + Math.floor(random() * 8000), height = 64 + Math.floor(random() * 8000);
        let crop = startCrop(width, height, 160 + Math.floor(random() * 250));
        crop = cropBounds({ ...zoomCrop(crop, random() * 8), x: (random() - .5) * 50000, y: (random() - .5) * 50000 });
        const region = cropRegion(crop);
        assert.ok(crop.x <= 0 && crop.y <= 0);
        assert.ok(crop.x + width * crop.scale >= crop.side - 1e-8);
        assert.ok(crop.y + height * crop.scale >= crop.side - 1e-8);
        assert.ok(region.x >= 0 && region.y >= 0 && region.x + region.size <= width + 1e-8 && region.y + region.size <= height + 1e-8);
        assert.ok(region.pixels <= 512 && region.pixels <= region.size + 1e-6);
    }
});
