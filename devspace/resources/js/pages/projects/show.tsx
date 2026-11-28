import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    ArrowUpRight,
    Boxes,
    Code2,
    GitBranch,
    Globe,
    KeyRound,
    ListTodo,
    Rocket,
    Settings,
    TerminalSquare,
    Users,
} from 'lucide-react';
import { useState } from 'react';

import { StatusBadge, UserAvatar } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import AppLayout from '@/layouts/app-layout';
import { dateTime, dueLabel, humanize, relativeTime, statusStyles } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { ActivityItem, Deployment, Domain, EnvironmentVariable, Milestone, ProjectDetail, ProjectMember, Sprint, Task } from '@/types/devspace';

interface Props {
    project: ProjectDetail;
    stats: Record<string, number>;
    members: ProjectMember[];
    tasks: Task[];
    milestones: Milestone[];
    sprints: Sprint[];
    deployments: Deployment[];
    repository: { id: number; provider: string; remote_url: string; default_branch: string; status: string } | null;
    pull_requests: Array<{ id: number; title: string; status: string; url?: string; author?: string }>;
    environment_variables: EnvironmentVariable[];
    domains: Domain[];
    recent_activity: ActivityItem[];
    chats: Array<{ id: number; name: string; type: string }>;
}

const tabs = ['Overview', 'Activity', 'Environment', 'Deployments'] as const;

