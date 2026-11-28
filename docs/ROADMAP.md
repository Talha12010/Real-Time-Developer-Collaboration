# DevSpace – Implementation Roadmap

Work proceeds in phases. Each phase ends with tests, fixes and documentation.

| Phase | Scope | Status |
|---|---|---|
| 1 | Architecture, schema, API/WS contracts, container security plan | done (docs/) |
| 2 | Laravel foundation: auth, orgs/invitations, RBAC, projects, tasks, activity | done |
| 3 | React app shell, dashboard, projects, tasks (Kanban), settings | done |
| 4 | Collaborative editor: Monaco + Yjs/Hocuspocus + file tree/tabs/search | done |
| 5 | Workspace provisioning + terminal gateway + audit | done |
| 6 | Chat, presence, notifications, WebRTC meetings | done |
| 7 | Git integration (local git + GitHub API) | done |
| 8 | Preview proxy, deployments, rollback, domains | done |
| 9 | Test matrix, performance, security hardening, deployment docs | done |

## Phase 2 checklist

- [x] Migrations for all domain tables
- [x] Models, casts, relationships, factories
- [x] Enums + policies + gates
- [x] Auth/profile/avatar, email verification enforced
- [x] Organizations, invitations, member roles
- [x] Projects, members, milestones, sprints
- [x] Tasks (statuses, priorities, subtasks, comments, attachments, reorder)
- [x] Activity + audit logging
- [x] API endpoints + FormRequests + API Resources

## Phase 3 checklist

- [x] App shell/sidebar (Dashboard, Projects, Organizations, Messages, Meetings, Tasks,
  Notifications, Settings), light default + dark
- [x] Dashboard with real aggregates
- [x] Projects list/create/show
- [x] Kanban board with drag-and-drop
- [x] Organization management + invitations
- [x] Notification center

## Phase 4 checklist

- [x] Monaco editor, tabs, file explorer, create/rename/delete
- [x] Yjs provider + awareness cursors + collaborator list
- [x] Autosave + version history
- [x] Find/replace + search in files
- [x] Collab server with persistence hooks

## Phase 5 checklist

- [x] Workspace driver abstraction (local/docker) + provisioning job
- [x] Terminal gateway (node-pty, token auth, audit, resize, reconnect)
- [x] xterm.js multi-tab terminal UI
- [x] Resource limits, idle timeout, process list

## Phase 6 checklist

- [x] Chat (direct/project/org/meeting), replies, edits, reactions, attachments, receipts,
  typing, search, presence
- [x] Notification fan-out (in-app + email prefs)
- [x] WebRTC meetings with STUN/TURN config, signaling, screen share, chat

## Phase 7 checklist

- [x] Git panel (status/branches/commit/push/pull/log/diff)
- [x] GitHub connect + PR creation/merge via API

## Phase 8 checklist

- [x] Dev-server start/stop + authenticated preview proxy
- [x] Deployment jobs with real build logs, rollback
- [x] Domain management + DNS verification

## Phase 9 checklist

- [x] Feature test suite (auth, RBAC, tokens, traversal, deployments, chat, channels)
- [x] Lint/typecheck/build verification
- [x] Production deployment guide (Docker Compose, Nginx, Reverb, Hocuspocus, gateway)
