import { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
}

export type AppPageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    canAccessAdmin: boolean;
    sidebarOpen: boolean;
};

export interface User {
    id: number;
    name: string;
    email: string | null;
    phone?: string | null;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;

export interface SeoPayload {
    title: string;
    description: string;
    canonical_url: string;
    robots: string | null;
    og: {
        title: string;
        description: string;
        type: string;
        url: string;
        image: string | null;
    };
    twitter: {
        card: string;
        title: string;
        description: string;
        image: string | null;
    };
}
