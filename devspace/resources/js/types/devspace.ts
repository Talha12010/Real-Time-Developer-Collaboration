export type Role = 'owner' | 'admin' | 'maintainer' | 'member' | 'viewer';

export interface UserSummary {
    id: number;
    name: string;
    username?: string | null;
    email?: string;
    avatar_url?: string | null;
    online?: boolean;
    last_seen_at?: string | null;
    role?: Role | null;
}

export interface OrganizationSummary {
    id: number;
    name: string;
    slug?: string;
    description?: string | null;
    logo_url?: string | null;
    role?: string | null;
    members_count?: number;
    projects_count?: number;
}

export interface ProjectSummary {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    language?: string | null;
    framework?: string | null;
    status?: string | null;
    organization?: { id: number; name: string; slug?: string } | null;
    owner?: UserSummary | null;
    role?: Role | null;
    progress?: number;
    members_count?: number;
    tasks_count?: number | null;
    deployments_count?: number | null;
    workspace_status?: string | null;
    updated_at?: string | null;
}

export interface ProjectDetail extends ProjectSummary {
    repository_url?: string | null;
    default_branch?: string | null;
    settings?: Record<string, unknown> | null;
    stats?: Record<string, number>;
}

export interface ProjectMember extends UserSummary {
    role: Role;
}

export interface Task {
    id: number;
    project_id: number;
    title: string;
    description?: string | null;
    status: string;
    priority: string;
    type?: string;
    position?: number;
    assignee?: UserSummary | null;
    assignee_id?: number | null;
    reporter?: UserSummary | null;
    due_date?: string | null;
    estimate?: number | null;
    labels?: string[] | null;
    comments_count?: number;
    attachments_count?: number;
    overdue?: boolean;
    created_at?: string;
    updated_at?: string;
}

export interface TaskComment {
    id: number;
    body: string;
    user?: UserSummary | null;
    created_at?: string;
    updated_at?: string;
}

export interface Sprint {
    id: number;
    name: string;
    goal?: string | null;
    status: string;
    starts_at?: string | null;
    ends_at?: string | null;
    tasks_count?: number;
}

export interface Milestone {
    id: number;
    name: string;
    description?: string | null;
    due_date?: string | null;
    status?: string;
    tasks_count?: number;
}

export interface ChatSummary {
    id: number;
    name?: string | null;
    type: string;
    project_id?: number | null;
    organization_id?: number | null;
    meeting_id?: number | null;
    participants?: UserSummary[];
    latest_message?: { id: number; body?: string | null; user_name?: string | null; created_at?: string } | null;
    last_message?: ChatMessage | null;
    unread_count?: number;
    messages_count?: number;
    updated_at?: string;
}

export interface ChatMessage {
    id: number;
    chat_id: number;
    body: string;
    type?: string;
    user?: UserSummary | null;
    user_id?: number;
    attachments?: Array<{ id: number; name: string; url: string; mime_type?: string; size?: number }>;
    reactions?: Array<{ emoji: string; count: number; users?: number[]; reacted?: boolean }>;
    reply_to?: ChatMessage | null;
    parent_id?: number | null;
    parent?: { id: number; body?: string | null; user_name?: string | null } | null;
    deleted?: boolean;
    edited_at?: string | null;
    created_at?: string;
}

export interface Meeting {
    id: number;
    title: string;
    description?: string | null;
    project_id?: number | null;
    host?: UserSummary | null;
    host_id?: number;
    status: string;
    starts_at?: string | null;
    ended_at?: string | null;
    room?: string;
    participants?: UserSummary[];
    created_at?: string;
}

export interface NotificationItem {
    id: string;
    type: string;
    data: {
        title?: string;
        message?: string;
        url?: string;
        [key: string]: unknown;
    };
    read_at?: string | null;
    created_at?: string;
}

export interface WorkspaceInfo {
    id: number;
    project_id: number;
    status: string;
    driver: string;
    preview_url?: string | null;
    preview_port?: number | null;
    runtime?: string | null;
    image?: string | null;
    started_at?: string | null;
    last_activity_at?: string | null;
    resources?: Record<string, unknown> | null;
}

export interface TerminalSession {
    id: number;
    workspace_id: number;
    user_id?: number;
    name?: string;
    label?: string;
    shell?: string;
    cwd?: string;
    cols?: number;
    rows?: number;
    status: string;
    user?: UserSummary | null;
    created_at?: string;
    last_activity_at?: string | null;
}

export interface ProjectFile {
    id: number;
    project_id: number;
    path: string;
    name: string;
    extension?: string | null;
    language?: string;
    is_directory: boolean;
    size?: number;
    content?: string | null;
    updated_at?: string | null;
}

export interface Deployment {
    id: number;
    project_id: number;
    environment: string;
    status: string;
    url?: string | null;
    commit_sha?: string | null;
    user?: UserSummary | null;
    logs?: string | null;
    created_at?: string;
    finished_at?: string | null;
}

export interface GitStatus {
    connected: boolean;
    branch?: string | null;
    ahead?: number;
    behind?: number;
    changes?: Array<{ path: string; status: string }>;
    commits?: Array<{ hash: string; message: string; author?: string; date?: string }>;
}

export interface EnvironmentVariable {
    id: number;
    key: string;
    value?: string;
    masked?: boolean;
    environment?: string;
    updated_at?: string;
}

export interface Domain {
    id: number;
    domain: string;
    status: string;
    verified_at?: string | null;
}

export interface ActivityItem {
    id: number;
    action: string;
    description: string;
    user?: UserSummary | null;
    created_at?: string;
    meta?: Record<string, unknown>;
}

export interface Invitation {
    id: number;
    email: string;
    role: string;
    organization?: OrganizationSummary | null;
    project?: ProjectSummary | null;
    inviter?: UserSummary | null;
    expires_at?: string;
}
