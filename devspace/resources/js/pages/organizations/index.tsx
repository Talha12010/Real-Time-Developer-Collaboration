import { Head, Link, router } from '@inertiajs/react';
import { Building2, Plus, Users } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, PageHeader } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import AppLayout from '@/layouts/app-layout';
import { api, errorMessage } from '@/lib/api';
import { type BreadcrumbItem } from '@/types';
import type { OrganizationSummary } from '@/types/devspace';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Organizations', href: '/organizations' }];

export default function OrganizationsIndex({ organizations }: { organizations: OrganizationSummary[] }) {
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ name: '', description: '' });
    const [saving, setSaving] = useState(false);

    const create = async () => {
        if (!form.name.trim()) return;
        setSaving(true);
        try {
            const response = await api.post<{ organization: { slug: string; name: string } }>('/api/organizations', form);
            setOpen(false);
            setForm({ name: '', description: '' });
            toast({ title: 'Organization created', variant: 'success' });
            router.visit(`/organizations/${response.organization.slug}`);
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        } finally {
            setSaving(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Organizations" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Organizations"
                    description="Share projects, channels and meetings with your team."
                    actions={
                        <Dialog open={open} onOpenChange={setOpen}>
                            <DialogTrigger asChild>
                                <Button>
                                    <Plus className="size-4" /> New organization
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Create an organization</DialogTitle>
                                    <DialogDescription>Every organization gets a #general channel and member directory.</DialogDescription>
                                </DialogHeader>
                                <div className="space-y-3">
                                    <div className="space-y-1.5">
                                        <Label>Name</Label>
                                        <Input value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} placeholder="Acme Engineering" />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label>Description</Label>
                                        <Textarea
                                            value={form.description}
                                            onChange={(event) => setForm({ ...form, description: event.target.value })}
                                            rows={3}
                                            placeholder="What does this team work on?"
                                        />
                                    </div>
                                </div>
                                <DialogFooter>
                                    <Button variant="outline" onClick={() => setOpen(false)}>
                                        Cancel
                                    </Button>
                                    <Button onClick={create} disabled={saving}>
                                        {saving ? 'Creating…' : 'Create'}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    }
                />

                {organizations.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title="No organizations yet"
                        description="Organizations let you group projects and collaborate with your team."
                        action={{ label: 'Create an organization', onClick: () => setOpen(true) }}
                    />
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {organizations.map((organization) => (
                            <Link key={organization.id} href={`/organizations/${organization.slug}`} className="bg-card hover:border-primary/40 group rounded-xl border p-4">
                                <div className="flex items-start gap-3">
                                    <div className="bg-primary/10 text-primary flex size-10 items-center justify-center rounded-lg text-sm font-semibold">
                                        {organization.name.slice(0, 2).toUpperCase()}
                                    </div>
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold group-hover:underline">{organization.name}</p>
                                        <p className="text-muted-foreground text-xs capitalize">{organization.role}</p>
                                    </div>
                                </div>
                                <p className="text-muted-foreground mt-3 line-clamp-2 min-h-8 text-xs">{organization.description || 'No description yet.'}</p>
                                <div className="text-muted-foreground mt-3 flex items-center gap-3 text-xs">
                                    <span className="flex items-center gap-1">
                                        <Users className="size-3.5" /> {organization.members_count ?? 0}
                                    </span>
                                    <span className="flex items-center gap-1">
                                        <Building2 className="size-3.5" /> {organization.projects_count ?? 0} projects
                                    </span>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
