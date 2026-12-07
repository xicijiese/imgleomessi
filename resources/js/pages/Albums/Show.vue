<script setup lang="ts">
import AlbumThumbnailGrid from '@/components/AlbumThumbnailGrid.vue';
import AlbumViewMode from '@/components/AlbumViewMode.vue';
import PublicHeader from '@/components/PublicHeader.vue';
import SeoHead from '@/components/SeoHead.vue';
import { useLightboxBackdrop } from '@/composables/useLightboxBackdrop';
import PhotoDetail from '@/pages/Photos/Show.vue';
import type { SeoPayload } from '@/types';
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    ImageOff,
    LoaderCircle,
    X,
} from 'lucide-vue-next';
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import '../../../css/archive-browser.css';
import './Albums.css';
import './Slideshow.css';

type Detail = InstanceType<typeof PhotoDetail>['$props']['photoDetail'];
interface AlbumDetailPayload {
    site: Detail['site'];
    navigation: Detail['navigation'];
    seo: SeoPayload;
    album: {
        title: string;
        slug: string;
        description: string | null;
        published_at: string | null;
    };
    filters: { sort: string };
    filter_options: { sorts: { value: string; label: string }[] };
    photos: {
        data: {
            id: number;
            uuid: string;
            title: string;
            image_url: string | null;
            alt: string;
        }[];
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
            from: number | null;
            to: number | null;
        };
        links: { prev: string | null; next: string | null };
    };
    viewer: {
        position: number;
        total: number;
        previous_url: string | null;
        next_url: string | null;
    };
    current_photo: Detail | null;
    filmstrip: AlbumDetailPayload['photos']['data'];
}
const props = defineProps<{ albumDetail: AlbumDetailPayload }>();
const pending = ref(false);
const viewMode = ref<'slideshow' | 'grid'>('slideshow');
const gridCount = ref(60);
let gridScroll = 0;
const setViewMode = async (mode: 'slideshow' | 'grid') => {
    if (pending.value || mode === viewMode.value) return;
    if (viewMode.value === 'grid') gridScroll = window.scrollY;
    viewMode.value = mode;
    try {
        localStorage.setItem('album-view-mode', mode);
    } catch {
        /* 隐私模式下仅保留本次选择。 */
    }
    await nextTick();
    if (mode === 'grid')
        window.scrollTo({ top: gridScroll, behavior: 'instant' });
    else revealThumbnail();
};
const zoomDialog = ref<HTMLDialogElement | null>(null);
const zoomBackdrop = useLightboxBackdrop(() => closeZoom());
const zoomImageFailed = ref(false);
watch(
    () => props.albumDetail.current_photo?.photo.uuid,
    () => {
        zoomImageFailed.value = false;
    },
);
const closeZoom = () => {
    zoomDialog.value?.close();
    document
        .querySelector<HTMLElement>('.album-photo-detail .detail-viewer img')
        ?.focus({ preventScroll: true });
};
const failure = ref('');
const imageFailures = ref<Record<number, boolean>>({});
const filmstrip = ref<HTMLElement | null>(null);
const revealThumbnail = () => {
    const strip = filmstrip.value;
    const current = strip?.querySelector<HTMLElement>('[aria-current="true"]');
    if (strip && current)
        strip.scrollLeft +=
            current.getBoundingClientRect().left -
            strip.getBoundingClientRect().left -
            (strip.clientWidth - current.clientWidth) / 2;
};
watch(() => props.albumDetail.viewer.position, revealThumbnail, {
    flush: 'post',
});
const visit = (url: string | null, fromGrid = false) => {
    if (!url || pending.value) return;
    pending.value = true;
    failure.value = '';
    router.get(
        url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (fromGrid) {
                    gridScroll = window.scrollY;
                    viewMode.value = 'slideshow';
                    try {
                        localStorage.setItem('album-view-mode', 'slideshow');
                    } catch {
                        /* 保持页面可用。 */
                    }
                    window.scrollTo({ top: 0, behavior: 'instant' });
                }
            },
            onError: () => {
                failure.value = '切换失败，请重试。';
            },
            onFinish: () => {
                pending.value = false;
            },
        },
    );
};
const slideUrl = (position: number) =>
    `/albums/${props.albumDetail.album.slug}?${new URLSearchParams({ sort: props.albumDetail.filters.sort, slide: String(position) })}`;
