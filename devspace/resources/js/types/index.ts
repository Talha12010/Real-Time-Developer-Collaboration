import { LucideIcon } from 'lucide-react';

import type { OrganizationSummary } from './devspace';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    badge?: number;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    organizations: OrganizationSummary[];
    notifications_count: number;
    flash: {
        success?: string | null;
        error?: string | null;
    };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    username?: string | null;
    email: string;
    avatar?: string;
    avatar_url?: string | null;
    initials?: string;
    headline?: string | null;
    timezone?: string | null;
    is_admin?: boolean;
    email_verified?: boolean;
    current_organization?: { id: number; name: string; slug: string } | null;
    organization_role?: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
