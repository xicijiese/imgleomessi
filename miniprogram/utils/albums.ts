import { GalleryGroup } from './gallery';

export interface AlbumItem { slug: string; title: string; count: number; focal?: { x: number; y: number }; image_url: string | null; fallback_url: string | null }
export interface AlbumsPayload {
    schema_version: number; config_version: number; recommendation_version: number;
    filters: { q: string; categories: Record<string, number>; sort: string };
    groups: GalleryGroup[];
    sorts: { value: string; label: string }[];
    albums: { data: AlbumItem[]; total: number; page: number; has_more: boolean; next_page: number | null };
}
