import { format, formatDistanceToNow, isPast, isToday, isTomorrow, parseISO } from 'date-fns';

export function relativeTime(value?: string | null): string {
    if (!value) return '';
    try {
        return formatDistanceToNow(parseISO(value), { addSuffix: true });
    } catch {
        return '';
    }
}

export function shortDate(value?: string | null): string {
    if (!value) return '';
    try {
        return format(parseISO(value), 'MMM d, yyyy');
    } catch {
        return '';
    }
}

export function dateTime(value?: string | null): string {
    if (!value) return '';
    try {
        return format(parseISO(value), 'MMM d, yyyy · HH:mm');
    } catch {
        return '';
    }
}

export function dueLabel(value?: string | null): string {
    if (!value) return '';
    try {
        const date = parseISO(value);
        if (isToday(date)) return 'Today';
        if (isTomorrow(date)) return 'Tomorrow';
        const formatted = format(date, 'MMM d');
        return isPast(date) ? `Overdue · ${formatted}` : formatted;
    } catch {
        return '';
    }
}

export function formatBytes(bytes?: number | null): string {
    if (!bytes) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    return `${(bytes / 1024 ** index).toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
}

export function initials(name?: string | null): string {
    if (!name) return '?';
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
}

export const statusStyles: Record<string, string> = {
    backlog: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    todo: 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
    in_progress: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
    in_review: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300',
    done: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    cancelled: 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
    running: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    active: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    stopped: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    live: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    building: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
    failed: 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
    scheduled: 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
    ended: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    pending: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
};

export const priorityStyles: Record<string, string> = {
    low: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    medium: 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
    high: 'bg-orange-100 text-orange-700 dark:bg-orange-950 dark:text-orange-300',
    urgent: 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
};

export function humanize(value?: string | null): string {
    if (!value) return '';
    return value.replace(/_/g, ' ').replace(/\b\w/g, (char) => char.toUpperCase());
}
