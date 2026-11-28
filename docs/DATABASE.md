# DevSpace – Database Schema (MySQL)

All tables use InnoDB, `utf8mb4`, foreign keys with explicit on-delete behavior, and indexes on
every FK/lookup column. Locally SQLite is used for development; types are MySQL-compatible.

## Identity & organizations

**users** – `id`, `name`, `username` (unique, nullable), `email` (unique), `email_verified_at`,
`password`, `avatar_path`, `headline`, `timezone`, `is_admin` (bool), `settings` (json),
`current_organization_id` (FK orgs, null), `last_seen_at`, `remember_token`, timestamps.

**organizations** – `id`, `name`, `slug` (unique), `owner_id` → users, `description`,
`avatar_path`, `settings` json, timestamps, soft deletes.

**organization_members** – `id`, `organization_id` → orgs (cascade), `user_id` → users (cascade),
`role` (`owner|admin|member`), `joined_at`, timestamps. Unique `(organization_id, user_id)`.

**organization_invitations** – `id`, `organization_id`, `email`, `role`, `token` (unique),
`invited_by` → users, `expires_at`, `accepted_at`, timestamps.

## Projects & planning

**projects** – `id`, `organization_id` (null for personal), `owner_id`, `name`, `slug`,
`description`, `repository_url`, `language`, `framework`, `default_branch`, `status`
(`active|archived`), `settings` json, `active_deployment_id` (null), timestamps, soft deletes.
Unique `(organization_id, slug)`.

**project_members** – `id`, `project_id`, `user_id`, `role` (`owner|admin|developer|viewer`),
timestamps. Unique `(project_id, user_id)`.

**milestones** – `id`, `project_id`, `name`, `description`, `due_date`, `status`
(`open|completed`), timestamps.

**sprints** – `id`, `project_id`, `name`, `goal`, `starts_at`, `ends_at`, `status`
(`planned|active|completed`), timestamps.

**tasks** – `id`, `project_id`, `parent_id` (self, subtasks), `sprint_id`, `milestone_id`, `title`,
`description`, `status` (`backlog|todo|in_progress|in_review|completed`), `priority`
(`low|medium|high|urgent`), `position` int, `assignee_id`, `reporter_id`, `due_date`,
`completed_at`, `estimated_hours` decimal(6,2), timestamps, soft deletes.
Indexes: `(project_id, status, position)`, `assignee_id`, `due_date`.

**task_comments** – `id`, `task_id`, `user_id`, `body` text, timestamps, soft deletes.

**task_attachments** – `id`, `task_id`, `user_id`, `path`, `original_name`, `mime_type`, `size`,
timestamps.

**activity_logs** – `id`, `organization_id`, `project_id`, `user_id`, `subject_type`,
`subject_id`, `action`, `meta` json, created_at. Index `(project_id, created_at)`, morphs index.

## Cloud workspaces & editor

**workspaces** – `id`, `project_id` unique, `name`, `driver` (`local|docker|cloud`), `image`,
`runtime`, `status` (`provisioning|running|stopped|error`), `container_id`, `root_path`,
`resources` json, `port`, `preview_url`, `last_activity_at`, timestamps.

**workspace_sessions** – `id`, `workspace_id`, `user_id`, `token` (unique), `ip_address`,
`user_agent`, `started_at`, `ended_at`, `last_seen_at`, `meta` json.

**workspace_resources** – `id`, `workspace_id`, `cpu_percent`, `memory_mb`, `disk_mb`,
`pids`, `recorded_at`. Index `(workspace_id, recorded_at)`.

**terminal_sessions** – `id`, `workspace_id`, `user_id`, `label`, `shell`, `cwd`,
`status` (`active|closed`), `pid`, `cols`, `rows`, `started_at`, `ended_at`,
`last_activity_at`, timestamps.

**files** – `id`, `project_id`, `path`, `name`, `extension`, `language`, `content` longText,
`is_directory` bool, `size`, `checksum`, `created_by`, `updated_by`, timestamps, soft deletes.
Unique `(project_id, path)`.

**file_versions** – `id`, `file_id`, `content` longText, `checksum`, `created_by`, `created_at`.
Index `(file_id, created_at)`.

