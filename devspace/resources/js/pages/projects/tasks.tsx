import { DndContext, type DragEndEvent, useDraggable, useDroppable } from '@dnd-kit/core';
import { Head, Link } from '@inertiajs/react';
import { CalendarDays, GripVertical, MessageSquare, Paperclip, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

import { StatusBadge, UserAvatar } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import { api, errorMessage } from '@/lib/api';
import AppLayout from '@/layouts/app-layout';
import { dueLabel, priorityStyles, relativeTime, statusStyles } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { Task } from '@/types/devspace';

const columns = [
    { id: 'backlog', label: 'Backlog' },
    { id: 'todo', label: 'To Do' },
    { id: 'in_progress', label: 'In Progress' },
    { id: 'in_review', label: 'In Review' },
    { id: 'completed', label: 'Completed' },
] as const;

interface Props {
    project: { id: number; name: string; slug: string; language?: string | null };
    tasks: Task[];
    members: Array<{ id: number; name: string; username?: string | null; avatar_url?: string | null }>;
    milestones: Array<{ id: number; name: string; due_date?: string | null }>;
    sprints: Array<{ id: number; name: string; status: string }>;
    permissions: { write: boolean };
}

function TaskCard({ task, onOpen }: { task: Task; onOpen: (task: Task) => void }) {
    const { attributes, listeners, setNodeRef, transform, isDragging } = useDraggable({ id: task.id, data: { task } });

    return (
        <div
            ref={setNodeRef}
            style={transform ? { transform: `translate3d(${transform.x}px, ${transform.y}px, 0)` } : undefined}
            className={cn('bg-background group rounded-lg border p-3 shadow-sm', isDragging && 'z-50 opacity-80')}
        >
            <div className="flex items-start justify-between gap-2">
                <button onClick={() => onOpen(task)} className="min-w-0 flex-1 text-left">
                    <p className="line-clamp-2 text-xs font-medium hover:underline">{task.title}</p>
                </button>
                <button {...attributes} {...listeners} className="text-muted-foreground cursor-grab opacity-0 group-hover:opacity-100" aria-label="Drag">
                    <GripVertical className="size-3.5" />
                </button>
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-1.5">
                <span className={cn('rounded px-1.5 py-0.5 text-[10px] font-medium capitalize', priorityStyles[task.priority] ?? 'bg-muted')}>
                    {task.priority}
                </span>
                {task.due_date && (
                    <span className={cn('text-[10px]', task.overdue ? 'text-red-600' : 'text-muted-foreground')}>{dueLabel(task.due_date)}</span>
                )}
            </div>
            <div className="mt-2 flex items-center justify-between">
                <div className="text-muted-foreground flex items-center gap-2 text-[10px]">
                    {(task.comments_count ?? 0) > 0 && (
                        <span className="flex items-center gap-0.5">
                            <MessageSquare className="size-3" /> {task.comments_count}
                        </span>
                    )}
                    {(task.attachments_count ?? 0) > 0 && (
                        <span className="flex items-center gap-0.5">
                            <Paperclip className="size-3" /> {task.attachments_count}
                        </span>
                    )}
                </div>
                {task.assignee && <UserAvatar user={task.assignee} className="size-5" />}
            </div>
        </div>
    );
}

function BoardColumn({ id, label, tasks, onOpen }: { id: string; label: string; tasks: Task[]; onOpen: (task: Task) => void }) {
    const { setNodeRef, isOver } = useDroppable({ id });

    return (
        <div className="flex min-w-56 flex-1 flex-col">
            <div className="mb-2 flex items-center justify-between px-1">
                <div className="flex items-center gap-2">
                    <span className={cn('size-2 rounded-full', statusStyles[id]?.split(' ')[0] ?? 'bg-muted')} />
                    <h3 className="text-xs font-semibold">{label}</h3>
                </div>
                <span className="text-muted-foreground text-[11px]">{tasks.length}</span>
            </div>
            <div ref={setNodeRef} className={cn('bg-muted/40 min-h-40 flex-1 space-y-2 rounded-xl p-2', isOver && 'ring-primary/40 ring-2')}>
                {tasks.map((task) => (
                    <TaskCard key={task.id} task={task} onOpen={onOpen} />
                ))}
                {tasks.length === 0 && <p className="text-muted-foreground p-3 text-center text-[11px]">Nothing here</p>}
            </div>
        </div>
    );
}

function TaskDetail({
    task,
    onClose,
    onChanged,
}: {
    task: Task | null;
    onClose: () => void;
    onChanged: (task: Task) => void;
}) {
    const [detail, setDetail] = useState<Record<string, unknown> | null>(null);
    const [comment, setComment] = useState('');
    const [saving, setSaving] = useState(false);
    const [comments, setComments] = useState<Array<{ id: number; body: string; created_at?: string; user?: { id: number; name: string } }>>([]);

    useEffect(() => {
        if (!task) return;

        let active = true;
        setDetail(null);
        setComments([]);

        api.get<{ task: Record<string, unknown> & { comments?: typeof comments } }>(`/api/tasks/${task.id}`)
            .then((response) => {
                if (!active) return;
                setDetail(response.task);
                setComments(response.task.comments ?? []);
            })
            .catch((error) => toast({ title: errorMessage(error), variant: 'error' }));

        return () => {
            active = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [task?.id]);

    if (!task) return null;

    const current = (detail ?? task) as unknown as Task;
    const canWrite = true;

    const update = async (patch: Partial<Task>) => {
        setSaving(true);
        try {
            const response = await api.patch<{ task: Task }>(`/api/tasks/${task.id}`, patch);
            onChanged(response.task);
            setDetail((prev) => ({ ...(prev ?? {}), ...response.task }));
            toast({ title: 'Task updated', variant: 'success' });
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        } finally {
            setSaving(false);
        }
    };

    const submitComment = async () => {
        if (!comment.trim()) return;
        try {
            const response = await api.post<{ comment: (typeof comments)[number] }>(`/api/tasks/${task.id}/comments`, { body: comment });
            setComments([...comments, response.comment]);
            setComment('');
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        }
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{current.title}</DialogTitle>
                    <DialogDescription>#{task.id} · {relativeTime(task.created_at)}</DialogDescription>
                </DialogHeader>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1.5">
                        <Label>Status</Label>
                        <Select value={current.status} onValueChange={(value) => update({ status: value })} disabled={saving || !canWrite}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {columns.map((column) => (
                                    <SelectItem key={column.id} value={column.id}>
                                        {column.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="space-y-1.5">
                        <Label>Priority</Label>
                        <Select value={current.priority} onValueChange={(value) => update({ priority: value })} disabled={saving || !canWrite}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {['low', 'medium', 'high', 'urgent'].map((priority) => (
                                    <SelectItem key={priority} value={priority} className="capitalize">
                                        {priority}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <div className="space-y-1.5">
                    <Label>Description</Label>
                    <Textarea
                        defaultValue={current.description ?? ''}
                        rows={5}
                        onBlur={(event) => {
                            if (event.target.value !== (current.description ?? '')) {
                                update({ description: event.target.value });
                            }
                        }}
                    />
                </div>

                <div className="space-y-2">
                    <Label className="flex items-center gap-2">
                        <CalendarDays className="size-3.5" /> Comments ({comments.length})
                    </Label>
                    <div className="max-h-56 space-y-2 overflow-y-auto">
                        {comments.map((entry) => (
                            <div key={entry.id} className="bg-muted/50 rounded-lg p-2">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-medium">{entry.user?.name ?? 'Someone'}</span>
                                    <span className="text-muted-foreground text-[10px]">{relativeTime(entry.created_at)}</span>
                                </div>
                                <p className="mt-1 text-xs whitespace-pre-wrap">{entry.body}</p>
                            </div>
                        ))}
                        {comments.length === 0 && <p className="text-muted-foreground text-xs">No comments yet.</p>}
                    </div>
                    <div className="flex gap-2">
                        <Input value={comment} onChange={(event) => setComment(event.target.value)} placeholder="Write a comment…" />
                        <Button onClick={submitComment} disabled={!comment.trim()}>
                            Send
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

export default function ProjectTasks({ project, tasks: initialTasks, members, permissions }: Props) {
    const [tasks, setTasks] = useState(initialTasks);
    const [selected, setSelected] = useState<Task | null>(null);
    const [createOpen, setCreateOpen] = useState(false);
    const [form, setForm] = useState({ title: '', description: '', priority: 'medium', assignee_id: '', due_date: '', status: 'backlog' });
    const [creating, setCreating] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.slug}` },
        { title: 'Tasks', href: `/projects/${project.slug}/tasks` },
    ];

    const grouped = useMemo(() => {
        const map: Record<string, Task[]> = {};
        columns.forEach((column) => (map[column.id] = []));
        tasks.forEach((task) => {
            (map[task.status] ??= []).push(task);
        });
        Object.values(map).forEach((list) => list.sort((a, b) => (a.position ?? 0) - (b.position ?? 0)));
        return map;
    }, [tasks]);

    const handleDragEnd = async (event: DragEndEvent) => {
        const taskId = Number(event.active.id);
        const status = event.over?.id as string | undefined;
        if (!status || !columns.some((column) => column.id === status)) return;

        const task = tasks.find((entry) => entry.id === taskId);
        if (!task || task.status === status) return;

        const position = (grouped[status]?.length ?? 0) + 1;
        setTasks((current) => current.map((entry) => (entry.id === taskId ? { ...entry, status } : entry)));

        try {
            const response = await api.patch<{ task: Task }>(`/api/tasks/${taskId}/move`, { status, position });
            setTasks((current) => current.map((entry) => (entry.id === taskId ? response.task : entry)));
        } catch (error) {
            setTasks((current) => current.map((entry) => (entry.id === taskId ? task : entry)));
            toast({ title: errorMessage(error), variant: 'error' });
        }
    };

    const createTask = async () => {
        if (!form.title.trim()) return;
        setCreating(true);
        try {
            const response = await api.post<{ task: Task }>(`/api/projects/${project.id}/tasks`, {
                title: form.title,
                description: form.description || undefined,
                priority: form.priority,
                status: form.status,
                assignee_id: form.assignee_id ? Number(form.assignee_id) : undefined,
                due_date: form.due_date || undefined,
            });
            setTasks((current) => [...current, response.task]);
            setCreateOpen(false);
            setForm({ title: '', description: '', priority: 'medium', assignee_id: '', due_date: '', status: 'backlog' });
            toast({ title: 'Task created', variant: 'success' });
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        } finally {
            setCreating(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${project.name} · Tasks`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">{project.name} tasks</h1>
                        <p className="text-muted-foreground text-sm">Drag cards between columns to update status. Changes broadcast live.</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href={`/projects/${project.slug}`} className="inline-flex h-9 items-center rounded-md border px-3 text-sm font-medium">
                            Project overview
                        </Link>
                        {permissions.write && (
                            <Button onClick={() => setCreateOpen(true)}>
                                <Plus className="size-4" /> New task
                            </Button>
                        )}
                    </div>
                </div>

                <DndContext onDragEnd={handleDragEnd}>
                    <div className="flex gap-3 overflow-x-auto pb-4">
                        {columns.map((column) => (
                            <BoardColumn key={column.id} id={column.id} label={column.label} tasks={grouped[column.id] ?? []} onOpen={setSelected} />
                        ))}
                    </div>
                </DndContext>
            </div>

            <TaskDetail
                task={selected}
                onClose={() => setSelected(null)}
                onChanged={(task) => {
                    setTasks((current) => current.map((entry) => (entry.id === task.id ? task : entry)));
                    setSelected(task);
                }}
            />

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New task</DialogTitle>
                        <DialogDescription>Add a task to this project board.</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <Input placeholder="Task title" value={form.title} onChange={(event) => setForm({ ...form, title: event.target.value })} />
                        <Textarea
                            placeholder="Describe the work"
                            rows={3}
                            value={form.description}
                            onChange={(event) => setForm({ ...form, description: event.target.value })}
                        />
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Select value={form.priority} onValueChange={(value) => setForm({ ...form, priority: value })}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {['low', 'medium', 'high', 'urgent'].map((priority) => (
                                        <SelectItem key={priority} value={priority} className="capitalize">
                                            {priority}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select value={form.assignee_id} onValueChange={(value) => setForm({ ...form, assignee_id: value })}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Assignee" />
                                </SelectTrigger>
                                <SelectContent>
                                    {members.map((member) => (
                                        <SelectItem key={member.id} value={String(member.id)}>
                                            {member.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <Input type="date" value={form.due_date} onChange={(event) => setForm({ ...form, due_date: event.target.value })} />
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCreateOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={createTask} disabled={creating}>
                            {creating ? 'Creating…' : 'Create task'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
