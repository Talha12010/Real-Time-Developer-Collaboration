# DevSpace – HTTP API

Two surfaces share the same Laravel app:

- **Inertia pages** (`web` middleware): server-driven page loads/mutations for navigation and CRUD.
- **JSON API** (`/api`, `auth:sanctum` + stateful session): live widgets, editor, terminal tokens,
  chat, Kanban, meetings. API Responses use `App\Http\Resources\*` where the shape is reusable.

Auth: browser requests use the session cookie (Sanctum stateful). Tokens can be issued to CLI/mobile
via `POST /api/auth/token`. All stateful mutations require CSRF; rate limits: auth 6/min, API 120/min,
sensitive endpoints per-user throttles.

## Auth & profile

| Method | URI | Description |
|---|---|---|
| POST | `/register`, `/login`, `/forgot-password`, `/reset-password` | web auth (Inertia) |
| POST | `/api/auth/token` | issue Sanctum token (email, password, device_name) |
| DELETE | `/api/auth/token` | revoke current token |
| GET/PATCH | `/api/me` | profile, memberships, unread counts |
| POST | `/api/me/avatar` | upload avatar (image ≤ 2 MB) |
| PATCH | `/api/me/settings` | theme, notification prefs |
| GET | `/api/search?q=` | projects, tasks, files, messages (scoped) |

## Organizations

| Method | URI | Description |
|---|---|---|
| GET/POST | `/api/organizations` | list / create |
| GET/PATCH/DELETE | `/api/organizations/{org}` | show / update / delete (owner) |
| GET/POST | `/api/organizations/{org}/members` | list / invite (email, role) |
| PATCH/DELETE | `/api/organizations/{org}/members/{user}` | change role / remove |
| POST | `/api/invitations/{token}/accept` | accept invitation |
| POST | `/api/organizations/{org}/channels` | create organization channel chat |

Authorization: `OrganizationPolicy` (owner/admin/member).

## Projects

| Method | URI | Description |
|---|---|---|
| GET/POST | `/api/projects` | list (member-scoped) / create (auto-provisions workspace + chat + starter files) |
| GET/PATCH/DELETE | `/api/projects/{project}` | show / update / delete |
| GET/POST | `/api/projects/{project}/members` | list / add member |
| PATCH/DELETE | `/api/projects/{project}/members/{user}` | role / remove |
| GET | `/api/projects/{project}/activity` | recent activity feed |
| GET | `/api/projects/{project}/stats` | task + deployment + member stats |

## Cloud workspace & terminal

| Method | URI | Description |
|---|---|---|
| GET | `/api/projects/{project}/workspace` | status, resources, preview URL |
| POST | `/api/projects/{project}/workspace/provision` | (re)provision isolated workspace |
| POST | `/api/projects/{project}/workspace/start` \| `/stop` | lifecycle |
| GET | `/api/projects/{project}/workspace/resources` | CPU/RAM/disk samples |
| POST | `/api/projects/{project}/workspace/terminal` | open terminal session → signed gateway token |
| GET | `/api/projects/{project}/workspace/terminals` | active sessions |
| DELETE | `/api/terminals/{terminal}` | close session |
| GET | `/api/projects/{project}/workspace/processes` | running processes in workspace |
| GET/POST | `/api/projects/{project}/env` | list (masked) / upsert environment variables |
| DELETE | `/api/projects/{project}/env/{variable}` | delete variable |

Terminal connection: `ws://<gateway>/terminal?token=<signed>` — see `docs/SECURITY.md`.

## Files & collaboration

| Method | URI | Description |
|---|---|---|
| GET | `/api/projects/{project}/files` | file tree |
| GET | `/api/projects/{project}/files/{file}` | file content + version |
| POST | `/api/projects/{project}/files` | create file/folder |
| PATCH | `/api/projects/{project}/files/{file}` | rename / move |
| PUT | `/api/projects/{project}/files/{file}` | save content (writes workspace disk + version) |
| DELETE | `/api/projects/{project}/files/{file}` | delete |
| GET | `/api/projects/{project}/files/{file}/versions` | revision history |
| POST | `/api/projects/{project}/files/{file}/collab-token` | Yjs/Hocuspocus token + URL |

## Chat

