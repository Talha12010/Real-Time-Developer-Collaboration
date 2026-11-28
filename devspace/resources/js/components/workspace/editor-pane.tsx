import { HocuspocusProvider } from '@hocuspocus/provider';
import Editor, { loader, type OnMount } from '@monaco-editor/react';
import * as monaco from 'monaco-editor';
import editorWorker from 'monaco-editor/esm/vs/editor/editor.worker?worker';
import cssWorker from 'monaco-editor/esm/vs/language/css/css.worker?worker';
import htmlWorker from 'monaco-editor/esm/vs/language/html/html.worker?worker';
import jsonWorker from 'monaco-editor/esm/vs/language/json/json.worker?worker';
import tsWorker from 'monaco-editor/esm/vs/language/typescript/ts.worker?worker';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import * as Y from 'yjs';
import { MonacoBinding } from 'y-monaco';

import { toast } from '@/components/ui/toast';
import { api, errorMessage } from '@/lib/api';
import type { UserSummary } from '@/types/devspace';

self.MonacoEnvironment = {
    getWorker(_moduleId: string, label: string) {
        if (label === 'json') return new jsonWorker();
        if (label === 'css' || label === 'scss' || label === 'less') return new cssWorker();
        if (label === 'html' || label === 'handlebars' || label === 'razor') return new htmlWorker();
        if (label === 'typescript' || label === 'javascript') return new tsWorker();
        return new editorWorker();
    },
};

loader.config({ monaco });

export type CollabStatus = 'offline' | 'connecting' | 'connected' | 'error';

export interface CollaboratorState {
    clientId: number;
    user: { id: number; name: string; avatar_url?: string | null; color?: string };
}

interface CollabToken {
    token: string;
    url: string;
    document: string;
    file_id: number;
    path: string;
    expires_in: number;
}

interface EditorPaneProps {
    fileId: number;
    path: string;
    language?: string | null;
    content: string;
    canEdit: boolean;
    user: UserSummary;
    onDirtyChange: (dirty: boolean) => void;
    onSaved: (content: string) => void;
    onCollaborators: (users: CollaboratorState[]) => void;
    onCollabStatus: (status: CollabStatus) => void;
}

