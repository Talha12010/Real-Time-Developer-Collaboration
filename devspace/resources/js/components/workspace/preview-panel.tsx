import { ExternalLink, MonitorPlay, Play, RefreshCw, Square } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { toast } from '@/components/ui/toast';
import { api, errorMessage } from '@/lib/api';

interface PreviewStartResponse {
    running: boolean;
    port: number;
    command: string;
    url: string | null;
    log: string;
}

interface PreviewPanelProps {
    projectId: number;
    initialPreviewUrl?: string | null;
    canUse: boolean;
}

export function PreviewPanel({ projectId, initialPreviewUrl, canUse }: PreviewPanelProps) {
    const [previewUrl, setPreviewUrl] = useState<string | null>(initialPreviewUrl ?? null);
    const [command, setCommand] = useState('');
    const [busy, setBusy] = useState(false);
    const [log, setLog] = useState<string | null>(null);
    const [frameKey, setFrameKey] = useState(0);

    const start = async () => {
        setBusy(true);
        setLog(null);
        try {
            const response = await api.post<PreviewStartResponse>(`/api/projects/${projectId}/preview/start`, command.trim() ? { command: command.trim() } : {});
            setPreviewUrl(response.url);
            setLog(response.log || `Running on port ${response.port}: ${response.command}`);
            setFrameKey((value) => value + 1);
            if (!response.running) {
                toast({ title: 'Preview did not start', description: 'Check the server log for details.', variant: 'error' });
            }
        } catch (error) {
            toast({ title: 'Preview failed', description: errorMessage(error), variant: 'error' });
        } finally {
            setBusy(false);
        }
    };

    const stop = async () => {
        setBusy(true);
        try {
            await api.post(`/api/projects/${projectId}/preview/stop`);
            setPreviewUrl(null);
            setLog(null);
        } catch (error) {
            toast({ title: 'Could not stop preview', description: errorMessage(error), variant: 'error' });
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center justify-between border-b px-3 py-2">
                <span className="text-xs font-semibold tracking-wide uppercase">Preview</span>
                <div className="flex items-center gap-1">
                    {previewUrl && (
                        <>
                            <button className="hover:bg-accent rounded p-1" title="Reload" onClick={() => setFrameKey((value) => value + 1)}>
                                <RefreshCw className="size-3.5" />
                            </button>
                            <a className="hover:bg-accent rounded p-1" title="Open in new tab" href={previewUrl} target="_blank" rel="noreferrer">
                                <ExternalLink className="size-3.5" />
                            </a>
                        </>
                    )}
                    {previewUrl ? (
                        <button className="hover:bg-destructive/10 text-destructive rounded p-1" title="Stop preview" onClick={stop} disabled={busy}>
                            <Square className="size-3.5" />
                        </button>
                    ) : (
                        <button className="hover:bg-accent rounded p-1" title="Start preview" onClick={start} disabled={busy || !canUse}>
                            <Play className="size-3.5" />
                        </button>
                    )}
                </div>
            </div>

            {!previewUrl ? (
                <div className="flex flex-1 flex-col items-center justify-center gap-3 p-4 text-center">
                    <MonitorPlay className="text-muted-foreground size-8" />
                    <div>
                        <p className="text-sm font-medium">No preview running</p>
                        <p className="text-muted-foreground mt-1 max-w-xs text-xs">
                            Start the project's development server. It runs inside the isolated workspace container and is proxied securely.
                        </p>
                    </div>
                    <div className="flex w-full max-w-xs flex-col gap-2">
                        <Input value={command} onChange={(event) => setCommand(event.target.value)} placeholder="Optional custom command" className="h-8 text-xs" />
                        <Button size="sm" className="h-8 gap-1.5 text-xs" onClick={start} disabled={busy || !canUse}>
                            <Play className="size-3.5" /> {busy ? 'Starting…' : 'Start preview'}
                        </Button>
                    </div>
                    {log && <pre className="text-muted-foreground max-h-40 w-full overflow-auto rounded bg-slate-950 p-2 text-left font-mono text-[10px] text-slate-300">{log}</pre>}
                </div>
            ) : (
                <div className="flex min-h-0 flex-1 flex-col">
                    <div className="bg-muted/50 text-muted-foreground truncate border-b px-2 py-1 text-[10px]">{previewUrl}</div>
                    <iframe key={frameKey} src={previewUrl} className="min-h-0 flex-1 bg-white" title="Project preview" sandbox="allow-scripts allow-same-origin allow-forms allow-popups" />
                </div>
            )}
        </div>
    );
}
