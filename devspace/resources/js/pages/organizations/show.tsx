import { Head, Link, router } from '@inertiajs/react';
import { Building2, FolderKanban, Mail, MessageSquare, Plus, UserPlus, Users } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, PageHeader, StatusBadge, UserAvatar } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Progress } from '@/components/ui/progress';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { toast } from '@/components/ui/toast';
import { useApi } from '@/hooks/use-api';
import AppLayout from '@/layouts/app-layout';
import { relativeTime, shortDate } from '@/lib/format';
import { api, errorMessage } from '@/lib/api';
import { type BreadcrumbItem } from '@/types';
import type { ChatSummary, ProjectMember } from '@/types/devspace';

interface OrganizationDetail {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    owner_id: number;
    role?: string | null;
    members: ProjectMember[];
    projects: Array<{ id: number; name: string; slug: string; language?: string | null; status?: string | null; members_count: number; progress: number }>;
    invitations: Array<{ id: number; email: string; role: string; expires_at?: string | null }>;
}

export default function OrganizationShow({ organization }: { organization: OrganizationDetail }) {
    const [inviteOpen, setInviteOpen] = useState(false);
    const [email, setEmail] = useState('');
    const [role, setRole] = useState('member');
    const [inviting, setInviting] = useState(false);
    const canManage = ['owner', 'admin'].includes(organization.role ?? '');
    const { data: chatsResponse } = useApi<{ chats: ChatSummary[] }>('/api/chats');
    const channels = (chatsResponse?.chats ?? []).filter((chat) => chat.organization_id === organization.id);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Organizations', href: '/organizations' },
        { title: organization.name, href: `/organizations/${organization.slug}` },
    ];

    const invite = async () => {
        if (!email.trim()) return;
        setInviting(true);
        try {
            await api.post(`/api/organizations/${organization.id}/members`, { email, role });
            toast({ title: 'Invitation sent', description: `${email} will see it in their notifications.`, variant: 'success' });
            setInviteOpen(false);
            setEmail('');
            router.reload();
        } catch (error) {
            toast({ title: errorMessage(error), variant: 'error' });
        } finally {
            setInviting(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={organization.name} />
            <div className="flex flex-1 flex-col gap-5 p-4">
                <PageHeader
                    title={organization.name}
                    description={organization.description || 'No description yet.'}
                    actions={
                        canManage && (
                            <Button onClick={() => setInviteOpen(true)}>
                                <UserPlus className="size-4" /> Invite member
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 md:grid-cols-3">
                    <div className="bg-card rounded-xl border p-4">
                        <p className="text-muted-foreground flex items-center gap-2 text-xs font-medium uppercase">
                            <Users className="size-3.5" /> Members
                        </p>
                        <p className="mt-2 text-2xl font-semibold">{organization.members.length}</p>
                    </div>
                    <div className="bg-card rounded-xl border p-4">
                        <p className="text-muted-foreground flex items-center gap-2 text-xs font-medium uppercase">
                            <FolderKanban className="size-3.5" /> Projects
                        </p>
                        <p className="mt-2 text-2xl font-semibold">{organization.projects.length}</p>
                    </div>
                    <div className="bg-card rounded-xl border p-4">
                        <p className="text-muted-foreground flex items-center gap-2 text-xs font-medium uppercase">
                            <Building2 className="size-3.5" /> Your role
                        </p>
                        <p className="mt-2 text-2xl font-semibold capitalize">{organization.role}</p>
                    </div>
                </div>

                <div className="grid gap-5 xl:grid-cols-3">
                    <section className="xl:col-span-2">
                        <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                            <FolderKanban className="size-4" /> Projects
                        </h2>
                        {organization.projects.length === 0 ? (
                            <EmptyState icon={FolderKanban} title="No projects yet" description="Create a project in this organization from the projects page." />
                        ) : (
                            <div className="grid gap-3 md:grid-cols-2">
                                {organization.projects.map((project) => (
                                    <Link key={project.id} href={`/projects/${project.slug}`} className="bg-card hover:border-primary/40 rounded-xl border p-4">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="truncate text-sm font-semibold">{project.name}</p>
                                            <StatusBadge status={project.status ?? 'active'} />
                                        </div>
                                        <p className="text-muted-foreground mt-1 text-xs">
                                            {project.language ?? 'Mixed'} · {project.members_count} members
                                        </p>
                                        <div className="mt-3 flex items-center gap-2">
                                            <Progress value={project.progress} className="h-1.5" />
                                            <span className="text-muted-foreground text-xs">{project.progress}%</span>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}

                        {organization.invitations.length > 0 && (
                            <>
                                <h2 className="mt-5 mb-3 flex items-center gap-2 text-sm font-semibold">
                                    <Mail className="size-4" /> Pending invitations
                                </h2>
                                <div className="bg-card divide-y rounded-xl border">
                                    {organization.invitations.map((invitation) => (
                                        <div key={invitation.id} className="flex items-center justify-between p-3 text-xs">
                                            <div>
                                                <p className="font-medium">{invitation.email}</p>
                                                <p className="text-muted-foreground capitalize">{invitation.role} · expires {shortDate(invitation.expires_at)}</p>
                                            </div>
                                            <span className="text-muted-foreground">Pending</span>
                                        </div>
                                    ))}
                                </div>
                            </>
                        )}
                    </section>

                    <div className="space-y-5">
                        <section>
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                <MessageSquare className="size-4" /> Channels
                            </h2>
                            <div className="bg-card divide-y rounded-xl border">
                                {channels.length === 0 && <p className="text-muted-foreground p-3 text-xs">No channels.</p>}
                                {channels.map((channel) => (
                                    <Link key={channel.id} href={`/messages?chat=${channel.id}`} className="hover:bg-muted/40 flex items-center gap-2 p-3 text-xs">
                                        <span className="text-muted-foreground">#</span>
                                        <span className="font-medium">{channel.name}</span>
                                    </Link>
                                ))}
                            </div>
                        </section>

                        <section>
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                <Users className="size-4" /> Members
                            </h2>
                            <div className="bg-card divide-y rounded-xl border">
                                {organization.members.map((member) => (
                                    <div key={member.id} className="flex items-center gap-2 p-3">
                                        <div className="relative">
                                            <UserAvatar user={member} className="size-7" />
                                            {member.online && <span className="absolute right-0 bottom-0 size-2 rounded-full bg-emerald-500 ring-2 ring-background" />}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-xs font-medium">{member.name}</p>
                                            <p className="text-muted-foreground text-[11px]">
                                                {member.username ? `@${member.username}` : member.email}
                                            </p>
                                        </div>
                                        <span className="text-muted-foreground text-[10px] capitalize">{member.role}</span>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <p className="text-muted-foreground text-[11px]">Organization created {relativeTime(null)}</p>
                    </div>
                </div>
            </div>

            <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Invite to {organization.name}</DialogTitle>
                        <DialogDescription>They will receive an invitation link by email and in-app.</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div className="space-y-1.5">
                            <Label>Email</Label>
                            <Input type="email" value={email} onChange={(event) => setEmail(event.target.value)} placeholder="teammate@company.com" />
                        </div>
                        <div className="space-y-1.5">
                            <Label>Role</Label>
                            <Select value={role} onValueChange={setRole}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="member">Member</SelectItem>
                                    <SelectItem value="admin">Admin</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setInviteOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={invite} disabled={inviting}>
                            <Plus className="size-4" /> {inviting ? 'Sending…' : 'Send invite'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