| Method | URI | Description |
|---|---|---|
| GET | `/api/chats` | conversations with unread counts |
| POST | `/api/chats/direct` | start 1:1 chat with a user |
| GET | `/api/chats/{chat}/messages?before=` | paginated history |
| POST | `/api/chats/{chat}/messages` | send (body, parent_id, attachments) |
| PATCH/DELETE | `/api/messages/{message}` | edit / soft-delete |
| POST/DELETE | `/api/messages/{message}/reactions` | toggle reaction |
| POST | `/api/chats/{chat}/read` | read receipt |
| POST | `/api/chats/{chat}/typing` | typing indicator (broadcast) |
| GET | `/api/chats/{chat}/search?q=` | message search |

## Meetings

| Method | URI | Description |
|---|---|---|
| GET/POST | `/api/meetings` | list / schedule |
| GET | `/api/meetings/{meeting}` | details + participants + ICE config |
| POST | `/api/meetings/{meeting}/join` \| `/leave` | presence |
| POST | `/api/meetings/{meeting}/signal` | WebRTC offer/answer/ICE (rate-limited, participant-only) |
| PATCH | `/api/meetings/{meeting}` | update / end (host) |
| GET | `/api/meetings/{meeting}/chat` | meeting chat |

## Tasks

| Method | URI | Description |
|---|---|---|
| GET/POST | `/api/projects/{project}/tasks` | list (filters: status, assignee, sprint) / create |
| PATCH/DELETE | `/api/tasks/{task}` | update / delete |
| PATCH | `/api/projects/{project}/tasks/reorder` | Kanban drag/drop (status + positions) |
| GET/POST | `/api/tasks/{task}/comments` | comments |
| POST | `/api/tasks/{task}/attachments` | upload (≤ 10 MB, allow-list) |
| GET/POST | `/api/projects/{project}/sprints` | sprint list / create |
| GET/POST | `/api/projects/{project}/milestones` | milestone list / create |

## Git

| Method | URI | Description |
|---|---|---|
| GET/POST | `/api/projects/{project}/git` | repository info / connect remote (token encrypted) |
| POST | `/api/projects/{project}/git/clone` | clone into workspace |
| GET | `/api/projects/{project}/git/status` | branch, changes, ahead/behind |
| GET/POST | `/api/projects/{project}/git/branches` | list / create & checkout |
| POST | `/api/projects/{project}/git/commit` | stage all + commit |
| POST | `/api/projects/{project}/git/push` \| `/pull` | sync |
| GET | `/api/projects/{project}/git/log` | commit history |
| GET | `/api/projects/{project}/git/diff?path=` | unified diff |
| GET/POST | `/api/projects/{project}/git/pull-requests` | list / create (GitHub API) |
| POST | `/api/projects/{project}/git/pull-requests/{pr}/merge` | merge |

## Preview & deployments

| Method | URI | Description |
|---|---|---|
| POST | `/api/projects/{project}/preview/start` | start dev server in workspace (port from settings) |
| POST | `/api/projects/{project}/preview/stop` | stop server |
| GET | `/preview/{project}/{path?}` | authenticated reverse proxy to workspace port |
| GET/POST | `/api/projects/{project}/deployments` | list / deploy (queued job) |
| GET | `/api/deployments/{deployment}` | status + logs |
| POST | `/api/deployments/{deployment}/rollback` | roll back |
| GET/POST | `/api/projects/{project}/domains` | domains / add domain |
| POST | `/api/domains/{domain}/verify` | DNS verification |

## Notifications

| Method | URI | Description |
|---|---|---|
| GET | `/api/notifications` | latest + unread count |
| POST | `/api/notifications/{id}/read` | mark read |
| POST | `/api/notifications/read-all` | mark all read |
| PATCH | `/api/me/notification-preferences` | in-app/email toggles |

## Internal (service-to-service, HMAC `X-DevSpace-Signature`)

| Method | URI | Description |
|---|---|---|
| GET | `/internal/collab/files/{file}` | load Yjs document seed |
| POST | `/internal/collab/files/{file}` | persist CRDT state → file content/version + broadcast |
| GET | `/internal/collab/auth` | verify collab token (used by Hocuspocus) |
| POST | `/internal/terminal/audit` | audit events from terminal gateway |
| POST | `/internal/workspace/heartbeat` | resource samples from gateway |
