import { ChevronDown, ChevronRight, FileCode2, FilePlus2, Folder, FolderOpen, FolderPlus, Pencil, RefreshCw, Search, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { ProjectFile } from '@/types/devspace';

interface TreeNode {
    name: string;
    path: string;
    file: ProjectFile | null;
    children: TreeNode[];
}

function buildTree(files: ProjectFile[]): TreeNode[] {
    const root: TreeNode = { name: '', path: '', file: null, children: [] };
    const index = new Map<string, TreeNode>([['', root]]);

    const ensureDir = (path: string): TreeNode => {
        const existing = index.get(path);
        if (existing) return existing;

        const segments = path.split('/');
        const name = segments[segments.length - 1];
        const parentPath = segments.slice(0, -1).join('/');
        const parent = ensureDir(parentPath);
        const node: TreeNode = { name, path, file: null, children: [] };
        parent.children.push(node);
        index.set(path, node);
        return node;
    };

    files.forEach((file) => {
        const segments = file.path.split('/');
        const parentPath = segments.slice(0, -1).join('/');
        const parent = ensureDir(parentPath);
        parent.children.push({ name: file.name, path: file.path, file, children: [] });
    });

    const sort = (nodes: TreeNode[]): void => {
        nodes.sort((a, b) => {
            const aDir = a.file === null;
            const bDir = b.file === null;
            if (aDir !== bDir) return aDir ? -1 : 1;
            return a.name.localeCompare(b.name);
        });
        nodes.forEach((node) => sort(node.children));
    };

    sort(root.children);
    return root.children;
}

function fileIcon(name: string) {
    const extension = name.split('.').pop()?.toLowerCase();
    if (['tsx', 'ts', 'jsx', 'js', 'php', 'py', 'java', 'cs', 'html', 'css', 'json', 'md', 'sql', 'yml', 'yaml'].includes(extension ?? '')) {
        return FileCode2;
    }
    return FileCode2;
}

interface FileExplorerProps {
    files: ProjectFile[];
    activePath?: string | null;
    canEdit: boolean;
    onOpen: (file: ProjectFile) => void;
    onCreate: (path: string, isDirectory: boolean) => Promise<boolean>;
    onRename: (file: ProjectFile, path: string) => Promise<boolean>;
    onDelete: (file: ProjectFile) => Promise<boolean>;
    onRefresh: () => void;
}

export function FileExplorer({ files, activePath, canEdit, onOpen, onCreate, onRename, onDelete, onRefresh }: FileExplorerProps) {
    const tree = useMemo(() => buildTree(files), [files]);
    const [collapsed, setCollapsed] = useState<Set<string>>(new Set());
    const [query, setQuery] = useState('');
    const [createOpen, setCreateOpen] = useState(false);
    const [createDirectory, setCreateDirectory] = useState(false);
    const [createPath, setCreatePath] = useState('');
    const [renameTarget, setRenameTarget] = useState<ProjectFile | null>(null);
    const [renamePath, setRenamePath] = useState('');
    const [deleteTarget, setDeleteTarget] = useState<ProjectFile | null>(null);
    const [busy, setBusy] = useState(false);

    const filtered = useMemo(() => {
        if (!query.trim()) return null;
        const needle = query.toLowerCase();
        return files.filter((file) => file.path.toLowerCase().includes(needle));
    }, [files, query]);

    const toggle = (path: string) => {
        setCollapsed((current) => {
            const next = new Set(current);
            if (next.has(path)) next.delete(path);
            else next.add(path);
            return next;
        });
    };

    const submitCreate = async () => {
        if (!createPath.trim()) return;
        setBusy(true);
        const ok = await onCreate(createPath.trim(), createDirectory);
        setBusy(false);
        if (ok) {
            setCreateOpen(false);
            setCreatePath('');
        }
    };

    const submitRename = async () => {
        if (!renameTarget || !renamePath.trim()) return;
        setBusy(true);
        const ok = await onRename(renameTarget, renamePath.trim());
        setBusy(false);
        if (ok) {
            setRenameTarget(null);
            setRenamePath('');
        }
    };

    const submitDelete = async () => {
        if (!deleteTarget) return;
        setBusy(true);
        const ok = await onDelete(deleteTarget);
        setBusy(false);
        if (ok) setDeleteTarget(null);
    };

    const renderNode = (node: TreeNode, depth: number): React.ReactNode => {
        const file = node.file;
        const isDirectory = file === null;
        const isCollapsed = collapsed.has(node.path);
        const Icon = isDirectory ? (isCollapsed ? Folder : FolderOpen) : fileIcon(node.name);

        return (
            <div key={node.path}>
                <div
                    className={cn(
                        'group flex cursor-pointer items-center gap-1.5 rounded px-2 py-1 text-xs',
                        activePath === node.path ? 'bg-primary/10 text-primary' : 'hover:bg-muted',
                    )}
                    style={{ paddingLeft: `${depth * 12 + 8}px` }}
                    onClick={() => {
                        if (isDirectory) toggle(node.path);
                        else if (file) onOpen(file);
                    }}
                >
                    {isDirectory ? (
                        isCollapsed ? (
                            <ChevronRight className="text-muted-foreground size-3.5 shrink-0" />
                        ) : (
                            <ChevronDown className="text-muted-foreground size-3.5 shrink-0" />
                        )
                    ) : (
                        <span className="w-3.5 shrink-0" />
                    )}
                    <Icon className={cn('size-3.5 shrink-0', isDirectory ? 'text-amber-500' : 'text-muted-foreground')} />
                    <span className="truncate">{node.name}</span>
                    {file && canEdit && (
                        <span className="ml-auto hidden items-center gap-0.5 group-hover:flex">
                            <button
                                className="hover:bg-accent rounded p-0.5"
                                title="Rename"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    setRenameTarget(file);
                                    setRenamePath(file.path);
                                }}
                            >
                                <Pencil className="size-3" />
                            </button>
                            <button
                                className="hover:bg-destructive/10 text-destructive rounded p-0.5"
                                title="Delete"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    setDeleteTarget(file);
                                }}
                            >
                                <Trash2 className="size-3" />
                            </button>
                        </span>
                    )}
                </div>
                {isDirectory && !isCollapsed && node.children.map((child) => renderNode(child, depth + 1))}
            </div>
        );
    };

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center justify-between border-b px-3 py-2">
                <span className="text-xs font-semibold tracking-wide uppercase">Explorer</span>
                <div className="flex items-center gap-0.5">
                    {canEdit && (
                        <>
                            <button
                                className="hover:bg-accent rounded p-1"
                                title="New file"
                                onClick={() => {
                                    setCreateDirectory(false);
                                    setCreatePath('');
                                    setCreateOpen(true);
                                }}
                            >
                                <FilePlus2 className="size-3.5" />
                            </button>
                            <button
                                className="hover:bg-accent rounded p-1"
                                title="New folder"
                                onClick={() => {
                                    setCreateDirectory(true);
                                    setCreatePath('');
                                    setCreateOpen(true);
                                }}
                            >
                                <FolderPlus className="size-3.5" />
                            </button>
                        </>
                    )}
                    <button className="hover:bg-accent rounded p-1" title="Refresh" onClick={onRefresh}>
                        <RefreshCw className="size-3.5" />
                    </button>
                </div>
            </div>

            <div className="border-b p-2">
                <div className="relative">
                    <Search className="text-muted-foreground absolute top-2 left-2 size-3.5" />
                    <Input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search files" className="h-8 pl-7 text-xs" />
                </div>
            </div>

            <div className="flex-1 overflow-auto py-1">
                {filtered ? (
                    filtered.length === 0 ? (
                        <p className="text-muted-foreground px-3 py-4 text-xs">No matching files.</p>
                    ) : (
                        filtered.map((file) => (
                            <div
                                key={file.id}
                                className={cn(
                                    'flex cursor-pointer items-center gap-2 rounded px-3 py-1 text-xs',
                                    activePath === file.path ? 'bg-primary/10 text-primary' : 'hover:bg-muted',
                                )}
                                onClick={() => onOpen(file)}
                            >
                                <FileCode2 className="text-muted-foreground size-3.5" />
                                <span className="truncate">{file.path}</span>
                            </div>
                        ))
                    )
                ) : tree.length === 0 ? (
                    <p className="text-muted-foreground px-3 py-4 text-xs">No files yet. Create one to get started.</p>
                ) : (
                    tree.map((node) => renderNode(node, 0))
                )}
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{createDirectory ? 'New folder' : 'New file'}</DialogTitle>
                        <DialogDescription>Paths are relative to the project root.</DialogDescription>
                    </DialogHeader>
                    <Input
                        autoFocus
                        value={createPath}
                        onChange={(event) => setCreatePath(event.target.value)}
                        placeholder={createDirectory ? 'src/components' : 'src/components/button.tsx'}
                        onKeyDown={(event) => event.key === 'Enter' && submitCreate()}
                    />
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCreateOpen(false)}>
                            Cancel
                        </Button>
                        <Button onClick={submitCreate} disabled={busy || !createPath.trim()}>
                            {busy ? 'Creating…' : 'Create'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={renameTarget !== null} onOpenChange={(open) => !open && setRenameTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Rename</DialogTitle>
                        <DialogDescription>Update the file path. Folders are moved recursively.</DialogDescription>
                    </DialogHeader>
                    <Input autoFocus value={renamePath} onChange={(event) => setRenamePath(event.target.value)} onKeyDown={(event) => event.key === 'Enter' && submitRename()} />
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setRenameTarget(null)}>
                            Cancel
                        </Button>
                        <Button onClick={submitRename} disabled={busy || !renamePath.trim()}>
                            {busy ? 'Renaming…' : 'Rename'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete {deleteTarget?.name}?</DialogTitle>
                        <DialogDescription>This removes the file from the database and the cloud workspace. This action cannot be undone.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeleteTarget(null)}>
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={submitDelete} disabled={busy}>
                            {busy ? 'Deleting…' : 'Delete'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
