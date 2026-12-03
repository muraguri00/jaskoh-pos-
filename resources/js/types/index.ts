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
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    phone?: string;
    national_id?: string;
    address?: string;
    city?: string;
    bio?: string;
    emergency_contact_name?: string;
    emergency_contact_phone?: string;
    role?: string;
    status?: string;
    tenant_id?: number;
    theme_preference?: {
        color_theme?: string;
        appearance?: 'light' | 'dark' | 'system';
        custom_gradient?: {
            c1: string;
            c2: string;
            c3: string;
            direction: string;
        };
    } | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;
