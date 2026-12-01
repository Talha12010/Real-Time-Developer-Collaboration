import { Head, Link, router, usePage } from '@inertiajs/react';
import { FolderKanban, Plus, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { EmptyState, PageHeader } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import { useMutation } from '@/hooks/use-api';
import AppLayout from '@/layouts/app-layout';
import { relativeTime } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import type { ProjectSummary } from '@/types/devspace';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Projects', href: '/projects' }];

const languages = ['php', 'javascript', 'typescript', 'python', 'java', 'csharp', 'html'];

export default function ProjectsIndex({ projects }: { projects: ProjectSummary[] }) {
    const { organizations } = usePage<SharedData>().props;
    const [search, setSearch] = useState('');
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({
        name: '',
        description: '',
        language: 'typescript',
        organization_id: '',
        repository_url: '',
    });

    const { mutate, processing, error } = useMutation<Record<string, string | undefined>, { project: ProjectSummary }>('post', '/api/projects');

    const filtered = useMemo(() => {
        const query = search.trim().toLowerCase();
        if (!query) return projects;
        return projects.filter(
            (project) =>
                project.name.toLowerCase().includes(query) ||
                (project.description ?? '').toLowerCase().includes(query) ||
                (project.organization?.name ?? '').toLowerCase().includes(query),
        );
    }, [projects, search]);

    const submit = async () => {
        if (!form.name.trim()) {
            toast({ title: 'Project name is required.', variant: 'error' });
            return;
        }

        const result = await mutate(
            {
                ...form,
                organization_id: form.organization_id && form.organization_id !== 'personal' ? form.organization_id : undefined,
                repository_url: form.repository_url || undefined,
                description: form.description || undefined,
            },
            (response) => {
                toast({ title: 'Project created', description: 'Provisioning your workspace…', variant: 'success' });
                router.visit(`/projects/${response.project.slug}`);
            },
        );

        if (!result) {
            setOpen(true);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Projects" />
            <div className="flex flex-1 flex-col gap-5 p-4">
                <PageHeader
                    title="Projects"
                    description="Every project gets an isolated workspace with terminals, live collaboration and preview URLs."
                    actions={
                        <Dialog open={open} onOpenChange={setOpen}>
                            <DialogTrigger asChild>
                                <Button>
                                    <Plus className="size-4" /> New project
                                </Button>
                            </DialogTrigger>
                            <DialogContent className="sm:max-w-lg">
                                <DialogHeader>
                                    <DialogTitle>Create a project</DialogTitle>
                                    <DialogDescription>We will scaffold a starter workspace and a team chat.</DialogDescription>
                                </DialogHeader>

                                <div className="space-y-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="project-name">Name</Label>
                                        <Input
                                            id="project-name"
                                            value={form.name}
                                            onChange={(e) => setForm({ ...form, name: e.target.value })}
                                            placeholder="Design system"
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="project-description">Description</Label>
                                        <Textarea
                                            id="project-description"
                                            value={form.description}
                                            onChange={(e) => setForm({ ...form, description: e.target.value })}
                                            placeholder="What are we building?"
                                            rows={3}
                                        />
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label>Language</Label>
                                            <Select value={form.language} onValueChange={(value) => setForm({ ...form, language: value })}>
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {languages.map((language) => (
                                                        <SelectItem key={language} value={language} className="capitalize">
                                                            {language}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label>Organization</Label>
                                            <Select
                                                value={form.organization_id}
                                                onValueChange={(value) => setForm({ ...form, organization_id: value })}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Personal" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="personal">Personal</SelectItem>
                                                    {organizations.map((organization) => (
                                                        <SelectItem key={organization.id} value={String(organization.id)}>
                                                            {organization.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="repository">Repository URL (optional)</Label>
                                        <Input
                                            id="repository"
                                            value={form.repository_url}
                                            onChange={(e) => setForm({ ...form, repository_url: e.target.value })}
                                            placeholder="https://github.com/acme/app.git"
                                        />
                                    </div>
                                    {error && <p className="text-sm text-red-600">{error}</p>}
                                </div>

                                <DialogFooter>
                                    <Button variant="outline" onClick={() => setOpen(false)}>
                                        Cancel
                                    </Button>
                                    <Button onClick={submit} disabled={processing}>
                                        {processing ? 'Creating…' : 'Create project'}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    }
                />

                <div className="relative max-w-sm">
                    <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                    <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search projects" className="pl-8" />
                </div>

                {filtered.length === 0 ? (
                    <EmptyState
                        icon={FolderKanban}
                        title={projects.length === 0 ? 'No projects yet' : 'No projects match your search'}
                        description="Create a project to get a fully provisioned cloud workspace."
                        action={projects.length === 0 ? { label: 'Create a project', onClick: () => setOpen(true) } : undefined}
                    />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {filtered.map((project) => (
                            <Link
                                key={project.id}
                                href={`/projects/${project.slug}`}
                                className="bg-card hover:border-primary/40 group flex flex-col rounded-xl border p-4 transition-colors"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold group-hover:underline">{project.name}</p>
                                        <p className="text-muted-foreground truncate text-xs">
                                            {project.organization?.name ?? 'Personal'} · {project.language ?? 'Mixed'}
                                        </p>
                                    </div>
                                    <span className="bg-muted text-muted-foreground shrink-0 rounded px-2 py-0.5 text-[10px] capitalize">
                                        {project.role ?? 'member'}
                                    </span>
                                </div>
                                <p className="text-muted-foreground mt-2 line-clamp-2 min-h-8 text-xs">{project.description || 'No description yet.'}</p>
                                <div className="mt-4 flex items-center gap-3">
                                    <Progress value={project.progress ?? 0} className="h-1.5" />
                                    <span className="text-muted-foreground w-9 text-right text-xs">{project.progress ?? 0}%</span>
                                </div>
                                <div className="text-muted-foreground mt-3 flex items-center justify-between text-[11px]">
                                    <span>
                                        {project.members_count ?? 0} members · {project.tasks_count ?? 0} tasks
                                    </span>
                                    <span>Updated {relativeTime(project.updated_at)}</span>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
