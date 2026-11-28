import { Head, Link, usePage } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import {
    Code2,
    FileCode2,
    GitBranch,
    LayoutPanelLeft,
    Loader2,
    MonitorPlay,
    PanelBottomClose,
    PanelBottomOpen,
    PanelRightClose,
    PanelRightOpen,
    Play,
    Save,
    TerminalSquare,
    Users,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { UserAvatar } from '@/components/devspace/shared';
import { CollaboratorsPanel } from '@/components/workspace/collaborators-panel';
import { EditorPane, type CollabStatus, type CollaboratorState } from '@/components/workspace/editor-pane';
import { FileExplorer } from '@/components/workspace/file-explorer';
import { GitPanel } from '@/components/workspace/git-panel';
import { PreviewPanel } from '@/components/workspace/preview-panel';
import { TerminalPane } from '@/components/workspace/terminal-pane';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { toast } from '@/components/ui/toast';
import AppLayout from '@/layouts/app-layout';
import { api, errorMessage } from '@/lib/api';
import { cn } from '@/lib/utils';
import { useWorkspaceStore } from '@/stores/workspace-store';
import { type BreadcrumbItem, type SharedData } from '@/types';
import type { ProjectDetail, ProjectFile, TerminalSession, UserSummary, WorkspaceInfo } from '@/types/devspace';

interface WorkspaceProps {
    project: ProjectDetail;
    chats: Array<{ id: number; name?: string | null; type: string }>;
    files: ProjectFile[];
    members: UserSummary[];
    workspace: WorkspaceInfo;
    terminals: TerminalSession[];
    terminal_gateway_url: string;
    permissions: {
        terminal: boolean;
        edit_files: boolean;
        manage: boolean;
        deploy: boolean;
        manage_git: boolean;
    };
}

interface FileResponse {
    file: ProjectFile & { content?: string | null };
}

const RIGHT_TABS = [
    { id: 'collaborators' as const, label: 'Team', icon: Users },
    { id: 'git' as const, label: 'Git', icon: GitBranch },
    { id: 'preview' as const, label: 'Preview', icon: MonitorPlay },
];

export default function ProjectWorkspace({
    project,
    chats,
    files: initialFiles,
    members,
    workspace: initialWorkspace,
    terminals,
    terminal_gateway_url,
    permissions,
}: WorkspaceProps) {
    const page = usePage<SharedData>();
    const user = page.props.auth.user;

    const {
        files,
        tabs,
        activeFileId,
        terminalOpen,
        rightPanel,
        rightPanelOpen,
        setFiles,
        upsertFile,
        removeFile,
        openTab,
        closeTab,
        activateTab,
        markDirty,
        toggleTerminal,
        setRightPanel,
        toggleRightPanel,
    } = useWorkspaceStore();

    const [workspace, setWorkspace] = useState(initialWorkspace);
    const [contents, setContents] = useState<Record<number, string>>({});
    const [loadingFileId, setLoadingFileId] = useState<number | null>(null);
    const [collaborators, setCollaborators] = useState<CollaboratorState[]>([]);
    const [collabStatus, setCollabStatus] = useState<CollabStatus>('offline');
    const [terminalHeight, setTerminalHeight] = useState(240);
    const [startingWorkspace, setStartingWorkspace] = useState(false);
    const [startingPreview, setStartingPreview] = useState(false);
    const resizing = useRef(false);
    const autoOpened = useRef(false);

    const activeTab = tabs.find((tab) => tab.id === activeFileId) ?? null;
    const activeFile = files.find((file) => file.id === activeFileId) ?? null;
    const activeContent = activeFileId != null ? contents[activeFileId] : undefined;
    const dirty = activeTab?.dirty ?? false;

    const breadcrumbs: BreadcrumbItem[] = useMemo(
        () => [
            { title: 'Projects', href: '/projects' },
            { title: project.name, href: `/projects/${project.slug}` },
            { title: 'Workspace', href: `/projects/${project.slug}/workspace` },
        ],
        [project.name, project.slug],
    );

    const refreshFiles = useCallback(async () => {
        try {
            const response = await api.get<{ files: ProjectFile[] }>(`/api/projects/${project.id}/files`);
            setFiles(response.files);
        } catch (error) {
            toast({ title: 'Could not refresh files', description: errorMessage(error), variant: 'error' });
        }
    }, [project.id, setFiles]);

    const loadContent = useCallback(async (file: ProjectFile) => {
        if (file.is_directory) return;
        setLoadingFileId(file.id);
        try {
            const response = await api.get<FileResponse>(`/api/files/${file.id}`);
            setContents((current) => ({ ...current, [file.id]: response.file.content ?? '' }));
        } catch (error) {
            toast({ title: 'Could not open file', description: errorMessage(error), variant: 'error' });
        } finally {
            setLoadingFileId(null);
        }
    }, []);

    const openFile = useCallback(
        (file: ProjectFile) => {
            if (file.is_directory) return;
            openTab(file);
            if (contents[file.id] === undefined) void loadContent(file);
        },
        [contents, loadContent, openTab],
    );

    useEffect(() => {
        setFiles(initialFiles);
    }, [initialFiles, setFiles]);

    useEffect(() => {
        if (autoOpened.current || initialFiles.length === 0) return;
        const preferred = initialFiles.find((file) => file.path.toLowerCase() === 'readme.md') ?? initialFiles.find((file) => !file.is_directory);
        if (preferred) {
            autoOpened.current = true;
            openFile(preferred);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [initialFiles]);

    useEffect(() => {
        if (!activeFile || activeFile.is_directory) return;
        if (contents[activeFile.id] === undefined && loadingFileId !== activeFile.id) {
            void loadContent(activeFile);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeFileId]);

    useEcho<{ payload: { action: string; file: ProjectFile } }>(
        `project.${project.id}`,
        'file.updated',
        () => {
            void refreshFiles();
        },
        [project.id],
    );

    useEcho<{ payload: WorkspaceInfo }>(
        `project.${project.id}`,
        'workspace.status',
        (event) => setWorkspace((current) => ({ ...current, ...event.payload })),
        [project.id],
    );

    useEffect(() => {
        const onMouseMove = (event: MouseEvent) => {
            if (!resizing.current) return;
            const next = window.innerHeight - event.clientY - 64;
            setTerminalHeight(Math.min(560, Math.max(120, next)));
        };
        const onMouseUp = () => {
            resizing.current = false;
            document.body.style.cursor = '';
            document.body.style.userSelect = '';
        };

        window.addEventListener('mousemove', onMouseMove);
        window.addEventListener('mouseup', onMouseUp);
        return () => {
            window.removeEventListener('mousemove', onMouseMove);
            window.removeEventListener('mouseup', onMouseUp);
        };
    }, []);

    const createFile = async (path: string, isDirectory: boolean): Promise<boolean> => {
        try {
            const response = await api.post<FileResponse>(`/api/projects/${project.id}/files`, { path, is_directory: isDirectory, content: '' });
            upsertFile(response.file);
            if (!isDirectory) {
                setContents((current) => ({ ...current, [response.file.id]: '' }));
                openTab(response.file);
            }
            toast({ title: isDirectory ? 'Folder created' : 'File created', variant: 'success' });
            return true;
        } catch (error) {
            toast({ title: 'Could not create', description: errorMessage(error), variant: 'error' });
            return false;
        }
    };

    const renameFile = async (file: ProjectFile, path: string): Promise<boolean> => {
        try {
            const response = await api.patch<FileResponse>(`/api/files/${file.id}`, { path });
            upsertFile(response.file);
            toast({ title: 'Renamed', variant: 'success' });
            return true;
        } catch (error) {
            toast({ title: 'Could not rename', description: errorMessage(error), variant: 'error' });
            return false;
        }
    };

    const deleteFile = async (file: ProjectFile): Promise<boolean> => {
        try {
            await api.delete(`/api/files/${file.id}`);
            removeFile(file.id);
            toast({ title: 'Deleted', variant: 'success' });
            return true;
        } catch (error) {
            toast({ title: 'Could not delete', description: errorMessage(error), variant: 'error' });
            return false;
        }
    };

    const startWorkspace = async () => {
        setStartingWorkspace(true);
        try {
            const response = await api.post<{ workspace: WorkspaceInfo }>(`/api/projects/${project.id}/workspace/start`);
            setWorkspace((current) => ({ ...current, ...response.workspace }));
            toast({ title: 'Workspace started', variant: 'success' });
        } catch (error) {
            toast({ title: 'Could not start workspace', description: errorMessage(error), variant: 'error' });
        } finally {
            setStartingWorkspace(false);
        }
    };

    const runPreview = async () => {
        setRightPanel('preview');
        if (workspace.preview_url) return;
        setStartingPreview(true);
        try {
            await api.post(`/api/projects/${project.id}/preview/start`, {});
        } catch (error) {
            toast({ title: 'Preview failed to start', description: errorMessage(error), variant: 'error' });
        } finally {
            setStartingPreview(false);
        }
    };

    const onlineMembers = members.filter((member) => member.online).slice(0, 5);
    const workspaceRunning = workspace.status === 'running';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${project.name} · Workspace`} />
            <div className="flex h-[calc(100svh-5rem)] flex-col overflow-hidden border-t">
                <div className="bg-background flex flex-wrap items-center gap-2 border-b px-3 py-1.5">
                    <Link href={`/projects/${project.slug}`} className="flex items-center gap-2 text-sm font-semibold hover:underline">
                        <Code2 className="text-primary size-4" />
                        {project.name}
                    </Link>
                    <Badge variant="outline" className="capitalize">
                        {project.language ?? 'mixed'}
                    </Badge>
                    <span className="text-muted-foreground flex items-center gap-1 text-xs">
                        <span className={cn('size-2 rounded-full', workspaceRunning ? 'bg-emerald-500' : 'bg-amber-500')} />
                        {workspaceRunning ? 'Workspace running' : workspace.status}
                    </span>
                    {!workspaceRunning && permissions.manage && (
                        <Button size="sm" variant="outline" className="h-7 text-xs" onClick={startWorkspace} disabled={startingWorkspace}>
                            {startingWorkspace ? 'Starting…' : 'Start workspace'}
                        </Button>
                    )}

                    <div className="ml-auto flex items-center gap-1">
                        <div className="mr-2 flex items-center -space-x-2">
                            {onlineMembers.map((member) => (
                                <UserAvatar key={member.id} user={member} className="size-6 ring-2 ring-white dark:ring-slate-950" />
                            ))}
                        </div>
                        <Button size="sm" variant="outline" className="h-7 gap-1.5 text-xs" onClick={runPreview} disabled={startingPreview || !permissions.terminal}>
                            <Play className="size-3.5" /> {startingPreview ? 'Starting…' : 'Run'}
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            className="h-7 gap-1.5 text-xs"
                            onClick={() => setRightPanel('git')}
                            title="Source control"
                        >
                            <GitBranch className="size-3.5" /> Git
                        </Button>
                        <Button size="sm" variant="ghost" className="h-7 px-2" onClick={toggleTerminal} title={terminalOpen ? 'Hide terminal' : 'Show terminal'}>
                            {terminalOpen ? <PanelBottomClose className="size-4" /> : <PanelBottomOpen className="size-4" />}
                        </Button>
                        <Button size="sm" variant="ghost" className="h-7 px-2" onClick={toggleRightPanel} title={rightPanelOpen ? 'Hide panel' : 'Show panel'}>
                            {rightPanelOpen ? <PanelRightClose className="size-4" /> : <PanelRightOpen className="size-4" />}
                        </Button>
                    </div>
                </div>

                <div className="flex min-h-0 flex-1">
                    <aside className="hidden w-60 shrink-0 border-r lg:block">
                        <FileExplorer
                            files={files}
                            activePath={activeFile?.path}
                            canEdit={permissions.edit_files}
                            onOpen={openFile}
                            onCreate={createFile}
                            onRename={renameFile}
                            onDelete={deleteFile}
                            onRefresh={() => void refreshFiles()}
                        />
                    </aside>

                    <div className="flex min-w-0 flex-1 flex-col">
                        <div className="bg-muted/30 flex h-9 items-center gap-0.5 overflow-x-auto border-b px-1">
                            {tabs.length === 0 && <span className="text-muted-foreground px-2 text-[11px]">No open files</span>}
                            {tabs.map((tab) => (
                                <button
                                    key={tab.id}
                                    className={cn(
                                        'group flex h-8 items-center gap-1.5 rounded-t border-b-2 px-2.5 text-xs whitespace-nowrap',
                                        activeFileId === tab.id ? 'border-primary bg-background' : 'text-muted-foreground border-transparent hover:bg-muted',
                                    )}
                                    onClick={() => activateTab(tab.id)}
                                >
                                    <FileCode2 className="size-3.5" />
                                    {tab.name}
                                    {tab.dirty && <span className="size-1.5 rounded-full bg-amber-500" />}
                                    <span
                                        className="rounded p-0.5 opacity-0 group-hover:opacity-100"
                                        onClick={(event) => {
                                            event.stopPropagation();
                                            closeTab(tab.id);
                                        }}
                                    >
                                        <X className="size-3" />
                                    </span>
                                </button>
                            ))}
                            <span className="text-muted-foreground ml-auto flex shrink-0 items-center gap-1 pr-2 text-[10px]">
                                {collabStatus === 'connected' ? (
                                    <>
                                        <span className="size-1.5 rounded-full bg-emerald-500" /> live
                                    </>
                                ) : (
                                    <>
                                        <Save className="size-3" /> {dirty ? 'unsaved' : 'autosave'}
                                    </>
                                )}
                            </span>
                        </div>

                        <div className="min-h-0 flex-1">
                            {activeTab && activeFile ? (
                                activeContent !== undefined ? (
                                    <EditorPane
                                        key={activeFile.id}
                                        fileId={activeFile.id}
                                        path={activeFile.path}
                                        language={activeFile.language}
                                        content={activeContent}
                                        canEdit={permissions.edit_files}
                                        user={{ id: user.id, name: user.name, avatar_url: user.avatar_url ?? null }}
                                        onDirtyChange={(next) => markDirty(activeFile.id, next)}
                                        onSaved={(content) => {
                                            setContents((current) => ({ ...current, [activeFile.id]: content }));
                                            void refreshFiles();
                                        }}
                                        onCollaborators={setCollaborators}
                                        onCollabStatus={setCollabStatus}
                                    />
                                ) : (
                                    <div className="text-muted-foreground flex h-full items-center justify-center gap-2 text-xs">
                                        <Loader2 className="size-4 animate-spin" /> Loading {activeFile.name}…
                                    </div>
                                )
                            ) : (
                                <div className="flex h-full flex-col items-center justify-center gap-3 text-center">
                                    <LayoutPanelLeft className="text-muted-foreground size-10" />
                                    <div>
                                        <p className="text-sm font-medium">No file open</p>
                                        <p className="text-muted-foreground mt-1 max-w-sm text-xs">
                                            Pick a file from the explorer or create a new one. Changes sync live to everyone in this project.
                                        </p>
                                    </div>
                                    <div className="flex gap-2">
                                        <Link href={`/projects/${project.slug}`} className="text-primary text-xs hover:underline">
                                            Project overview
                                        </Link>
                                        {chats[0] && (
                                            <Link href={`/messages?chat=${chats[0].id}`} className="text-primary text-xs hover:underline">
                                                Team chat
                                            </Link>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>

                        {terminalOpen && (
                            <>
                                <div
                                    className="hover:bg-primary/40 h-1 shrink-0 cursor-row-resize bg-border"
                                    onMouseDown={() => {
                                        resizing.current = true;
                                        document.body.style.cursor = 'row-resize';
                                        document.body.style.userSelect = 'none';
                                    }}
                                />
                                <div style={{ height: terminalHeight }} className="shrink-0 overflow-hidden border-t">
                                    <TerminalPane projectId={project.id} initialSessions={terminals} gatewayUrl={terminal_gateway_url} canUse={permissions.terminal} />
                                </div>
                            </>
                        )}
                    </div>

                    {rightPanelOpen && (
                        <aside className="hidden w-80 shrink-0 flex-col border-l xl:flex">
                            <div className="flex h-9 shrink-0 items-center gap-1 border-b px-1">
                                {RIGHT_TABS.map((tab) => (
                                    <button
                                        key={tab.id}
                                        className={cn(
                                            'flex h-7 items-center gap-1 rounded px-2 text-[11px]',
                                            rightPanel === tab.id ? 'bg-muted font-medium' : 'text-muted-foreground hover:bg-muted/60',
                                        )}
                                        onClick={() => setRightPanel(tab.id)}
                                    >
                                        <tab.icon className="size-3.5" />
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                            <div className="min-h-0 flex-1">
                                {rightPanel === 'collaborators' && (
                                    <CollaboratorsPanel
                                        members={members}
                                        activeCollaborators={collaborators}
                                        currentUserId={user.id}
                                        activeFilePath={activeFile?.path ?? null}
                                    />
                                )}
                                {rightPanel === 'git' && <GitPanel projectId={project.id} canManage={permissions.manage_git} />}
                                {rightPanel === 'preview' && (
                                    <PreviewPanel projectId={project.id} initialPreviewUrl={workspace.preview_url} canUse={permissions.terminal} />
                                )}
                            </div>
                        </aside>
                    )}
                </div>

                <div className="bg-muted/40 text-muted-foreground flex h-6 shrink-0 items-center gap-4 border-t px-3 text-[10px]">
                    <span className="flex items-center gap-1">
                        <TerminalSquare className="size-3" /> {workspace.driver} · {workspace.runtime}
                    </span>
                    <span>{tabs.length} open</span>
                    <span className="ml-auto flex items-center gap-1">
                        <span className={cn('size-1.5 rounded-full', collabStatus === 'connected' ? 'bg-emerald-500' : 'bg-slate-400')} />
                        collaboration {collabStatus}
                    </span>
                </div>
            </div>
        </AppLayout>
    );
}
