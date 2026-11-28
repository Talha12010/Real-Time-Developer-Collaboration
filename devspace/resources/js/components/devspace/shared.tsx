import { Link } from '@inertiajs/react';
import { type LucideIcon } from 'lucide-react';

import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { initials, statusStyles } from '@/lib/format';
import type { UserSummary } from '@/types/devspace';

export function UserAvatar({ user, className }: { user?: UserSummary | null; className?: string }) {
    return (
        <Avatar className={cn('size-8', className)}>
            {user?.avatar_url && <AvatarImage src={user.avatar_url} alt={user.name} />}
            <AvatarFallback className="text-xs">{initials(user?.name)}</AvatarFallback>
        </Avatar>
    );
}

export function StatusBadge({ status, label }: { status?: string | null; label?: string }) {
    if (!status) return null;
    return (
        <Badge variant="outline" className={cn('border-transparent capitalize', statusStyles[status] ?? 'bg-muted')}>
            {label ?? status.replace(/_/g, ' ')}
        </Badge>
    );
}

export function EmptyState({
    icon: Icon,
    title,
    description,
    action,
}: {
    icon: LucideIcon;
    title: string;
    description?: string;
    action?: { label: string; href?: string; onClick?: () => void };
}) {
    return (
        <div className="flex flex-col items-center justify-center rounded-xl border border-dashed p-10 text-center">
            <Icon className="text-muted-foreground size-8" />
            <p className="mt-3 text-sm font-medium">{title}</p>
            {description && <p className="text-muted-foreground mt-1 max-w-sm text-xs">{description}</p>}
            {action &&
                (action.href ? (
                    <Link href={action.href} className="text-primary mt-3 text-sm font-medium hover:underline">
                        {action.label}
                    </Link>
                ) : (
                    <button onClick={action.onClick} className="text-primary mt-3 text-sm font-medium hover:underline">
                        {action.label}
                    </button>
                ))}
        </div>
    );
}

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    accent,
}: {
    label: string;
    value: string | number;
    hint?: string;
    icon: LucideIcon;
    accent?: string;
}) {
    return (
        <div className="bg-card rounded-xl border p-4">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
                    <p className="mt-2 text-2xl font-semibold">{value}</p>
                    {hint && <p className="text-muted-foreground mt-1 text-xs">{hint}</p>}
                </div>
                <span className={cn('rounded-lg p-2', accent ?? 'bg-primary/10 text-primary')}>
                    <Icon className="size-4" />
                </span>
            </div>
        </div>
    );
}

export function PageHeader({
    title,
    description,
    actions,
}: {
    title: string;
    description?: string;
    actions?: React.ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                {description && <p className="text-muted-foreground mt-1 text-sm">{description}</p>}
            </div>
            {actions && <div className="flex items-center gap-2">{actions}</div>}
        </div>
    );
}
