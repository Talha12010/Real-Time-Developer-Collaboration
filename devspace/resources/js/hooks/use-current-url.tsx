import { usePage } from '@inertiajs/react';

export function useCurrentUrl() {
    const { url } = usePage();
    const path = url.split('?')[0];

    const isCurrentUrl = (pattern: string): boolean => {
        if (pattern === path) return true;

        if (pattern.endsWith('*')) {
            const prefix = pattern.slice(0, -1);
            return path === prefix.replace(/\/$/, '') || path.startsWith(prefix);
        }

        return false;
    };

    return { url: path, isCurrentUrl };
}
