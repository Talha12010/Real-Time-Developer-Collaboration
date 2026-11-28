import { Head, router } from '@inertiajs/react';
import { CalendarClock, MonitorPlay, Plus, Video, VideoOff } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, PageHeader, StatusBadge, UserAvatar } from '@/components/devspace/shared';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import AppLayout from '@/layouts/app-layout';
import { api, errorMessage } from '@/lib/api';
import { dateTime, relativeTime } from '@/lib/format';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Meetings', href: '/meetings' }];

interface MeetingRow {
    id: number;
    title: string;
    description?: string | null;
    room_code?: string;
    type: string;
    status: string;
    project_id?: number | null;
    organization_id?: number | null;
    host?: { id: number; name: string; avatar_url?: string | null } | null;
    scheduled_at?: string | null;
    started_at?: string | null;
    ended_at?: string | null;
    participants?: Array<{ user_id: number; name?: string | null; avatar_url?: string | null; role?: string; status?: string }>;
}

interface MeetingsProps {
    meetings: MeetingRow[];
    projects: Array<{ id: number; name: string; organization_id?: number | null }>;
    organizations: Array<{ id: number; name: string }>;
}

export default function MeetingsIndex({ meetings, projects, organizations }: MeetingsProps) {
    const [open, setOpen] = useState(false);
    const [title, setTitle] = useState('');
    const [description, setDescription] = useState('');
    const [type, setType] = useState('video');
    const [scope, setScope] = useState('none');
    const [scheduledAt, setScheduledAt] = useState('');
    const [creating, setCreating] = useState(false);

    const live = meetings.filter((meeting) => meeting.status === 'live');
    const upcoming = meetings.filter((meeting) => meeting.status === 'scheduled');
    const past = meetings.filter((meeting) => !['live', 'scheduled'].includes(meeting.status));

    const create = async () => {
        if (!title.trim()) return;
        setCreating(true);
        try {
            const [scopeType, scopeId] = scope.split(':');
            const payload: Record<string, unknown> = {
                title: title.trim(),
                description: description.trim() || null,
                type,
                scheduled_at: scheduledAt || null,
            };
            if (scopeType === 'project') payload.project_id = Number(scopeId);
            if (scopeType === 'organization') payload.organization_id = Number(scopeId);

            const response = await api.post<{ meeting: MeetingRow }>('/api/meetings', payload);
            toast({ title: 'Meeting created', variant: 'success' });
            router.visit(`/meetings/${response.meeting.id}`);
        } catch (error) {
            toast({ title: 'Could not create meeting', description: errorMessage(error), variant: 'error' });
        } finally {
            setCreating(false);
        }
    };

    const renderMeeting = (meeting: MeetingRow) => {
        const joined = (meeting.participants ?? []).filter((participant) => participant.status === 'joined');
        return (
            <div key={meeting.id} className="bg-card flex flex-col gap-3 rounded-xl border p-4">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <div className="flex items-center gap-2">
                            <p className="truncate text-sm font-semibold">{meeting.title}</p>
                            <StatusBadge status={meeting.status} />
                        </div>
                        <p className="text-muted-foreground mt-1 line-clamp-2 text-xs">{meeting.description || 'No agenda provided.'}</p>
                    </div>
                    <span className="bg-muted text-muted-foreground rounded-md p-2">
                        {meeting.type === 'audio' ? <VideoOff className="size-4" /> : <Video className="size-4" />}
                    </span>
                </div>

                <div className="text-muted-foreground flex flex-wrap items-center gap-3 text-[11px]">
                    <span className="flex items-center gap-1">
                        <CalendarClock className="size-3.5" />
                        {meeting.scheduled_at ? dateTime(meeting.scheduled_at) : relativeTime(meeting.started_at)}
                    </span>
                    {meeting.host && (
                        <span className="flex items-center gap-1">
                            <UserAvatar user={meeting.host} className="size-4" /> {meeting.host.name}
                        </span>
                    )}
                    <span className="flex items-center gap-1">
                        <MonitorPlay className="size-3.5" /> {joined.length} in room
                    </span>
                </div>

                <div className="flex items-center gap-2">
                    <Button size="sm" className="h-8 text-xs" onClick={() => router.visit(`/meetings/${meeting.id}`)}>
                        {meeting.status === 'live' ? 'Join now' : meeting.status === 'scheduled' ? 'Open room' : 'View details'}
                    </Button>
                    {meeting.room_code && <span className="text-muted-foreground font-mono text-[10px]">{meeting.room_code}</span>}
                </div>
            </div>
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Meetings" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Meetings"
                    description="Jump into a call with your team, share your screen, and collaborate live."
                    actions={
                        <Button size="sm" onClick={() => setOpen(true)}>
                            <Plus className="size-4" /> New meeting
                        </Button>
                    }
                />

                {meetings.length === 0 ? (
                    <EmptyState icon={Video} title="No meetings yet" description="Schedule a meeting or start an instant call with your project team." action={{ label: 'Create a meeting', onClick: () => setOpen(true) }} />
                ) : (
                    <div className="space-y-6">
                        {live.length > 0 && (
                            <section>
                                <h2 className="mb-2 text-sm font-semibold">Live now</h2>
                                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{live.map(renderMeeting)}</div>
                            </section>
                        )}
                        {upcoming.length > 0 && (
                            <section>
                                <h2 className="mb-2 text-sm font-semibold">Upcoming</h2>
                                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{upcoming.map(renderMeeting)}</div>
                            </section>
                        )}
                        {past.length > 0 && (
                            <section>
                                <h2 className="mb-2 text-sm font-semibold">Past meetings</h2>
                                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{past.map(renderMeeting)}</div>
                            </section>
                        )}
                    </div>
                )}
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>New meeting</DialogTitle>
                        <DialogDescription>Invite everyone in a project or organization. Participants get a notification.</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div>
                            <Label htmlFor="meeting-title">Title</Label>
                            <Input id="meeting-title" value={title} onChange={(event) => setTitle(event.target.value)} placeholder="Sprint planning" />
                        </div>
                        <div>
                            <Label htmlFor="meeting-description">Agenda</Label>
                            <Textarea id="meeting-description" value={description} onChange={(event) => setDescription(event.target.value)} placeholder="What will you cover?" className="min-h-20" />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <Label>Type</Label>
                                <Select value={type} onValueChange={setType}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="video">Video</SelectItem>
                                        <SelectItem value="audio">Audio</SelectItem>
                                        <SelectItem value="screen">Screen share</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>Invite</Label>
                                <Select value={scope} onValueChange={setScope}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Only me</SelectItem>
                                        {projects.map((project) => (
                                            <SelectItem key={`project-${project.id}`} value={`project:${project.id}`}>
                                                Project · {project.name}
                                            </SelectItem>
                                        ))}
                                        {organizations.map((organization) => (
                                            <SelectItem key={`org-${organization.id}`} value={`organization:${organization.id}`}>
                                                Org · {organization.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="meeting-time">Scheduled for</Label>
                            <Input id="meeting-time" type="datetime-local" value={scheduledAt} onChange={(event) => setScheduledAt(event.target.value)} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={create} disabled={creating || !title.trim()}>
                            {creating ? 'Creating…' : 'Create & open'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
