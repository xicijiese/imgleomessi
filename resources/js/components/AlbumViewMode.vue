<script setup lang="ts">
import { GalleryHorizontal, LayoutGrid } from 'lucide-vue-next';
defineProps<{ mode: 'slideshow' | 'grid'; disabled?: boolean }>();
defineEmits<{ change: [mode: 'slideshow' | 'grid'] }>();
</script>

<template>
    <div class="album-view-mode" role="group" aria-label="相册浏览模式">
        <button
            type="button"
            :aria-pressed="mode === 'slideshow'"
            :disabled="disabled"
            @click="$emit('change', 'slideshow')"
        >
            <GalleryHorizontal :size="17" aria-hidden="true" />幻灯片
        </button>
        <button
            type="button"
            :aria-pressed="mode === 'grid'"
            :disabled="disabled"
            @click="$emit('change', 'grid')"
        >
            <LayoutGrid :size="17" aria-hidden="true" />缩略图
        </button>
    </div>
</template>
