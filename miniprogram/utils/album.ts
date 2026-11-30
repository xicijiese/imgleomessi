import { PhotoItem } from './home';

export interface AlbumDetailPayload {
    schema_version: number; config_version: number;
    album: { slug: string; title: string; count: number; description?: string | null };
    photos: { data: PhotoItem[]; page: number; has_more: boolean; next_page: number | null };
}
