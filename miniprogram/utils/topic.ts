import { AlbumItem } from './albums';

export interface TopicDetailPayload {
    schema_version: number; config_version: number;
    topic: { slug: string; title: string; description: string; count: number; image_url: string | null; fallback_url: string | null };
    albums: { data: AlbumItem[]; page: number; has_more: boolean; next_page: number | null };
}
