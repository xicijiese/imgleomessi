<script setup lang="ts">
import { ImageOff } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

const props = defineProps<{
    photos: {
        id: number;
        uuid: string;
        title: string;
        image_url: string | null;
        alt: string;
    }[];
    currentUuid?: string;
    pending: boolean;
    initialCount?: number;
}>();
const emit = defineEmits<{
    select: [position: number];
    loaded: [count: number];
}>();
const count = ref(props.initialCount ?? 60);
const visible = computed(() => props.photos.slice(0, count.value));
const sentinel = ref<HTMLElement | null>(null);
const failures = ref<Record<string, boolean>>({});
const loadMore = () => {
    count.value = Math.min(count.value + 60, props.photos.length);
    emit('loaded', count.value);
};
let observer: IntersectionObserver | undefined;
onMounted(() => {
    if (!('IntersectionObserver' in window)) return;
    observer = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) loadMore();
        },
        { rootMargin: '200px' },
    );
    if (sentinel.value) observer.observe(sentinel.value);
});
onUnmounted(() => observer?.disconnect());
</script>

<template>
    <div class="album-grid" aria-label="相册全部图片" :aria-busy="pending">
        <button
            v-for="(photo, index) in visible"
            :key="photo.uuid"
            type="button"
            :disabled="pending"
            :aria-label="`查看第${index + 1}张：${photo.title}`"
            :aria-current="photo.uuid === currentUuid ? 'true' : undefined"
            @click="$emit('select', index + 1)"
        >
            <img
                v-if="photo.image_url && !failures[photo.uuid]"
                :src="photo.image_url"
                :alt="photo.alt"
                loading="lazy"
                decoding="async"
                @error="failures[photo.uuid] = true"
            />
            <span v-else class="album-grid-placeholder"
                ><ImageOff :size="24" aria-hidden="true" />预览不可用</span
            >
            <span class="album-grid-number">{{ index + 1 }}</span>
            <span v-if="photo.uuid === currentUuid" class="album-grid-current"
                >当前图片</span
            >
        </button>
    </div>
    <div ref="sentinel" class="album-grid-load" role="status">
        <button v-if="count < photos.length" type="button" @click="loadMore">
            加载更多（已显示 {{ visible.length }} / {{ photos.length }} 张）
        </button>
        <p v-else>已显示全部 {{ photos.length }} 张图片</p>
    </div>
</template>
