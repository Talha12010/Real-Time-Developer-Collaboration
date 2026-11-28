import { CheckCircle2, Info, X, XCircle } from 'lucide-react';
import { useSyncExternalStore } from 'react';

import { cn } from '@/lib/utils';

export type ToastVariant = 'default' | 'success' | 'error';

export interface ToastItem {
    id: number;
    title: string;
    description?: string;
    variant: ToastVariant;
}

let counter = 0;
let items: ToastItem[] = [];
const listeners = new Set<() => void>();

function emit() {
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

function remove(id: number) {
    items = items.filter((item) => item.id !== id);
    emit();
}

export function toast(input: { title: string; description?: string; variant?: ToastVariant }) {
    const item: ToastItem = {
        id: ++counter,
        title: input.title,
        description: input.description,
        variant: input.variant ?? 'default',
    };

    items = [...items, item];
    emit();
    window.setTimeout(() => remove(item.id), 4500);

    return item.id;
}

export function dismissToast(id: number) {
    remove(id);
}

const icons = {
    default: Info,
    success: CheckCircle2,
    error: XCircle,
};

const styles = {
    default: 'border-border bg-background text-foreground',
    success: 'border-emerald-500/30 bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
    error: 'border-red-500/30 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100',
};

export function Toaster() {
    const current = useSyncExternalStore(subscribe, () => items, () => items);

    if (current.length === 0) return null;

    return (
        <div className="pointer-events-none fixed right-4 bottom-4 z-[100] flex w-80 flex-col gap-2">
            {current.map((item) => {
                const Icon = icons[item.variant];

                return (
                    <div
                        key={item.id}
                        className={cn('pointer-events-auto flex items-start gap-3 rounded-lg border p-3 shadow-lg', styles[item.variant])}
                    >
                        <Icon className="mt-0.5 size-4 shrink-0" />
                        <div className="min-w-0 flex-1">
                            <p className="text-sm font-medium">{item.title}</p>
                            {item.description && <p className="text-muted-foreground mt-0.5 text-xs">{item.description}</p>}
                        </div>
                        <button className="opacity-60 hover:opacity-100" onClick={() => remove(item.id)} aria-label="Dismiss">
                            <X className="size-4" />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}
