import { FitAddon } from '@xterm/addon-fit';
import { WebLinksAddon } from '@xterm/addon-web-links';
import { Terminal as XTerm } from '@xterm/xterm';
import '@xterm/xterm/css/xterm.css';
import { Plus, RefreshCw, TerminalSquare, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { toast } from '@/components/ui/toast';
import { api, errorMessage } from '@/lib/api';
import { cn } from '@/lib/utils';
import type { TerminalSession } from '@/types/devspace';

interface TerminalToken {
    token: string;
    gateway_url: string;
    expires_in: number;
    session: TerminalSession;
}

interface TerminalViewProps {
    session: TerminalSession;
    token?: string;
    gatewayUrl: string;
    active: boolean;
    onExit: (sessionId: number) => void;
}

function TerminalView({ session, token, gatewayUrl, active, onExit }: TerminalViewProps) {
    const containerRef = useRef<HTMLDivElement>(null);
    const termRef = useRef<XTerm | null>(null);
    const fitRef = useRef<FitAddon | null>(null);
    const socketRef = useRef<WebSocket | null>(null);
    const [state, setState] = useState<'connecting' | 'connected' | 'closed' | 'error'>('connecting');
    const [attempt, setAttempt] = useState(0);
    const [resolvedToken, setResolvedToken] = useState<string | undefined>(token);
    const [resolvedUrl, setResolvedUrl] = useState<string>(gatewayUrl);

    const connect = useCallback(async () => {
        setState('connecting');
        let activeToken = resolvedToken;

        if (!activeToken) {
            try {
                const response = await api.post<TerminalToken>(`/api/terminals/${session.id}/token`);
                activeToken = response.token;
                setResolvedToken(response.token);
                setResolvedUrl(response.gateway_url);
            } catch (error) {
                setState('error');
                toast({ title: 'Terminal unavailable', description: errorMessage(error), variant: 'error' });
                return;
            }
        }

        const base = resolvedUrl || gatewayUrl;
        const separator = base.includes('?') ? '&' : '?';
        const socket = new WebSocket(`${base.replace(/\/$/, '')}/ws${separator}token=${encodeURIComponent(activeToken)}`);
        socketRef.current = socket;

        socket.onopen = () => setState('connected');
        socket.onmessage = (event) => {
            try {
                const message = JSON.parse(event.data as string) as { type: string; data?: string; message?: string; code?: number };
                if (message.type === 'output' && typeof message.data === 'string') {
                    termRef.current?.write(message.data);
                } else if (message.type === 'exit') {
                    termRef.current?.write(`\r\n\x1b[90m[process exited with code ${message.code ?? 0}]\x1b[0m\r\n`);
                    setState('closed');
                    onExit(session.id);
                } else if (message.type === 'error') {
                    termRef.current?.write(`\r\n\x1b[31m${message.message ?? 'Terminal error'}\x1b[0m\r\n`);
                }
            } catch {
                termRef.current?.write(event.data as string);
            }
        };
        socket.onerror = () => setState('error');
        socket.onclose = () => setState((current) => (current === 'error' ? 'error' : 'closed'));
    }, [gatewayUrl, onExit, resolvedToken, resolvedUrl, session.id]);

    useEffect(() => {
        if (!containerRef.current) return;

        const term = new XTerm({
            cursorBlink: true,
            fontSize: 12,
            fontFamily: "'JetBrains Mono', 'Fira Code', Consolas, monospace",
            scrollback: 5000,
            theme: {
                background: '#0b1120',
                foreground: '#e2e8f0',
                cursor: '#38bdf8',
                selectionBackground: '#334155',
                black: '#0f172a',
                red: '#f87171',
                green: '#4ade80',
                yellow: '#facc15',
                blue: '#60a5fa',
                magenta: '#c084fc',
                cyan: '#22d3ee',
                white: '#e2e8f0',
            },
        });
        const fit = new FitAddon();
        term.loadAddon(fit);
        term.loadAddon(new WebLinksAddon());
        term.open(containerRef.current);
        termRef.current = term;
        fitRef.current = fit;

        try {
            fit.fit();
        } catch {
            // Container may still be hidden; fit happens when activated.
        }

        const send = (payload: unknown) => {
            if (socketRef.current?.readyState === WebSocket.OPEN) {
                socketRef.current.send(JSON.stringify(payload));
            }
        };

        term.onData((data) => send({ type: 'input', data }));
        term.onResize(({ cols, rows }) => send({ type: 'resize', cols, rows }));

        void connect();

        return () => {
            socketRef.current?.close();
            term.dispose();
            termRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!active) return;
        const timer = window.setTimeout(() => {
            try {
                fitRef.current?.fit();
                const term = termRef.current;
                const socket = socketRef.current;
                if (term && socket?.readyState === WebSocket.OPEN) {
                    socket.send(JSON.stringify({ type: 'resize', cols: term.cols, rows: term.rows }));
                }
                term?.focus();
            } catch {
                // ignore fit errors
            }
        }, 60);
        return () => window.clearTimeout(timer);
    }, [active]);

    useEffect(() => {
        const observer = new ResizeObserver(() => {
            if (!active) return;
            try {
                fitRef.current?.fit();
            } catch {
                // ignore
            }
        });
        if (containerRef.current) observer.observe(containerRef.current);
        return () => observer.disconnect();
    }, [active]);

    useEffect(() => {
        if (attempt === 0) return;
        void connect();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [attempt]);

    return (
        <div className="relative h-full">
            <div ref={containerRef} className="h-full w-full" />
            {state !== 'connected' && (
                <div className="absolute right-3 bottom-2 flex items-center gap-2 text-[11px]">
                    <span className={cn('rounded px-1.5 py-0.5', state === 'error' ? 'bg-red-500/20 text-red-300' : 'bg-slate-700 text-slate-200')}>
                        {state === 'connecting' ? 'Connecting…' : state === 'closed' ? 'Session ended' : state === 'error' ? 'Connection error' : 'Live'}
                    </span>
                    {state !== 'connecting' && (
                        <button className="flex items-center gap-1 rounded bg-slate-700 px-1.5 py-0.5 text-slate-200 hover:bg-slate-600" onClick={() => setAttempt((value) => value + 1)}>
                            <RefreshCw className="size-3" /> Reconnect
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}

interface TerminalPaneProps {
    projectId: number;
    initialSessions: TerminalSession[];
    gatewayUrl: string;
    canUse: boolean;
}

export function TerminalPane({ projectId, initialSessions, gatewayUrl, canUse }: TerminalPaneProps) {
    const [sessions, setSessions] = useState<Array<TerminalSession & { token?: string }>>(initialSessions);
    const [activeId, setActiveId] = useState<number | null>(initialSessions[0]?.id ?? null);
    const [creating, setCreating] = useState(false);

    const createTerminal = async () => {
        setCreating(true);
        try {
            const response = await api.post<TerminalToken>(`/api/projects/${projectId}/workspace/terminal`, {
                cols: 120,
                rows: 30,
            });
            setSessions((current) => [...current, { ...response.session, token: response.token }]);
            setActiveId(response.session.id);
        } catch (error) {
            toast({ title: 'Could not start terminal', description: errorMessage(error), variant: 'error' });
        } finally {
            setCreating(false);
        }
    };

    const closeTerminal = async (sessionId: number) => {
        try {
            await api.delete(`/api/terminals/${sessionId}`);
        } catch {
            // Session may already be closed server side.
        }
        setSessions((current) => current.filter((session) => session.id !== sessionId));
        setActiveId((current) => (current === sessionId ? null : current));
    };

    const removeEnded = (sessionId: number) => {
        setSessions((current) => current.filter((session) => session.id !== sessionId));
        setActiveId((current) => (current === sessionId ? null : current));
    };

    return (
        <div className="flex h-full flex-col bg-[#0b1120]">
            <div className="flex items-center gap-1 border-b border-slate-800 bg-slate-900 px-2">
                <TerminalSquare className="ml-1 size-3.5 text-slate-400" />
                <div className="flex flex-1 items-center gap-1 overflow-x-auto py-1">
                    {sessions.map((session) => (
                        <button
                            key={session.id}
                            className={cn(
                                'group flex items-center gap-1.5 rounded-t px-2.5 py-1 text-[11px] whitespace-nowrap',
                                activeId === session.id ? 'bg-[#0b1120] text-slate-100' : 'text-slate-400 hover:text-slate-200',
                            )}
                            onClick={() => setActiveId(session.id)}
                        >
                            {session.label}
                            <span
                                className="rounded p-0.5 opacity-0 group-hover:opacity-100"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    void closeTerminal(session.id);
                                }}
                            >
                                <X className="size-3" />
                            </span>
                        </button>
                    ))}
                </div>
                {canUse && (
                    <Button size="sm" variant="ghost" className="h-6 gap-1 px-2 text-[11px] text-slate-300 hover:bg-slate-800 hover:text-white" onClick={createTerminal} disabled={creating}>
                        <Plus className="size-3" /> {creating ? 'Starting…' : 'Terminal'}
                    </Button>
                )}
            </div>
            <div className="relative min-h-0 flex-1">
                {sessions.length === 0 ? (
                    <div className="flex h-full flex-col items-center justify-center gap-2 text-slate-500">
                        <TerminalSquare className="size-6" />
                        <p className="text-xs">No terminal sessions.</p>
                        {canUse && (
                            <Button size="sm" variant="outline" className="h-7 border-slate-700 bg-slate-900 text-xs text-slate-200 hover:bg-slate-800" onClick={createTerminal}>
                                Open a terminal
                            </Button>
                        )}
                    </div>
                ) : (
                    sessions.map((session) => (
                        <div key={session.id} className={cn('absolute inset-0 p-2', activeId === session.id ? 'block' : 'hidden')}>
                            <TerminalView session={session} token={session.token} gatewayUrl={gatewayUrl} active={activeId === session.id} onExit={removeEnded} />
                        </div>
                    ))
                )}
            </div>
        </div>
    );
}
