export interface TimelineImage { image_url: string | null; fallback_url: string | null }
export interface TimelinePhoto extends TimelineImage { id: string; title: string; date: string }
export interface TimelineAlbum extends TimelineImage { slug: string; title: string; count: number }
export interface TimelinePayload {
    schema_version: number; year: number | null; month: number | null;
    years: { year: number; count: number }[]; months: { month: number; label: string }[];
    filters: { q: string; sort: string }; sorts: { value: string; label: string }[]; albums: TimelineAlbum[];
    photos: { data: TimelinePhoto[]; total: number; page: number; has_more: boolean; next_page: number | null };
}
