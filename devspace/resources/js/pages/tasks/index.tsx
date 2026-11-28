import { Head, Link } from '@inertiajs/react';
import { CalendarClock, ListTodo, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState, PageHeader, StatusBadge, UserAvatar } from '@/components/devspace/shared';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { dueLabel, priorityStyles, relativeTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tasks', href: '/tasks' }];

interface Props {
    tasks: Array<{
        id: number;
        project_id: number;
        project?: { id: number; name: string } | null;
        title: string;
        status: string;
        priority: string;
        assignee?: { id: number; name: string; username?: string | null } | null;
        assignee_avatar_url?: string | null;
        due_date?: string | null;
        overdue?: boolean;
        comments_count?: number;
        attachments_count?: number;
    }>;
    projects: Array<{ id: number; name: string; language?: string | null }>;
    currentUserId: number;
}

export default function TasksOverview({ tasks, projects }: Props) {
    const [search, setSearch] = useState('');
    const [project, setProject] = useState('all');
    const [status, setStatus] = useState('open');
    const [assignee, setAssignee] = useState('all');

    const assignees = useMemo(() => {
        const map = new Map<number, { id: number; name: string }>();
        tasks.forEach((task) => task.assignee && map.set(task.assignee.id, task.assignee));
        return [...map.values()].sort((a, b) => a.name.localeCompare(b.name));
    }, [tasks]);

    const filtered = useMemo(() => {
        return tasks.filter((task) => {
            if (project !== 'all' && String(task.project_id) !== project) return false;
            if (status === 'open' && ['completed', 'cancelled'].includes(task.status)) return false;
            if (status !== 'open' && status !== 'all' && task.status !== status) return false;
            if (assignee === 'unassigned' && task.assignee) return false;
            if (assignee !== 'all' && assignee !== 'unassigned' && String(task.assignee?.id) !== assignee) return false;
            if (search && !task.title.toLowerCase().includes(search.toLowerCase())) return false;
            return true;
        });
    }, [tasks, project, status, assignee, search]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tasks" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader title="All tasks" description="Every task across your projects in one place." />

                <div className="flex flex-wrap items-center gap-2">
                    <div className="relative min-w-52 flex-1">
                        <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                        <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search tasks" className="pl-8" />
                    </div>
                    <Select value={project} onValueChange={setProject}>
                        <SelectTrigger className="w-44">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All projects</SelectItem>
                            {projects.map((entry) => (
                                <SelectItem key={entry.id} value={String(entry.id)}>
                                    {entry.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select value={status} onValueChange={setStatus}>
                        <SelectTrigger className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="open">Open tasks</SelectItem>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="backlog">Backlog</SelectItem>
                            <SelectItem value="todo">To Do</SelectItem>
                            <SelectItem value="in_progress">In Progress</SelectItem>
                            <SelectItem value="in_review">In Review</SelectItem>
                            <SelectItem value="completed">Completed</SelectItem>
                        </SelectContent>
                    </Select>
                    <Select value={assignee} onValueChange={setAssignee}>
                        <SelectTrigger className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Everyone</SelectItem>
                            <SelectItem value="unassigned">Unassigned</SelectItem>
                            {assignees.map((entry) => (
                                <SelectItem key={entry.id} value={String(entry.id)}>
                                    {entry.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {filtered.length === 0 ? (
                    <EmptyState icon={ListTodo} title="No tasks found" description="Try adjusting filters or create a task inside a project." />
                ) : (
                    <div className="bg-card overflow-hidden rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs">
                                <tr>
                                    <th className="p-3 font-medium">Task</th>
                                    <th className="hidden p-3 font-medium md:table-cell">Project</th>
                                    <th className="p-3 font-medium">Status</th>
                                    <th className="hidden p-3 font-medium lg:table-cell">Priority</th>
                                    <th className="hidden p-3 font-medium xl:table-cell">Assignee</th>
                                    <th className="p-3 font-medium">Due</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {filtered.map((task) => (
                                    <tr key={task.id} className="hover:bg-muted/40">
                                        <td className="p-3">
                                            <Link
                                                href={task.project ? `/projects/${projects.find((p) => p.id === task.project_id)?.id ?? task.project_id}/tasks` : '/tasks'}
                                                className="line-clamp-1 font-medium hover:underline"
                                            >
                                                {task.title}
                                            </Link>
                                        </td>
                                        <td className="text-muted-foreground hidden p-3 text-xs md:table-cell">{task.project?.name}</td>
                                        <td className="p-3">
                                            <StatusBadge status={task.status} />
                                        </td>
                                        <td className="hidden p-3 lg:table-cell">
                                            <span className={cn('rounded px-2 py-0.5 text-[10px] font-medium capitalize', priorityStyles[task.priority])}>{task.priority}</span>
                                        </td>
                                        <td className="hidden p-3 xl:table-cell">
                                            {task.assignee ? (
                                                <div className="flex items-center gap-2">
                                                    <UserAvatar
                                                        user={{ id: task.assignee.id, name: task.assignee.name, avatar_url: task.assignee_avatar_url }}
                                                        className="size-6"
                                                    />
                                                    <span className="text-xs">{task.assignee.name}</span>
                                                </div>
                                            ) : (
                                                <span className="text-muted-foreground text-xs">Unassigned</span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {task.due_date ? (
                                                <span className={cn('flex items-center gap-1 text-xs', task.overdue ? 'text-red-600' : 'text-muted-foreground')}>
                                                    <CalendarClock className="size-3" /> {dueLabel(task.due_date)}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground text-xs">—</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <p className="text-muted-foreground text-xs">
                    Showing {filtered.length} of {tasks.length} tasks · last updated {relativeTime(tasks[0]?.due_date ?? null) || 'recently'}
                </p>
            </div>
        </AppLayout>
    );
}