const onKey = (event: KeyboardEvent) => {
    if (
        viewMode.value !== 'slideshow' ||
        event.defaultPrevented ||
        event.altKey ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey
    )
        return;
    const target = event.target as HTMLElement;
    const viewingZoom = zoomDialog.value?.open;
    if (
        !viewingZoom &&
        (target.closest(
            'input, textarea, select, button, a, [contenteditable="true"], [role="dialog"]',
        ) ||
            document.querySelector('dialog[open], [role="dialog"]'))
    )
        return;
    const url =
        event.key === 'ArrowLeft'
            ? props.albumDetail.viewer.previous_url
            : event.key === 'ArrowRight'
              ? props.albumDetail.viewer.next_url
              : null;
    if (url) {
        event.preventDefault();
        visit(url);
    }
};
let touch: { x: number; y: number } | null = null;
const touchStart = (event: TouchEvent) => {
    if (
        !(event.target as HTMLElement).closest(
            '.detail-viewer, .album-zoom-dialog',
        ) ||
        (event.target as HTMLElement).closest('button') ||
        event.touches.length !== 1
    ) {
        touch = null;
        return;
    }
    touch = { x: event.touches[0].clientX, y: event.touches[0].clientY };
};
const touchEnd = (event: TouchEvent) => {
    if (!touch || !event.changedTouches.length) return;
    const dx = event.changedTouches[0].clientX - touch.x;
    const dy = event.changedTouches[0].clientY - touch.y;
    touch = null;
    if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5)
        visit(
            dx < 0
                ? props.albumDetail.viewer.next_url
                : props.albumDetail.viewer.previous_url,
        );
};
onMounted(() => {
    try {
        if (localStorage.getItem('album-view-mode') === 'grid')
            viewMode.value = 'grid';
    } catch {
        /* 保留默认模式。 */
    }
    window.addEventListener('keydown', onKey);
    revealThumbnail();
});
onUnmounted(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <SeoHead :seo="albumDetail.seo" />
    <main
        class="archive-browser archive-albums album-slideshow"
        @touchstart.passive="touchStart"
        @touchend.passive="touchEnd"
        @touchcancel="touch = null"
    >
        <PublicHeader
            :navigation="albumDetail.navigation"
            :site="albumDetail.site"
            theme="afa"
        />
        <div
            v-if="!albumDetail.current_photo || failure"
            class="album-slideshow-heading"
        >
            <Link
                v-if="!albumDetail.current_photo"
                href="/albums"
                class="album-back"
                ><ArrowLeft :size="17" aria-hidden="true" />返回相册列表</Link
            >
            <p v-if="failure" role="alert">{{ failure }}</p>
        </div>
        <PhotoDetail
            v-if="albumDetail.current_photo"
            :key="albumDetail.current_photo.photo.uuid"
            :photo-detail="albumDetail.current_photo"
            embedded
            :content-hidden="viewMode === 'grid'"
            :share-album="{
                slug: albumDetail.album.slug,
                title: albumDetail.album.title,
            }"
            :aria-busy="pending"
            @zoom="zoomDialog?.showModal()"
        >
            <template #context-heading>
                <Link href="/albums" class="detail-back"
                    ><ArrowLeft
                        :size="17"
                        aria-hidden="true"
                    />返回相册列表</Link
                >
                <div class="album-slideshow-title">
                    <h1>{{ albumDetail.album.title }}</h1>
                    <span class="album-mode-count"
                        >{{ albumDetail.viewer.total }} 张图片</span
                    >
                </div>
            </template>
            <template #context-tools>
                <div class="album-mode-toolbar">
                    <AlbumViewMode
                        :mode="viewMode"
                        :disabled="pending"
                        @change="setViewMode"
                    />
                </div>
            </template>
            <template #context-gallery>
                <section
                    v-show="viewMode === 'grid'"
                    class="album-grid-section"
                >
                    <AlbumThumbnailGrid
                        :key="albumDetail.album.slug"
                        :photos="albumDetail.filmstrip"
                        :current-uuid="albumDetail.current_photo?.photo.uuid"
                        :pending="pending"
                        :initial-count="gridCount"
                        @loaded="gridCount = $event"
                        @select="(position) => visit(slideUrl(position), true)"
                    />
                </section>
            </template>
            <template #context-description>
                <p
                    v-if="albumDetail.album.description?.trim()"
                    class="album-description"
                >
                    {{ albumDetail.album.description }}
                </p>
            </template>
            <template #viewer-position>
                <div class="album-position-controls">
                    <button
                        type="button"
                        aria-label="工具栏上一张"
                        :disabled="pending || !albumDetail.viewer.previous_url"
                        @click="visit(albumDetail.viewer.previous_url)"
                    >
                        <ChevronLeft :size="18" aria-hidden="true" />
                    </button>
                    <p role="status" aria-live="polite" aria-atomic="true">
                        <strong>{{ albumDetail.viewer.position }}</strong> /
                        {{ albumDetail.viewer.total }} 张<span
                            v-if="pending"
                            class="album-loading"
                            ><LoaderCircle
                                :size="14"
                                aria-hidden="true"
                            />正在切换</span
                        >
                    </p>
                    <button
                        type="button"
                        aria-label="工具栏下一张"
                        :disabled="pending || !albumDetail.viewer.next_url"
                        @click="visit(albumDetail.viewer.next_url)"
                    >
                        <ChevronRight :size="18" aria-hidden="true" />
                    </button>
                </div>
            </template>
            <template #viewer-controls>
                <button
                    type="button"
                    class="album-slide-arrow album-slide-previous"
                    aria-label="相册上一张"
                    :disabled="pending || !albumDetail.viewer.previous_url"
                    @click="visit(albumDetail.viewer.previous_url)"
                >
                    <ChevronLeft :size="24" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="album-slide-arrow album-slide-next"
                    aria-label="相册下一张"
                    :disabled="pending || !albumDetail.viewer.next_url"
                    @click="visit(albumDetail.viewer.next_url)"
                >
                    <ChevronRight :size="24" aria-hidden="true" />
                </button>
            </template>
            <template #filmstrip>
                <nav
                    ref="filmstrip"
                    class="album-filmstrip"
                    aria-label="相册图片导航"
                >
                    <button
                        v-for="(photo, index) in albumDetail.filmstrip"
                        :key="photo.uuid"
                        type="button"
                        :aria-label="`查看第${index + 1}张：${photo.title}`"
                        :aria-current="
                            photo.uuid === albumDetail.current_photo.photo.uuid
                                ? 'true'
                                : undefined
                        "
                        :disabled="pending"
                        @click="visit(slideUrl(index + 1))"
                    >
                        <img
                            v-if="photo.image_url && !imageFailures[photo.id]"
                            :src="photo.image_url"
                            :alt="photo.alt"
                            loading="lazy"
                            @error="imageFailures[photo.id] = true"
                        /><ImageOff v-else :size="20" aria-hidden="true" />
                    </button>
                </nav>
            </template>
        </PhotoDetail>
        <dialog
            ref="zoomDialog"
            class="detail-zoom-dialog album-zoom-dialog"
            aria-label="相册放大浏览"
            :aria-busy="pending"
            @cancel.prevent="closeZoom"
            @pointerdown="zoomBackdrop.pointerDown"
            @click="zoomBackdrop.click"
        >
            <button
                type="button"
                class="detail-zoom-close"
                aria-label="关闭放大查看"
                @click="closeZoom"
            >
                <X :size="24" aria-hidden="true" />
            </button>
            <img
                v-if="
                    albumDetail.current_photo?.photo.image_url &&
                    !zoomImageFailed
                "
                :src="albumDetail.current_photo.photo.image_url"
                :alt="albumDetail.current_photo.photo.alt"
                @error="zoomImageFailed = true"
            />
            <div v-else class="detail-image-error">
                这张图片暂时无法显示，仍可切换其他图片。
            </div>
            <button
                type="button"
                class="album-slide-arrow album-slide-previous"
                aria-label="放大视图上一张"
                :disabled="pending || !albumDetail.viewer.previous_url"
                @click="visit(albumDetail.viewer.previous_url)"
            >
                <ChevronLeft :size="24" aria-hidden="true" />
            </button>
            <button
                type="button"
                class="album-slide-arrow album-slide-next"
                aria-label="放大视图下一张"
                :disabled="pending || !albumDetail.viewer.next_url"
                @click="visit(albumDetail.viewer.next_url)"
            >
                <ChevronRight :size="24" aria-hidden="true" />
            </button>
            <p aria-live="polite">
                {{ albumDetail.viewer.position }} /
                {{ albumDetail.viewer.total }} ·
                {{ albumDetail.current_photo?.photo.title }}
            </p>
        </dialog>
        <div v-if="!albumDetail.current_photo" class="album-slideshow-empty">
            <ImageOff :size="32" aria-hidden="true" />
            <p>这个相册暂时没有可浏览的公开图片。</p>
            <Link href="/albums">浏览其他相册</Link>
        </div>
    </main>
</template>
