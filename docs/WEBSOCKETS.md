# DevSpace – Real-time Events (Laravel Reverb)

Broadcasting auth: `routes/channels.php`. Private/presence channels are authorized per user and
membership; all browser broadcasts are disabled (`Broadcast::routes` guarded by auth).

## Channels

| Channel | Type | Authorized for |
|---|---|---|
| `private-user.{userId}` | private | the user only (notifications) |
| `private-chat.{chatId}` | private | chat participants |
| `presence-project.{projectId}` | presence | project members (collaborator roster) |
| `private-project.{projectId}` | private | project members (tasks, files, activity, workspace) |
| `private-meeting.{meetingId}` | private | joined meeting participants |
| `presence-online` | presence | authenticated users (global online status) |

## Event payloads

All events carry `{ type, payload, actor: {id,name,avatar_url}, at }` metadata in addition to their
domain fields.

### Chat
- `MessageSent` → `private-chat.{id}` — `{ message, chat_id }`
- `MessageUpdated` — `{ message }` (edited body + edited_at)
- `MessageDeleted` — `{ message_id }`
- `ReactionToggled` — `{ message_id, emoji, user_id, action: added|removed }`
- `TypingIndicator` — `{ chat_id, user, typing }` (whisper-style, ephemeral)
- `ReadReceipt` — `{ chat_id, user_id, last_read_at }`

### Presence & editor
- `presence-project.{id}` join → whispers: `{ user_id, name, avatar_url, color, active_file_id }`
- `CollaboratorPresence` — `{ project_id, user_id, file_id, cursor, editing }`
- `FileUpdated` — `{ file_id, path, checksum, updated_by, version }` (summaries only; content
  stays in Yjs)

### Tasks & activity
- `TaskChanged` — `{ task_id, action: created|updated|moved|deleted, task }`
- `ActivityRecorded` — `{ activity }`
- `CommentAdded` — `{ task_id, comment }`

### Meetings (WebRTC signaling)
- `MeetingParticipantChanged` — `{ meeting_id, participant, action }`
- `MeetingSignal` — `{ meeting_id, from_user_id, to_user_id, signal: {type: offer|answer|ice-candidate, sdp?, candidate?} }`
- `MeetingEnded` — `{ meeting_id }`

### Workspace & deployment
- `WorkspaceStatusChanged` — `{ project_id, status, resources, preview_url }`
- `TerminalSessionChanged` — `{ workspace_id, session_id, status }`
- `DeploymentStatusChanged` — `{ deployment_id, status, url, log? }`

### Notifications
- `NotificationCreated` → `private-user.{id}` — `{ notification: { id, type, data, created_at } }`

## Terminal gateway protocol (separate WS server)

Endpoint: `ws://localhost:8090/terminal?token=<signed>`.

Client → server:
```json
{ "type": "input", "data": "ls -la\r" }
{ "type": "resize", "cols": 120, "rows": 32 }
{ "type": "signal", "signal": "SIGTERM" }
{ "type": "ping" }
```

Server → client:
```json
{ "type": "ready", "session_id": 42, "shell": "bash", "cwd": "/workspace" }
{ "type": "output", "data": "..." }
{ "type": "exit", "code": 0 }
{ "type": "error", "message": "..." }
{ "type": "pong" }
```

The gateway validates the HMAC token (user, workspace, terminal session, expiry), enforces an idle
timeout, records audit events to Laravel, and never exposes host credentials.

## Collaboration server (Hocuspocus / Yjs)

WS: `ws://localhost:1234` — document name `project:{projectId}:file:{fileId}`.

- `onAuthenticate`: verify Laravel-signed HMAC token (scope `collab`, file, user, expiry).
- `onLoadDocument`: `GET /internal/collab/files/{file}` → seed `Y.Doc` from persisted content.
- `onStoreDocument` (debounced): `POST /internal/collab/files/{file}` → Laravel persists content,
  writes workspace disk file, creates `file_versions`, broadcasts `FileUpdated`.
- Awareness: cursor/selection/name/color shared through Yjs awareness (no DB writes).

## Reliability

- Reverb reconnect uses Echo's exponential backoff and rejoins presence channels automatically.
- Chat/terminal UIs reconnect with exponential backoff and re-fetch missed messages on reconnect.
- Terminal sessions survive page reloads within the idle window (session token reissued by API).
- Yjs re-syncs the full document state on reconnection (CRDT convergence, no lost edits).