function useIsDark(): boolean {
    const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'));

    useEffect(() => {
        const observer = new MutationObserver(() => setDark(document.documentElement.classList.contains('dark')));
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);

    return dark;
}

export function EditorPane({
    fileId,
    path,
    language,
    content,
    canEdit,
    user,
    onDirtyChange,
    onSaved,
    onCollaborators,
    onCollabStatus,
}: EditorPaneProps) {
    const dark = useIsDark();
    const [status, setStatus] = useState<'loading' | 'ready'>('loading');
    const [collab, setCollab] = useState<CollabStatus>('connecting');
    const editorRef = useRef<monaco.editor.IStandaloneCodeEditor | null>(null);
    const monacoRef = useRef<typeof monaco | null>(null);
    const providerRef = useRef<HocuspocusProvider | null>(null);
    const bindingRef = useRef<MonacoBinding | null>(null);
    const docRef = useRef<Y.Doc | null>(null);
    const saveTimer = useRef<number | null>(null);
    const collabActive = useRef(false);
    const latestContent = useRef(content);
    const savedContent = useRef(content);

    const save = useCallback(
        async (value: string) => {
            if (!canEdit || value === savedContent.current) return;
            try {
                await api.put(`/api/files/${fileId}`, { content: value });
                savedContent.current = value;
                onSaved(value);
                onDirtyChange(false);
            } catch (error) {
                toast({ title: 'Could not save file', description: errorMessage(error), variant: 'error' });
            }
        },
        [canEdit, fileId, onDirtyChange, onSaved],
    );

    const scheduleSave = useCallback(
        (value: string) => {
            if (saveTimer.current) window.clearTimeout(saveTimer.current);
            saveTimer.current = window.setTimeout(() => void save(value), 1200);
        },
        [save],
    );

    const teardownCollab = useCallback(() => {
        bindingRef.current?.destroy();
        bindingRef.current = null;
        providerRef.current?.destroy();
        providerRef.current = null;
        docRef.current?.destroy();
        docRef.current = null;
        collabActive.current = false;
    }, []);

    const connectCollab = useCallback(async () => {
        if (!canEdit) {
            setCollab('offline');
            onCollabStatus('offline');
            return;
        }

        setCollab('connecting');
        onCollabStatus('connecting');

        try {
            const token = await api.post<CollabToken>(`/api/files/${fileId}/collab-token`);

            if (!editorRef.current || !monacoRef.current) {
                return;
            }

            const model = editorRef.current.getModel();
            if (!model) return;

            const doc = new Y.Doc();
            const provider = new HocuspocusProvider({
                url: token.url,
                name: token.document,
                token: token.token,
                document: doc,
                onStatus: ({ status: next }) => {
                    const mapped: CollabStatus = next === 'connected' ? 'connected' : next === 'disconnected' ? 'offline' : 'connecting';
                    setCollab(mapped);
                    onCollabStatus(mapped);
                    collabActive.current = next === 'connected';
                },
                onAuthenticationFailed: () => {
                    setCollab('error');
                    onCollabStatus('error');
                    collabActive.current = false;
                },
                onAwarenessChange: ({ states }) => {
                    const users = states
                        .filter((state) => state && typeof state === 'object' && 'user' in state)
                        .map((state) => ({
                            clientId: state.clientId,
                            user: state.user as CollaboratorState['user'],
                        }));
                    onCollaborators(users);
                },
            });

            provider.setAwarenessField('user', {
                id: user.id,
                name: user.name,
                avatar_url: user.avatar_url ?? null,
                color: ['#2563eb', '#db2777', '#059669', '#d97706', '#7c3aed', '#0891b2'][user.id % 6],
            });

            const ytext = doc.getText('monaco');
            const binding = new MonacoBinding(ytext, model, new Set([editorRef.current]), provider.awareness);

            docRef.current = doc;
            providerRef.current = provider;
            bindingRef.current = binding;
            collabActive.current = true;
            setCollab('connected');
            onCollabStatus('connected');
        } catch {
            setCollab('offline');
            onCollabStatus('offline');
            collabActive.current = false;
        }
    }, [canEdit, fileId, onCollabStatus, onCollaborators, user]);

    const handleMount: OnMount = (editor, monacoInstance) => {
        editorRef.current = editor;
        monacoRef.current = monacoInstance;

        editor.addCommand(monacoInstance.KeyMod.CtrlCmd | monacoInstance.KeyCode.KeyS, () => {
            const value = editor.getValue();
            if (saveTimer.current) window.clearTimeout(saveTimer.current);
            void save(value);
        });

        setStatus('ready');
        void connectCollab();
    };

    useEffect(() => {
        return () => {
            if (saveTimer.current) window.clearTimeout(saveTimer.current);
            teardownCollab();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        latestContent.current = content;
    }, [content]);

    const handleChange = (value: string | undefined) => {
        const next = value ?? '';
        latestContent.current = next;
        const dirty = next !== savedContent.current;
        onDirtyChange(dirty);
        if (collabActive.current) return;
        if (dirty) scheduleSave(next);
    };

    const badge = useMemo(() => {
        if (collab === 'connected') return { label: 'Live · synced', className: 'bg-emerald-500' };
        if (collab === 'connecting') return { label: 'Connecting…', className: 'bg-amber-500' };
        if (collab === 'error') return { label: 'Collaboration offline', className: 'bg-red-500' };
        return { label: canEdit ? 'Autosave' : 'Read only', className: 'bg-slate-400' };
    }, [collab, canEdit]);

    return (
        <div className="relative flex h-full min-h-0 flex-col">
            <div className="text-muted-foreground flex items-center justify-between border-b px-3 py-1 text-[11px]">
                <span className="truncate">{path}</span>
                <span className="flex items-center gap-1.5">
                    <span className={`size-1.5 rounded-full ${badge.className}`} />
                    {badge.label}
                </span>
            </div>
            <div className="min-h-0 flex-1">
                {status === 'loading' && <div className="text-muted-foreground p-4 text-xs">Loading editor…</div>}
                <Editor
                    key={fileId}
                    path={path}
                    language={language ?? 'plaintext'}
                    defaultValue={content}
                    theme={dark ? 'vs-dark' : 'light'}
                    onMount={handleMount}
                    onChange={handleChange}
                    loading={<div className="text-muted-foreground p-4 text-xs">Loading editor…</div>}
                    options={{
                        readOnly: !canEdit,
                        readOnlyMessage: { value: 'You have view-only access to this project.' },
                        automaticLayout: true,
                        minimap: { enabled: true, scale: 1 },
                        fontSize: 13,
                        fontFamily: "'JetBrains Mono', 'Fira Code', Consolas, monospace",
                        fontLigatures: true,
                        tabSize: 4,
                        scrollBeyondLastLine: false,
                        smoothScrolling: true,
                        cursorSmoothCaretAnimation: 'on',
                        renderWhitespace: 'selection',
                        bracketPairColorization: { enabled: true },
                        padding: { top: 12 },
                        fixedOverflowWidgets: true,
                    }}
                />
            </div>
        </div>
    );
}
