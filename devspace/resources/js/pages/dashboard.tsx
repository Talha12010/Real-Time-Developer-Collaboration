import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    CalendarClock,
    CheckCircle2,
    Clock,
    FolderKanban,
    GitPullRequest,
    ListTodo,
    Rocket,
    Terminal,
    Users,
    Video,
} from 'lucide-react';

import { EmptyState, PageHeader, StatCard, StatusBadge, UserAvatar } from '@/components/devspace/shared';
import { Progress } from '@/components/ui/progress';
import AppLayout from '@/layouts/app-layout';
import { dueLabel, relativeTime, statusStyles } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface DashboardProps {
    stats: {
        active_projects: number;
        team_members: number;
        my_open_tasks: number;
        tasks_in_review: number;
        active_workspaces: number;
        running_terminals: number;
        live_deployments: number;
        upcoming_meetings: number;
        completed_this_week: number;
        created_this_week: number;
    };
    projects: Array<{
        id: number;
        name: string;
        slug: string;
        language?: string | null;
        organization?: { id: number; name: string } | null;
        members_count?: number;
        progress?: number;
        updated_at?: string;
    }>;
    my_tasks: Array<{
        id: number;
        title: string;
        status: string;
        priority: string;
        due_date?: string | null;
        overdue?: boolean;
        project?: { id: number; name: string } | null;
    }>;
    deadlines: Array<{
        id: number;
        title: string;
        due_date?: string | null;
        overdue?: boolean;
        project?: { id: number; name: string } | null;
        assignee?: { id: number; name: string } | null;
    }>;
    recent_activity: Array<{
        id: number;
        description: string;
        created_at?: string;
        user?: { id: number; name: string; avatar_url?: string | null } | null;
        project?: { id: number; name: string } | null;
    }>;
    productivity: Array<{ user_id: number; name: string; completed: number }>;
    meetings: Array<{ id: number; title: string; status: string; scheduled_at?: string | null; host?: { id: number; name: string } | null }>;
}

