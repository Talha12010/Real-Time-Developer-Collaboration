import { Users } from 'lucide-react';

import { UserAvatar } from '@/components/devspace/shared';
import { cn } from '@/lib/utils';
import type { CollaboratorState } from '@/components/workspace/editor-pane';
import type { UserSummary } from '@/types/devspace';

interface CollaboratorsPanelProps {
    members: UserSummary[];
    activeCollaborators: CollaboratorState[];
    currentUserId: number;
    activeFilePath?: string | null;
}

export function CollaboratorsPanel({ members, activeCollaborators, currentUserId, activeFilePath }: CollaboratorsPanelProps) {
    const inFile = activeCollaborators.filter((entry) => entry.user.id !== currentUserId);

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center justify-between border-b px-3 py-2">
                <span className="text-xs font-semibold tracking-wide uppercase">Collaborators</span>
                <span className="text-muted-foreground text-[10px]">{members.filter((member) => member.online).length} online</span>
            </div>

            <div className="flex-1 space-y-5 overflow-auto p-3">
                <div>
                    <p className="text-muted-foreground mb-2 text-[11px] font-medium tracking-wide uppercase">In this file</p>
                    {activeFilePath == null ? (
                        <p className="text-muted-foreground text-xs">Open a file to see live editors.</p>
                    ) : inFile.length === 0 ? (
                        <p className="text-muted-foreground text-xs">You're the only one editing this file.</p>
                    ) : (
                        <div className="space-y-2">
                            {inFile.map((entry) => (
                                <div key={`${entry.clientId}-${entry.user.id}`} className="flex items-center gap-2">
                                    <UserAvatar user={{ id: entry.user.id, name: entry.user.name, avatar_url: entry.user.avatar_url }} className="size-7" />
                                    <span className="truncate text-xs">{entry.user.name}</span>
                                    <span className="ml-auto size-2 rounded-full" style={{ backgroundColor: entry.user.color ?? '#22c55e' }} />
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <div>
                    <p className="text-muted-foreground mb-2 text-[11px] font-medium tracking-wide uppercase">Project members</p>
                    {members.length === 0 ? (
                        <p className="text-muted-foreground flex items-center gap-1.5 text-xs">
                            <Users className="size-3.5" /> No members yet.
                        </p>
                    ) : (
                        <div className="space-y-2">
                            {members.map((member) => (
                                <div key={member.id} className="flex items-center gap-2">
                                    <span className="relative">
                                        <UserAvatar user={member} className="size-7" />
                                        <span
                                            className={cn(
                                                'absolute -right-0.5 -bottom-0.5 size-2 rounded-full border-2 border-white dark:border-slate-950',
                                                member.online ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700',
                                            )}
                                        />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-medium">
                                            {member.name}
                                            {member.id === currentUserId && <span className="text-muted-foreground"> (you)</span>}
                                        </p>
                                        <p className="text-muted-foreground truncate text-[10px] capitalize">{member.role ?? 'member'}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