export default function ProjectShow({
    project,
    stats,
    members,
    tasks,
    milestones,
    sprints,
    deployments,
    repository,
    pull_requests,
    environment_variables,
    domains,
    recent_activity,
    chats,
}: Props) {
    const [tab, setTab] = useState<(typeof tabs)[number]>('Overview');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Projects', href: '/projects' },
        { title: project.name, href: `/projects/${project.slug}` },
    ];

    const openTasks = tasks.filter((task) => !['done', 'cancelled'].includes(task.status));
    const doneCount = tasks.length - openTasks.length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={project.name} />
            <div className="flex flex-1 flex-col gap-5 p-4">
                <div className="flex flex-col gap-4 rounded-xl border p-5 lg:flex-row lg:items-center lg:justify-between">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-semibold tracking-tight">{project.name}</h1>
                            <StatusBadge status={project.status ?? 'active'} />
                            <span className="bg-muted text-muted-foreground rounded px-2 py-0.5 text-[10px] capitalize">{project.role ?? 'member'}</span>
                        </div>
                        <p className="text-muted-foreground mt-1 max-w-2xl text-sm">{project.description || 'No description yet.'}</p>
                        <div className="text-muted-foreground mt-3 flex flex-wrap items-center gap-4 text-xs">
                            <span className="flex items-center gap-1">
                                <Code2 className="size-3.5" /> {project.language ?? 'Mixed'} {project.framework ? `· ${project.framework}` : ''}
                            </span>
                            <span className="flex items-center gap-1">
                                <Users className="size-3.5" /> {members.length} members
                            </span>
                            {project.organization && (
                                <Link href={`/organizations/${project.organization.slug}`} className="flex items-center gap-1 hover:underline">
                                    <Boxes className="size-3.5" /> {project.organization.name}
                                </Link>
                            )}
                            {repository && (
                                <span className="flex items-center gap-1">
                                    <GitBranch className="size-3.5" /> {repository.default_branch}
                                </span>
                            )}
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={`/projects/${project.slug}/workspace`}
                            className="bg-primary text-primary-foreground hover:bg-primary/90 inline-flex h-9 items-center gap-2 rounded-md px-3 text-sm font-medium"
                        >
                            <TerminalSquare className="size-4" /> Open workspace
                        </Link>
                        <Link href={`/projects/${project.slug}/tasks`} className="inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium">
                            <ListTodo className="size-4" /> Tasks
                        </Link>
                        {chats[0] && (
                            <Link href={`/messages?chat=${chats[0].id}`} className="inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium">
                                <Users className="size-4" /> Team chat
                            </Link>
                        )}
                    </div>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        { label: 'Progress', value: `${project.progress ?? 0}%`, hint: `${doneCount}/${tasks.length} tasks done`, icon: Activity },
                        { label: 'Open tasks', value: openTasks.length, hint: `${stats.in_progress ?? 0} in progress`, icon: ListTodo },
                        { label: 'Deployments', value: deployments.length, hint: `${deployments.filter((d) => d.status === 'live').length} live`, icon: Rocket },
                        { label: 'Members', value: members.length, hint: `${members.filter((m) => m.online).length} online`, icon: Users },
                    ].map((stat) => (
                        <div key={stat.label} className="bg-card rounded-xl border p-4">
                            <div className="flex items-center justify-between">
                                <p className="text-muted-foreground text-xs font-medium uppercase">{stat.label}</p>
                                <stat.icon className="text-muted-foreground size-4" />
                            </div>
                            <p className="mt-2 text-2xl font-semibold">{stat.value}</p>
                            <p className="text-muted-foreground mt-1 text-xs">{stat.hint}</p>
                        </div>
                    ))}
                </div>

                <div className="flex gap-1 border-b">
                    {tabs.map((item) => (
                        <button
                            key={item}
                            onClick={() => setTab(item)}
                            className={cn(
                                'border-b-2 px-3 py-2 text-sm font-medium transition-colors',
                                tab === item ? 'border-primary text-foreground' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item}
                        </button>
                    ))}
                </div>

                {tab === 'Overview' && (
                    <div className="grid gap-5 xl:grid-cols-3">
                        <div className="space-y-5 xl:col-span-2">
                            <section className="bg-card rounded-xl border p-4">
                                <div className="mb-3 flex items-center justify-between">
                                    <h2 className="text-sm font-semibold">Task progress</h2>
                                    <Link href={`/projects/${project.slug}/tasks`} className="text-muted-foreground flex items-center gap-1 text-xs hover:underline">
                                        Board <ArrowUpRight className="size-3" />
                                    </Link>
                                </div>
                                <Progress value={project.progress ?? 0} />
                                <div className="mt-3 grid grid-cols-5 gap-2 text-center text-xs">
                                    {['backlog', 'todo', 'in_progress', 'in_review', 'done'].map((status) => (
                                        <div key={status} className="bg-muted/50 rounded-lg p-2">
                                            <p className="text-lg font-semibold">{tasks.filter((task) => task.status === status).length}</p>
                                            <p className="text-muted-foreground text-[10px] capitalize">{status.replace(/_/g, ' ')}</p>
                                        </div>
                                    ))}
                                </div>
                            </section>

                            <section className="bg-card rounded-xl border p-4">
                                <h2 className="mb-3 text-sm font-semibold">Sprints & milestones</h2>
                                {sprints.length === 0 && milestones.length === 0 && <p className="text-muted-foreground text-xs">No sprints or milestones yet.</p>}
                                <div className="space-y-3">
                                    {sprints.map((sprint) => (
                                        <div key={`sprint-${sprint.id}`} className="flex items-center justify-between rounded-lg border p-3">
                                            <div>
                                                <p className="text-sm font-medium">{sprint.name}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {sprint.starts_at ? dateTime(sprint.starts_at) : 'Unscheduled'} · {sprint.tasks_count ?? 0} tasks
                                                </p>
                                            </div>
                                            <StatusBadge status={sprint.status} />
                                        </div>
                                    ))}
                                    {milestones.map((milestone) => (
                                        <div key={`milestone-${milestone.id}`} className="flex items-center justify-between rounded-lg border p-3">
                                            <div>
                                                <p className="text-sm font-medium">{milestone.name}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    Due {dueLabel(milestone.due_date) || 'unscheduled'} · {milestone.tasks_count ?? 0} tasks
                                                </p>
                                            </div>
                                            <StatusBadge status={milestone.status ?? 'pending'} />
                                        </div>
                                    ))}
                                </div>
                            </section>

                            <section className="bg-card rounded-xl border p-4">
                                <h2 className="mb-3 text-sm font-semibold">Pull requests</h2>
                                {pull_requests.length === 0 ? (
                                    <p className="text-muted-foreground text-xs">No pull requests found.</p>
                                ) : (
                                    <ul className="divide-y">
                                        {pull_requests.map((pr) => (
                                            <li key={pr.id} className="flex items-center justify-between gap-3 py-2">
                                                <div className="min-w-0">
                                                    <p className="truncate text-xs font-medium">
                                                        #{pr.id} {pr.title}
                                                    </p>
                                                    <p className="text-muted-foreground text-[11px]">{pr.author}</p>
                                                </div>
                                                <StatusBadge status={pr.status} />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        </div>

                        <div className="space-y-5">
                            <section className="bg-card rounded-xl border p-4">
                                <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                    <Users className="size-4" /> Team
                                </h2>
                                <ul className="space-y-3">
                                    {members.map((member) => (
                                        <li key={member.id} className="flex items-center gap-2">
                                            <div className="relative">
                                                <UserAvatar user={member} />
                                                {member.online && <span className="absolute right-0 bottom-0 size-2 rounded-full bg-emerald-500 ring-2 ring-background" />}
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-xs font-medium">{member.name}</p>
                                                <p className="text-muted-foreground text-[11px]">{member.username ? `@${member.username}` : member.email}</p>
                                            </div>
                                            <span className="text-muted-foreground text-[10px] capitalize">{member.role}</span>
                                        </li>
                                    ))}
                                </ul>
                            </section>

                            <section className="bg-card rounded-xl border p-4">
                                <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                    <Globe className="size-4" /> Domains
                                </h2>
                                {domains.length === 0 ? (
                                    <p className="text-muted-foreground text-xs">No custom domains configured.</p>
                                ) : (
                                    <ul className="space-y-2">
                                        {domains.map((domain) => (
                                            <li key={domain.id} className="flex items-center justify-between text-xs">
                                                <span className="truncate">{domain.domain}</span>
                                                <StatusBadge status={domain.status} />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        </div>
                    </div>
                )}

                {tab === 'Activity' && (
                    <section className="bg-card rounded-xl border">
                        {recent_activity.length === 0 && <p className="text-muted-foreground p-4 text-xs">No activity recorded yet.</p>}
                        <ul className="divide-y">
                            {recent_activity.map((activity) => (
                                <li key={activity.id} className="flex items-start gap-3 p-4">
                                    <UserAvatar user={activity.user} className="size-7" />
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm">
                                            <span className="font-medium">{activity.user?.name ?? 'Someone'}</span> {activity.description}
                                        </p>
                                        <p className="text-muted-foreground text-xs">{relativeTime(activity.created_at)}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {tab === 'Environment' && (
                    <div className="grid gap-5 lg:grid-cols-2">
                        <section className="bg-card rounded-xl border p-4">
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                <KeyRound className="size-4" /> Environment variables
                            </h2>
                            {environment_variables.length === 0 ? (
                                <p className="text-muted-foreground text-xs">No variables configured.</p>
                            ) : (
                                <ul className="divide-y">
                                    {environment_variables.map((variable) => (
                                        <li key={variable.id} className="flex items-center justify-between py-2 font-mono text-xs">
                                            <span>{variable.key}</span>
                                            <span className="text-muted-foreground">{variable.masked ? '••••••' : String(variable.value ?? '')}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <section className="bg-card rounded-xl border p-4">
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                <Settings className="size-4" /> Repository
                            </h2>
                            {repository ? (
                                <dl className="space-y-2 text-xs">
                                    <div className="flex justify-between gap-2">
                                        <dt className="text-muted-foreground">Provider</dt>
                                        <dd className="capitalize">{repository.provider}</dd>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <dt className="text-muted-foreground">Remote</dt>
                                        <dd className="truncate font-mono">{repository.remote_url}</dd>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <dt className="text-muted-foreground">Branch</dt>
                                        <dd>{repository.default_branch}</dd>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <dt className="text-muted-foreground">Status</dt>
                                        <dd className="capitalize">{repository.status}</dd>
                                    </div>
                                </dl>
                            ) : (
                                <p className="text-muted-foreground text-xs">No repository connected. Open the workspace to connect one.</p>
                            )}
                        </section>
                    </div>
                )}

                {tab === 'Deployments' && (
                    <section className="bg-card rounded-xl border">
                        {deployments.length === 0 && <p className="text-muted-foreground p-4 text-xs">No deployments yet.</p>}
                        <ul className="divide-y">
                            {deployments.map((deployment) => (
                                <li key={deployment.id} className="flex flex-wrap items-center gap-3 p-4">
                                    <Rocket className="text-muted-foreground size-4" />
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-medium capitalize">{deployment.environment}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {deployment.user?.name ?? 'System'} · {relativeTime(deployment.created_at)}
                                        </p>
                                    </div>
                                    <span className={cn('rounded px-2 py-0.5 text-[10px] capitalize', statusStyles[deployment.status])}>{deployment.status}</span>
                                    {deployment.url && (
                                        <a href={deployment.url} target="_blank" rel="noreferrer" className="text-primary flex items-center gap-1 text-xs hover:underline">
                                            Visit <ArrowUpRight className="size-3" />
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
