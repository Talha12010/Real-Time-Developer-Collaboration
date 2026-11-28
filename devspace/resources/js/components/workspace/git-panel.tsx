import { ArrowDown, ArrowUp, GitBranch, GitCommitHorizontal, Plus, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import { api, errorMessage } from '@/lib/api';
import { relativeTime } from '@/lib/format';
import { cn } from '@/lib/utils';

interface GitStatusResponse {
    status: {
        branch: string;
        changes: Array<{ status: string; path: string }>;
        ahead: number;
        behind: number;
        clean: boolean;
    };
}

interface BranchesResponse {
    branches: { current: string; branches: string[] };
}

interface LogResponse {
    commits: Array<{ sha: string; short_sha: string; author_name: string; message: string; committed_at: string }>;
}

interface GitPanelProps {
    projectId: number;
    canManage: boolean;
}

export function GitPanel({ projectId, canManage }: GitPanelProps) {
    const [status, setStatus] = useState<GitStatusResponse['status'] | null>(null);
    const [branches, setBranches] = useState<BranchesResponse['branches'] | null>(null);
    const [commits, setCommits] = useState<LogResponse['commits']>([]);
    const [message, setMessage] = useState('');
    const [newBranch, setNewBranch] = useState('');
    const [creating, setCreating] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);
    const [diff, setDiff] = useState<{ path: string; unstaged: string; staged: string } | null>(null);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        try {
            const [statusResponse, branchesResponse, logResponse] = await Promise.all([
                api.get<GitStatusResponse>(`/api/projects/${projectId}/git/status`),
                api.get<BranchesResponse>(`/api/projects/${projectId}/git/branches`),
                api.get<LogResponse>(`/api/projects/${projectId}/git/log`),
            ]);
            setStatus(statusResponse.status);
            setBranches(branchesResponse.branches);
            setCommits(logResponse.commits);
            setError(null);
        } catch (err) {
            setError(errorMessage(err));
        }
    }, [projectId]);

    useEffect(() => {
        void load();
    }, [load]);

    const run = async (key: string, action: () => Promise<unknown>, success: string) => {
        setBusy(key);
        try {
            await action();
            toast({ title: success, variant: 'success' });
            await load();
        } catch (err) {
            toast({ title: 'Git operation failed', description: errorMessage(err), variant: 'error' });
        } finally {
            setBusy(null);
        }
    };

    const checkout = (branch: string) =>
        run('checkout', () => api.post(`/api/projects/${projectId}/git/checkout`, { branch }), `Switched to ${branch}`);

    const createBranch = async () => {
        if (!newBranch.trim()) return;
        await run('branch', () => api.post(`/api/projects/${projectId}/git/branches`, { name: newBranch.trim() }), 'Branch created');
        setNewBranch('');
        setCreating(false);
    };

    const commit = async () => {
        if (!message.trim()) return;
        await run('commit', () => api.post(`/api/projects/${projectId}/git/commit`, { message: message.trim() }), 'Changes committed');
        setMessage('');
    };

    const openDiff = async (path: string) => {
        try {
            const response = await api.get<{ diff: { unstaged: string; staged: string } }>(`/api/projects/${projectId}/git/diff`, { path });
            setDiff({ path, ...response.diff });
        } catch (err) {
            toast({ title: 'Could not load diff', description: errorMessage(err), variant: 'error' });
        }
    };

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center justify-between border-b px-3 py-2">
                <span className="text-xs font-semibold tracking-wide uppercase">Source control</span>
                <button className="hover:bg-accent rounded p-1" title="Refresh" onClick={() => void load()}>
                    <RefreshCw className="size-3.5" />
                </button>
            </div>

            <div className="flex-1 space-y-4 overflow-auto p-3">
                {error ? (
                    <p className="text-muted-foreground text-xs">{error}</p>
                ) : (
                    <>
                        <div className="space-y-2">
                            <div className="flex items-center gap-1.5 text-xs">
                                <GitBranch className="size-3.5" />
                                <select
                                    className="bg-background h-7 flex-1 rounded border px-1.5 text-xs"
                                    value={branches?.current ?? status?.branch ?? ''}
                                    onChange={(event) => void checkout(event.target.value)}
                                    disabled={!canManage || busy !== null}
                                >
                                    {(branches?.branches ?? [status?.branch ?? 'main']).map((branch) => (
                                        <option key={branch} value={branch}>
                                            {branch}
                                        </option>
                                    ))}
                                </select>
                                {canManage && (
                                    <button className="hover:bg-accent rounded p-1" title="Create branch" onClick={() => setCreating((value) => !value)}>
                                        <Plus className="size-3.5" />
                                    </button>
                                )}
                            </div>
                            {creating && (
                                <div className="flex gap-1">
                                    <Input
                                        autoFocus
                                        value={newBranch}
                                        onChange={(event) => setNewBranch(event.target.value)}
                                        placeholder="feature/new-branch"
                                        className="h-7 text-xs"
                                        onKeyDown={(event) => event.key === 'Enter' && void createBranch()}
                                    />
                                    <Button size="sm" className="h-7 px-2 text-xs" onClick={() => void createBranch()} disabled={busy !== null}>
                                        Create
                                    </Button>
                                </div>
                            )}
                            <div className="text-muted-foreground flex items-center gap-3 text-[11px]">
                                <span>{status?.clean ? 'Working tree clean' : `${status?.changes.length ?? 0} change(s)`}</span>
                                <span className="flex items-center gap-1">
                                    <ArrowUp className="size-3" /> {status?.ahead ?? 0}
                                </span>
                                <span className="flex items-center gap-1">
                                    <ArrowDown className="size-3" /> {status?.behind ?? 0}
                                </span>
                            </div>
                        </div>

                        {canManage && (
                            <div className="flex gap-1">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="h-7 flex-1 text-xs"
                                    disabled={busy !== null}
                                    onClick={() => void run('pull', () => api.post(`/api/projects/${projectId}/git/pull`), 'Pulled latest changes')}
                                >
                                    Pull
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="h-7 flex-1 text-xs"
                                    disabled={busy !== null}
                                    onClick={() => void run('push', () => api.post(`/api/projects/${projectId}/git/push`), 'Pushed changes')}
                                >
                                    Push
                                </Button>
                            </div>
                        )}

                        <div className="space-y-1">
                            <p className="text-muted-foreground text-[11px] font-medium tracking-wide uppercase">Changes</p>
                            {status?.changes.length === 0 && <p className="text-muted-foreground text-xs">No changes.</p>}
                            {status?.changes.map((change) => (
                                <button
                                    key={`${change.status}-${change.path}`}
                                    className="hover:bg-muted flex w-full items-center gap-2 rounded px-1.5 py-1 text-left text-xs"
                                    onClick={() => void openDiff(change.path)}
                                >
                                    <span className="text-amber-500 font-mono">{change.status || 'M'}</span>
                                    <span className="truncate">{change.path}</span>
                                </button>
                            ))}
                        </div>

                        {canManage && (
                            <div className="space-y-2">
                                <Textarea
                                    value={message}
                                    onChange={(event) => setMessage(event.target.value)}
                                    placeholder="Commit message"
                                    className="min-h-16 text-xs"
                                />
                                <Button
                                    size="sm"
                                    className="h-7 w-full gap-1.5 text-xs"
                                    onClick={() => void commit()}
                                    disabled={busy !== null || !message.trim() || status?.changes.length === 0}
                                >
                                    <GitCommitHorizontal className="size-3.5" />
                                    {busy === 'commit' ? 'Committing…' : 'Commit all changes'}
                                </Button>
                            </div>
                        )}

                        <div className="space-y-1">
                            <p className="text-muted-foreground text-[11px] font-medium tracking-wide uppercase">Recent commits</p>
                            {commits.length === 0 && <p className="text-muted-foreground text-xs">No commits yet.</p>}
                            {commits.slice(0, 12).map((commit) => (
                                <div key={commit.sha} className="rounded px-1.5 py-1 text-xs">
                                    <div className="flex items-center gap-1.5">
                                        <span className="text-muted-foreground font-mono">{commit.short_sha}</span>
                                        <span className="truncate font-medium">{commit.message}</span>
                                    </div>
                                    <p className="text-muted-foreground mt-0.5 text-[10px]">
                                        {commit.author_name} · {relativeTime(commit.committed_at)}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>

            <Dialog open={diff !== null} onOpenChange={(open) => !open && setDiff(null)}>
                <DialogContent className="max-w-3xl">
                    <DialogHeader>
                        <DialogTitle className="font-mono text-sm">{diff?.path}</DialogTitle>
                        <DialogDescription>Working tree diff.</DialogDescription>
                    </DialogHeader>
                    <pre className={cn('max-h-[60vh] overflow-auto rounded bg-slate-950 p-3 font-mono text-[11px] text-slate-200')}>
                        {diff?.staged ? `# staged\n${diff.staged}\n\n` : ''}
                        {diff?.unstaged || '# no unstaged changes'}
                    </pre>
                </DialogContent>
            </Dialog>
        </div>
    );
}
