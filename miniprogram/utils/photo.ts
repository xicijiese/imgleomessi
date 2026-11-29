import { PhotoItem } from './home';

export interface PhotoDetailPayload {
    schema_version: number;
    photo: PhotoItem & {
        career_stages: string[];
        year: string | null;
        event_date: string | null;
        albums: { title: string; slug: string }[];
        source_platforms: string[];
        tags: string[];
    };
    suggestions: PhotoItem[];
}
