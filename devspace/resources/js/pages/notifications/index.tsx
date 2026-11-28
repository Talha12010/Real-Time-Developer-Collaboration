import { Head, router } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import {
    Bell,
    BellRing,
    Check,
    CheckCheck,
    ChevronLeft,
    ChevronRight,
    GitPullRequest,
    Mail,
    MessageSquare,
    Rocket,
    Trash2,
    UserPlus,
    Video,
} from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState, PageHeader } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { toast } from '@/components/ui/toast';
import AppLayout from '@/layouts/app-layout';
import { api, errorMessage } from '@/lib/api';
import { relativeTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notifications', href: '/notifications' }];

interface NotificationRow {
    id: string;
    kind?: string | null;
    title?: string | null;
    body?: string | null;
    url?: string | null;
    read_at?: string | null;
    created_at?: string | null;
}

interface Paginator {
    data: NotificationRow[];
    current_page: number;
    last_page: number;
    total: number;
}

const kindIcons: Record<string, typeof Bell> = {
    'chat.message': MessageSquare,
    'task.assigned': CheckCheck,
    'task.updated': CheckCheck,
    'task.comment': MessageSquare,
    'project.invitation': UserPlus,
    'organization.invitation': UserPlus,
    'meeting.invitation': Video,
    'git.pull_request': GitPullRequest,
    'deployment.status': Rocket,
    'workspace.ready': Rocket,
};

export default function NotificationsIndex({ notifications, unreadCount }: { notifications: Paginator; unreadCount: number }) {
    const page = usePage<SharedData>();
    const [rows, setRows] = useState<NotificationRow[]>(notifications.data);
    const [unread, setUnread] = useState(unreadCount);
    const [filter, setFilter] = useState<'all' | 'unread'>('all');
    const [busy, setBusy] = useState<string | null>(null);

    useEcho<{ payload: NotificationRow }>(
        `user.${page.props.auth.user.id}`,
        'notification.created',
        (event) => {
            setRows((current) => [{ ...event.payload, read_at: null }, ...current]);
            setUnread((value) => value + 1);
        },
        [page.props.auth.user.id],
    );

    const visible = useMemo(() => (filter === 'unread' ? rows.filter((row) => !row.read_at) : rows), [rows, filter]);

    const markRead = async (row: NotificationRow) => {
        if (row.read_at) return;
        setBusy(row.id);
        try {
            const response = await api.post<{ unread_count: number }>(`/api/notifications/${row.id}/read`);
            setRows((current) => current.map((entry) => (entry.id === row.id ? { ...entry, read_at: new Date().toISOString() } : entry)));
            setUnread(response.unread_count);
        } catch (error) {
            toast({ title: 'Could not update notification', description: errorMessage(error), variant: 'error' });
        } finally {
            setBusy(null);
        }
    };

    const markAll = async () => {
        setBusy('all');
        try {
            await api.post('/api/notifications/read-all');
            setRows((current) => current.map((entry) => ({ ...entry, read_at: entry.read_at ?? new Date().toISOString() })));
            setUnread(0);
        } catch (error) {
            toast({ title: 'Could not mark all as read', description: errorMessage(error), variant: 'error' });
        } finally {
            setBusy(null);
        }
    };

    const remove = async (row: NotificationRow) => {
        setBusy(row.id);
        try {
            await api.delete(`/api/notifications/${row.id}`);
            setRows((current) => current.filter((entry) => entry.id !== row.id));
            if (!row.read_at) setUnread((value) => Math.max(0, value - 1));
        } catch (error) {
            toast({ title: 'Could not delete notification', description: errorMessage(error), variant: 'error' });
        } finally {
            setBusy(null);
        }
    };

    const open = (row: NotificationRow) => {
        void markRead(row);
        if (row.url) router.visit(row.url);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notifications" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Notifications"
                    description={unread > 0 ? `${unread} unread notification${unread === 1 ? '' : 's'}.` : 'You are all caught up.'}
                    actions={
                        <>
                            <div className="flex rounded-md border p-0.5 text-xs">
                                <button className={cn('rounded px-2 py-1', filter === 'all' ? 'bg-muted font-medium' : 'text-muted-foreground')} onClick={() => setFilter('all')}>
                                    All
                                </button>
                                <button
                                    className={cn('rounded px-2 py-1', filter === 'unread' ? 'bg-muted font-medium' : 'text-muted-foreground')}
                                    onClick={() => setFilter('unread')}
                                >
                                    Unread {unread > 0 && <span className="text-primary">({unread})</span>}
                                </button>
                            </div>
                            <Button size="sm" variant="outline" onClick={markAll} disabled={unread === 0 || busy !== null}>
                                <CheckCheck className="size-4" /> Mark all read
                            </Button>
                        </>
                    }
                />

                {visible.length === 0 ? (
                    <EmptyState icon={filter === 'unread' ? BellRing : Mail} title={filter === 'unread' ? 'No unread notifications' : 'No notifications yet'} description="Notifications about messages, tasks, meetings, deployments, and code reviews appear here." />
                ) : (
                    <div className="divide-y rounded-xl border">
                        {visible.map((row) => {
                            const Icon = kindIcons[row.kind ?? ''] ?? Bell;
                            return (
                                <div key={row.id} className={cn('flex items-start gap-3 p-3 transition-colors', row.read_at ? 'bg-background' : 'bg-primary/[0.03]')}>
                                    <span className={cn('mt-0.5 rounded-lg p-2', row.read_at ? 'bg-muted text-muted-foreground' : 'bg-primary/10 text-primary')}>
                                        <Icon className="size-4" />
                                    </span>
                                    <button className="min-w-0 flex-1 text-left" onClick={() => open(row)}>
                                        <p className="flex items-center gap-2 text-sm font-medium">
                                            {row.title ?? 'Notification'}
                                            {!row.read_at && <span className="bg-primary size-1.5 rounded-full" />}
                                        </p>
                                        {row.body && <p className="text-muted-foreground mt-0.5 text-xs">{row.body}</p>}
                                        <p className="text-muted-foreground mt-1 text-[10px]">{relativeTime(row.created_at)}</p>
                                    </button>
                                    <div className="flex items-center gap-0.5">
                                        {!row.read_at && (
                                            <button className="hover:bg-accent rounded p-1.5" title="Mark as read" disabled={busy === row.id} onClick={() => void markRead(row)}>
                                                <Check className="size-3.5" />
                                            </button>
                                        )}
                                        <button className="hover:bg-destructive/10 text-destructive rounded p-1.5" title="Delete" disabled={busy === row.id} onClick={() => void remove(row)}>
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                {notifications.last_page > 1 && (
                    <div className="flex items-center justify-between text-xs">
                        <span className="text-muted-foreground">
                            Page {notifications.current_page} of {notifications.last_page} · {notifications.total} total
                        </span>
                        <div className="flex gap-1">
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={notifications.current_page <= 1}
                                onClick={() => router.get('/notifications', { page: notifications.current_page - 1 }, { preserveScroll: true })}
                            >
                                <ChevronLeft className="size-4" /> Previous
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={notifications.current_page >= notifications.last_page}
                                onClick={() => router.get('/notifications', { page: notifications.current_page + 1 }, { preserveScroll: true })}
                            >
                                Next <ChevronRight className="size-4" />
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
