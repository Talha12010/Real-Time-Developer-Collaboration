# DevSpace – Architecture

DevSpace is a cloud-based, real-time collaboration platform for software teams. Developers work in
cloud workspaces, edit code together (CRDT), chat, meet over WebRTC, manage tasks, use an audited
cloud terminal, connect Git, and deploy previews — all from the browser.

## 1. System overview

```
                                ┌──────────────────────────────────────────┐
                                │                 Browser SPA              │
                                │ React 19 + TypeScript + Inertia + Zustand │
                                │ Monaco (Yjs) · xterm.js · WebRTC · Echo   │
                                └───────┬──────────────┬──────────────┬────┘
                                        │ HTTP           │ WS (Reverb)  │ WS (collab)
                                        ▼                ▼              ▼
┌────────────────────────────────────────────────┐  ┌───────────┐  ┌────────────────┐
│ Laravel application (PHP 8.4, Laravel 12)      │  │  Reverb   │  │ Hocuspocus     │
│  · Inertia pages + Sanctum API                 │  │  :8080    │  │ (services/     │
│  · Policies / FormRequests / Services           │  │  pub/sub  │  │  collab-server)│
│  · Events → broadcast (chat, presence, signals)│  └───────────┘  │  Yjs CRDT      │
│  · REST + signed tokens for gateway/collab      │                └───────┬────────┘
└───────┬───────────────────┬─────────────────────┘                        │ internal
        │                   │                                              │ HTTP + HMAC
        │ queue               │ signed terminal token                     ▼
        ▼                   ▼                                        Laravel internal
┌──────────────┐   ┌────────────────────────────┐                    /internal/collab/*
│ Queue worker │   │ Terminal gateway (Node)    │
│ (deploy,     │   │ services/terminal-gateway  │
│  provision)  │   │  · token verification      │
└──────────────┘   │  · PTY (node-pty)          │
                   │  · Docker exec driver      │
                   └────────────┬───────────────┘
                                │ docker exec (no host shell in prod)
                   ┌────────────▼───────────────┐
                   │ Isolated workspace container│
                   │ per project (CPU/RAM/disk   │
                   │ limits, no host mounts,     │
                   │ non-root, dropped caps)     │
                   └────────────────────────────┘
```

## 2. Application modules (Laravel)

```
app/
├── Enums/                     # OrganizationRole, ProjectRole, TaskStatus, ...
├── Events/                    # broadcast events (chat, presence, meetings, files, tasks)
├── Http/
│   ├── Controllers/
│   │   ├── Api/               # JSON API (Sanctum/session) – AJAX for live features
│   │   ├── Internal/          # service-to-service (gateway/collab), HMAC protected
│   │   └── Web/               # Inertia page controllers
│   ├── Middleware/            # EnsureOrganizationMember, EnsureWorkspaceAccess, ...
│   ├── Requests/              # FormRequest validation
│   └── Resources/             # API Resources
├── Jobs/                      # ProvisionWorkspace, RunDeployment, CloneRepository, ...
├── Listeners/                 # notification fan-out, audit, activity
├── Models/
├── Notifications/
├── Policies/
├── Services/
│   ├── Workspace/             # WorkspaceManager + drivers (Local, Docker, Cloud)
│   ├── Terminal/              # token issuance, session lifecycle, audit
│   ├── Collaboration/         # collab token signing
│   ├── Git/                   # GitService, GitHubApiClient
│   ├── Deployment/            # DeploymentService + drivers
│   └── ...
└── Support/                   # SignedToken (HMAC), helpers
```

Principles: thin controllers, FormRequests, service classes for business logic, policies for
authorization, events/listeners for fan-out, queued jobs for slow work, DB transactions for
multi-write operations, API Resources for stable JSON shapes.

## 3. Infrastructure adapters

**Workspaces** use `App\Services\Workspace\Contracts\WorkspaceDriver`:

| Driver | Use | Notes |
|---|---|---|
| `local` | development on a machine without Docker | real processes, dev-only, flagged in UI |
| `docker` | self-hosted/prod default | isolated container per project, limits enforced |
| `cloud` | AWS ECS/Cloud Run/ACI adapters | pluggable through the same contract |

Drivers must implement `provision()`, `start()`, `stop()`, `destroy()`, `exec()`, `status()`,
`limits()`. Deployment drivers follow the same pattern (`DeploymentDriver`).

Storage: `local` disk in dev, S3-compatible in production (`FILESYSTEM_DISK=s3`). No cloud
credentials are ever sent to the browser.

## 4. Real-time model

- **Reverb** carries chat, task/activity updates, notifications, presence and WebRTC signaling.
- **Hocuspocus** (Yjs) carries collaborative document updates. It authenticates with short-lived
  HMAC tokens minted by Laravel and persists documents through internal endpoints.
- **Terminal gateway** is a separate Node WS server; Laravel issues signed, short-lived tokens that
  encode user, workspace, terminal session and permissions. The gateway never talks to the DB.
- Channel authorization lives in `routes/channels.php` (project membership, chat participation,
  meeting participation, notification ownership).

## 5. Security boundaries

1. Browser → Laravel: session (Inertia) or Sanctum token; CSRF on stateful routes; rate limiting.
2. Browser → Reverb: private/presence channels authorized by Laravel channel callbacks.
3. Browser → Collab: HMAC token scoped to file + user + expiry; server re-checks through Laravel.
4. Browser → Terminal gateway: HMAC token scoped to workspace + terminal + user + expiry; audit
   events flow back to Laravel.
5. Gateway → workspace: Docker exec inside a non-privileged container; in production the gateway
   runs on a dedicated host/network with no access to the Laravel host filesystem.
6. Credentials (Git tokens, env secrets) are encrypted at rest with Laravel's encrypter and never
   serialized to the frontend (only masked values).

## 6. Local development (this repo)

- SQLite is used locally (no MySQL server required); migrations are MySQL-compatible and production
  config is MySQL. Cache/queue/session use the database locally, Redis in production.
- Reverb and Hocuspocus run as separate processes (`npm run` scripts / composer dev).
- Without Docker installed, workspaces run through the `local` driver (clearly flagged). Install
  Docker and set `WORKSPACE_DRIVER=docker` for isolation.

See `docs/DATABASE.md`, `docs/API.md`, `docs/WEBSOCKETS.md`, `docs/SECURITY.md`,
`docs/ROADMAP.md`.