export default function Dashboard({ stats, projects, my_tasks, deadlines, recent_activity, productivity, meetings }: DashboardProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-5 p-4">
                <PageHeader
                    title="Welcome back"
                    description={`${stats.my_open_tasks} open tasks · ${stats.live_deployments} live deployments · ${stats.running_terminals} terminals running`}
                    actions={
                        <>
                            <Link
                                href="/projects"
                                className="bg-primary text-primary-foreground hover:bg-primary/90 inline-flex h-9 items-center gap-2 rounded-md px-3 text-sm font-medium"
                            >
                                <FolderKanban className="size-4" /> Open projects
                            </Link>
                            <Link href="/meetings" className="inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium">
                                <Video className="size-4" /> Start meeting
                            </Link>
                        </>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Active projects" value={stats.active_projects} icon={FolderKanban} hint={`${stats.team_members} collaborators`} />
                    <StatCard
                        label="My open tasks"
                        value={stats.my_open_tasks}
                        icon={ListTodo}
                        hint={`${stats.completed_this_week} completed this week`}
                        accent="bg-blue-500/10 text-blue-600 dark:text-blue-400"
                    />
                    <StatCard
                        label="In review"
                        value={stats.tasks_in_review}
                        icon={GitPullRequest}
                        hint={`${stats.created_this_week} created this week`}
                        accent="bg-violet-500/10 text-violet-600 dark:text-violet-400"
                    />
                    <StatCard
                        label="Live deployments"
                        value={stats.live_deployments}
                        icon={Rocket}
                        hint={`${stats.active_workspaces} workspaces · ${stats.running_terminals} terminals`}
                        accent="bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
                    />
                </div>

                <div className="grid gap-5 xl:grid-cols-3">
                    <section className="xl:col-span-2">
                        <div className="mb-3 flex items-center justify-between">
                            <h2 className="flex items-center gap-2 text-sm font-semibold">
                                <FolderKanban className="size-4" /> Your projects
                            </h2>
                            <Link href="/projects" className="text-muted-foreground hover:text-foreground text-xs">
                                View all
                            </Link>
                        </div>
                        {projects.length === 0 ? (
                            <EmptyState
                                icon={FolderKanban}
                                title="No projects yet"
                                description="Create your first project to start collaborating."
                                action={{ label: 'Create a project', href: '/projects' }}
                            />
                        ) : (
                            <div className="grid gap-3 md:grid-cols-2">
                                {projects.map((project) => (
                                    <Link
                                        key={project.id}
                                        href={`/projects/${project.slug}`}
                                        className="bg-card hover:border-primary/40 group rounded-xl border p-4 transition-colors"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold group-hover:underline">{project.name}</p>
                                                <p className="text-muted-foreground truncate text-xs">
                                                    {project.organization?.name ?? 'Personal'} · {project.language ?? 'Mixed'}
                                                </p>
                                            </div>
                                            <span className="text-muted-foreground text-xs">{project.members_count ?? 0} members</span>
                                        </div>
                                        <div className="mt-4 flex items-center gap-3">
                                            <Progress value={project.progress ?? 0} className="h-1.5" />
                                            <span className="text-muted-foreground w-9 text-right text-xs">{project.progress ?? 0}%</span>
                                        </div>
                                        <p className="text-muted-foreground mt-2 text-[11px]">Updated {relativeTime(project.updated_at)}</p>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="space-y-3">
                        <h2 className="flex items-center gap-2 text-sm font-semibold">
                            <Clock className="size-4" /> My tasks
                        </h2>
                        <div className="bg-card divide-y rounded-xl border">
                            {my_tasks.length === 0 && <p className="text-muted-foreground p-4 text-xs">Nothing assigned to you. Enjoy the calm.</p>}
                            {my_tasks.map((task) => (
                                <Link
                                    key={task.id}
                                    href={`/projects/${task.project ? projects.find((p) => p.id === task.project?.id)?.slug ?? '' : ''}/tasks`}
                                    className="hover:bg-muted/50 flex items-start gap-3 p-3"
                                >
                                    <span className={cn('mt-0.5 rounded px-1.5 py-0.5 text-[10px] font-medium', statusStyles[task.status])}>
                                        {task.status.replace(/_/g, ' ')}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-xs font-medium">{task.title}</p>
                                        <p className="text-muted-foreground truncate text-[11px]">{task.project?.name}</p>
                                    </div>
                                    {task.due_date && (
                                        <span className={cn('text-[11px]', task.overdue ? 'text-red-600' : 'text-muted-foreground')}>
                                            {dueLabel(task.due_date)}
                                        </span>
                                    )}
                                </Link>
                            ))}
                        </div>

                        <h2 className="flex items-center gap-2 pt-2 text-sm font-semibold">
                            <CalendarClock className="size-4" /> Upcoming meetings
                        </h2>
                        <div className="bg-card divide-y rounded-xl border">
                            {meetings.length === 0 && <p className="text-muted-foreground p-4 text-xs">No meetings scheduled.</p>}
                            {meetings.map((meeting) => (
                                <Link key={meeting.id} href={`/meetings/${meeting.id}`} className="hover:bg-muted/50 flex items-center gap-3 p-3">
                                    <Video className="text-muted-foreground size-4" />
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-xs font-medium">{meeting.title}</p>
                                        <p className="text-muted-foreground text-[11px]">
                                            {dueLabel(meeting.scheduled_at)} · {meeting.host?.name ?? 'Host'}
                                        </p>
                                    </div>
                                    <StatusBadge status={meeting.status} />
                                </Link>
                            ))}
                        </div>
                    </section>
                </div>

                <div className="grid gap-5 xl:grid-cols-3">
                    <section className="xl:col-span-2">
                        <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                            <Activity className="size-4" /> Recent activity
                        </h2>
                        <div className="bg-card rounded-xl border">
                            {recent_activity.length === 0 ? (
                                <p className="text-muted-foreground p-4 text-xs">No activity yet.</p>
                            ) : (
                                <ul className="divide-y">
                                    {recent_activity.map((activity) => (
                                        <li key={`${activity.id}-${activity.created_at}`} className="flex items-start gap-3 p-3">
                                            <UserAvatar user={activity.user} className="size-7" />
                                            <div className="min-w-0 flex-1">
                                                <p className="text-xs">
                                                    <span className="font-medium">{activity.user?.name ?? 'Someone'}</span> {activity.description}
                                                </p>
                                                <p className="text-muted-foreground text-[11px]">
                                                    {activity.project?.name} · {relativeTime(activity.created_at)}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </section>

                    <section className="space-y-4">
                        <div>
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                <CheckCircle2 className="size-4" /> Completed this week
                            </h2>
                            <div className="bg-card space-y-3 rounded-xl border p-4">
                                {productivity.length === 0 && <p className="text-muted-foreground text-xs">No completed tasks yet.</p>}
                                {productivity.map((entry) => {
                                    const max = Math.max(...productivity.map((p) => p.completed), 1);
                                    return (
                                        <div key={entry.user_id} className="space-y-1">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="truncate">{entry.name}</span>
                                                <span className="text-muted-foreground">{entry.completed}</span>
                                            </div>
                                            <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                                                <div className="bg-emerald-500 h-full" style={{ width: `${(entry.completed / max) * 100}%` }} />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        <div>
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                <Terminal className="size-4" /> Upcoming deadlines
                            </h2>
                            <div className="bg-card divide-y rounded-xl border">
                                {deadlines.length === 0 && <p className="text-muted-foreground p-4 text-xs">No deadlines in the next 7 days.</p>}
                                {deadlines.map((task) => (
                                    <div key={task.id} className="flex items-center gap-3 p-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-xs font-medium">{task.title}</p>
                                            <p className="text-muted-foreground text-[11px]">{task.project?.name}</p>
                                        </div>
                                        <span className={cn('text-[11px]', task.overdue ? 'text-red-600' : 'text-muted-foreground')}>
                                            {dueLabel(task.due_date)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="bg-muted/40 flex items-center gap-3 rounded-xl border p-4">
                            <Users className="text-muted-foreground size-5" />
                            <div>
                                <p className="text-xs font-medium">{stats.team_members} collaborators</p>
                                <p className="text-muted-foreground text-[11px]">{stats.upcoming_meetings} upcoming meetings</p>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
