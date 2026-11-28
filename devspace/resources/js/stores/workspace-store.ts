import { create } from 'zustand';

import type { ProjectFile } from '@/types/devspace';

export interface OpenTab {
    id: number;
    path: string;
    name: string;
    language?: string | null;
    dirty: boolean;
}

export type RightPanel = 'collaborators' | 'git' | 'preview';

interface WorkspaceState {
    files: ProjectFile[];
    tabs: OpenTab[];
    activeFileId: number | null;
    terminalOpen: boolean;
    rightPanel: RightPanel;
    rightPanelOpen: boolean;
    setFiles: (files: ProjectFile[]) => void;
    upsertFile: (file: ProjectFile) => void;
    removeFile: (fileId: number) => void;
    openTab: (file: ProjectFile) => void;
    closeTab: (fileId: number) => void;
    activateTab: (fileId: number) => void;
    markDirty: (fileId: number, dirty: boolean) => void;
    toggleTerminal: () => void;
    setTerminalOpen: (open: boolean) => void;
    setRightPanel: (panel: RightPanel) => void;
    toggleRightPanel: () => void;
    reset: () => void;
}

export const useWorkspaceStore = create<WorkspaceState>((set) => ({
    files: [],
    tabs: [],
    activeFileId: null,
    terminalOpen: true,
    rightPanel: 'collaborators',
    rightPanelOpen: true,
    setFiles: (files) => set({ files }),
    upsertFile: (file) =>
        set((state) => {
            const exists = state.files.some((entry) => entry.id === file.id);
            return {
                files: exists ? state.files.map((entry) => (entry.id === file.id ? file : entry)) : [...state.files, file],
                tabs: state.tabs.map((tab) => (tab.id === file.id ? { ...tab, path: file.path, name: file.name, language: file.language } : tab)),
            };
        }),
    removeFile: (fileId) =>
        set((state) => {
            const tabs = state.tabs.filter((tab) => tab.id !== fileId);
            return {
                files: state.files.filter((file) => file.id !== fileId && !file.path.startsWith(`${state.files.find((f) => f.id === fileId)?.path ?? '__never__'}/`)),
                tabs,
                activeFileId: state.activeFileId === fileId ? (tabs[tabs.length - 1]?.id ?? null) : state.activeFileId,
            };
        }),
    openTab: (file) =>
        set((state) => {
            if (file.is_directory) return state;
            const exists = state.tabs.some((tab) => tab.id === file.id);
            return {
                tabs: exists ? state.tabs : [...state.tabs, { id: file.id, path: file.path, name: file.name, language: file.language, dirty: false }],
                activeFileId: file.id,
            };
        }),
    closeTab: (fileId) =>
        set((state) => {
            const index = state.tabs.findIndex((tab) => tab.id === fileId);
            const tabs = state.tabs.filter((tab) => tab.id !== fileId);
            let activeFileId = state.activeFileId;
            if (state.activeFileId === fileId) {
                activeFileId = tabs[Math.max(0, index - 1)]?.id ?? tabs[0]?.id ?? null;
            }
            return { tabs, activeFileId };
        }),
    activateTab: (fileId) => set({ activeFileId: fileId }),
    markDirty: (fileId, dirty) => set((state) => ({ tabs: state.tabs.map((tab) => (tab.id === fileId ? { ...tab, dirty } : tab)) })),
    toggleTerminal: () => set((state) => ({ terminalOpen: !state.terminalOpen })),
    setTerminalOpen: (open) => set({ terminalOpen: open }),
    setRightPanel: (panel) => set({ rightPanel: panel, rightPanelOpen: true }),
    toggleRightPanel: () => set((state) => ({ rightPanelOpen: !state.rightPanelOpen })),
    reset: () => set({ tabs: [], activeFileId: null }),
}));
