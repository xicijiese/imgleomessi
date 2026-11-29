import { PhotoItem } from './home';

export interface GalleryGroup {
    id: number;
    name: string;
    slug: string;
    children: { id: number; name: string }[];
}
export interface GalleryPayload {
    schema_version: number; config_version: number; recommendation_version: number;
    filters: { q: string; sort: string; categories: Record<string, number>; date_from: string | null; date_to: string | null };
    groups: GalleryGroup[];
    sorts: { value: string; label: string }[];
    photos: { data: PhotoItem[]; total: number; page: number; has_more: boolean; next_page: number | null };
}