**environment_variables** – `id`, `project_id`, `key`, `value` (encrypted text), `is_secret` bool,
`created_by`, timestamps. Unique `(project_id, key)`.

## Chat

**chats** – `id`, `type` (`direct|project|organization|meeting`), `project_id`, `organization_id`,
`meeting_id`, `name`, `created_by`, timestamps.

**chat_participants** – `id`, `chat_id`, `user_id`, `last_read_at`, `joined_at`, timestamps.
Unique `(chat_id, user_id)`.

**chat_messages** – `id`, `chat_id`, `user_id`, `parent_id` (reply-to, self), `body` text,
`edited_at`, `deleted_at`, timestamps. Index `(chat_id, created_at)`.

**message_attachments** – `id`, `chat_message_id`, `user_id`, `path`, `original_name`,
`mime_type`, `size`, timestamps.

**message_reactions** – `id`, `chat_message_id`, `user_id`, `emoji`, timestamps.
Unique `(chat_message_id, user_id, emoji)`.

## Meetings

**meetings** – `id`, `project_id`, `organization_id`, `host_id`, `title`, `description`,
`room_code` (unique), `type` (`audio|video`), `status` (`scheduled|live|ended`),
`scheduled_at`, `started_at`, `ended_at`, `settings` json, timestamps.

**meeting_participants** – `id`, `meeting_id`, `user_id`, `role` (`host|participant`),
`status` (`invited|joined|left`), `audio_enabled`, `video_enabled`, `joined_at`, `left_at`,
timestamps. Unique `(meeting_id, user_id)`.

## Git

**git_repositories** – `id`, `project_id` unique, `provider` (`github|gitlab|bitbucket|custom`),
`remote_url`, `default_branch`, `access_token` (encrypted), `webhook_secret` (encrypted),
`connected_by`, `status`, `last_synced_at`, timestamps.

**git_commits** – `id`, `git_repository_id`, `sha`, `branch`, `author_name`, `author_email`,
`message`, `committed_at`, `files_changed`, `additions`, `deletions`, timestamps.
Unique `(git_repository_id, sha)`.

**git_pull_requests** – `id`, `git_repository_id`, `project_id`, `number`, `title`, `description`,
`source_branch`, `target_branch`, `author_id`, `status` (`open|merged|closed`), `merged_by`,
`merged_at`, `meta` json, timestamps. Unique `(git_repository_id, number)`.

## Deployments & previews

**deployments** – `id`, `project_id`, `user_id`, `environment` (`preview|staging|production`),
`status` (`queued|building|deploying|live|failed|rolled_back`), `commit_sha`, `url`,
`build_command`, `started_at`, `finished_at`, `duration_ms`, `rollback_of`, `meta` json,
timestamps.

**deployment_logs** – `id`, `deployment_id`, `level` (`info|warning|error`), `message` text,
created_at. Index `(deployment_id, id)`.

**project_domains** – `id`, `project_id`, `deployment_id`, `domain` (unique),
`ssl_status` (`pending|issued|failed`), `verified_at`, `meta` json, timestamps.

## Notifications & audit

**notifications** – Laravel database notifications (uuid, type, notifiable morphs, data json,
read_at, timestamps). Index `(notifiable_type, notifiable_id, read_at)`.

**audit_logs** – `id`, `user_id`, `organization_id`, `project_id`, `action`,
`auditable_type`, `auditable_id`, `ip_address`, `user_agent`, `meta` json, created_at.
Indexes on `(user_id, created_at)`, `(project_id, created_at)`, morphs.

## Integrity rules

- Deleting an organization cascades members/invitations; projects are retained only if explicitly
  transferred first (soft-delete strategy at the service layer).
- Deleting a project cascades members, tasks, files, chats, meetings, deployments, git data, and
  asks the workspace driver to destroy the container.
- `files.path` is unique per project; paths are normalized and validated (no `..`, no absolute
  paths, length ≤ 512).
- Sensitive columns (`git_repositories.access_token`, `webhook_secret`,
  `environment_variables.value`) use Laravel `encrypted` casts (AES-256 via `APP_KEY`).
