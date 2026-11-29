export interface TopicItem { slug: string; title: string; description: string; focal?: { x: number; y: number }; image_url: string | null; fallback_url: string | null }
export interface TopicsPayload {
    schema_version: number; config_version: number; recommendation_version: number; q: string;
    topics: { data: TopicItem[]; total: number; page: number; has_more: boolean; next_page: number | null };
}
