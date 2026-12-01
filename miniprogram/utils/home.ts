export interface Target {
    page: string;
    id?: string;
    section?: string;
    url?: string;
    dialog?: SocialDialog;
}
export interface SocialDialog {
    title: string;
    items: { platform: string; account: string; icon_url?: string | null }[];
}
export interface ImageItem {
    focal?: { x: number; y: number };
    title: string;
    image_url: string | null;
    fallback_url?: string | null;
    target?: Target;
}
export interface PhotoItem extends ImageItem {
    id: string;
    width: number | null;
    height: number | null;
}
export interface HomePayload {
    schema_version: number;
    config_version: number;
    name: string;
    default_theme: 'light' | 'dark';
    carousel?: { autoplay: boolean; interval: number };
    banners: ImageItem[];
    shortcuts: { title: string; target: Target; icon_url?: string | null }[];
    notices: { title: string; body: string }[];
    topics: { slug: string; title: string; image_url: string | null }[];
    menus: { title: string; category_id: number }[];
    selected_category_id: number;
    photos: {
        data: PhotoItem[];
        next_cursor: string | null;
        has_more: boolean;
    };
}

export function waterfall(items: PhotoItem[]): [PhotoItem[], PhotoItem[]] {
    const columns: [PhotoItem[], PhotoItem[]] = [[], []];
    const heights = [0, 0];
    for (const item of items) {
        const side = heights[0] <= heights[1] ? 0 : 1;
        columns[side].push(item);
        heights[side] +=
            item.width && item.height ? item.height / item.width : 1;
    }
    return columns;
}
