# DevSpace – Security & Container Isolation

## Authentication & authorization

- Session auth (Inertia) + Sanctum tokens for API clients; email verification required for app
  access; password reset with signed tokens; rate-limited auth endpoints.
- Roles: platform admin (`users.is_admin`), organization `owner|admin|member`, project
  `owner|admin|developer|viewer`. Every model access is policy-checked, including file paths,
  terminal sessions, deployments and Git operations.
- WebSocket channels authorize membership on subscribe (no public channels for data).
- Internal endpoints (`/internal/*`) require HMAC signatures + timestamp window and are network
  restricted in production (private subnet / mTLS at the proxy).

## Terminal execution (hard requirements)

1. **Never run terminal commands on the Laravel host.** The Laravel app only mints short-lived
   signed tokens and writes audit records.
2. Commands execute in the terminal gateway, and in production only through `docker exec` inside
   the project's isolated container.
3. Containers: non-root user, read-only root where possible, **no host bind mounts** (named volumes
   only), dropped Linux capabilities (`--cap-drop=ALL`), `no-new-privileges`, seccomp/AppArmor
   defaults, network egress policy per project.
4. Resource limits enforced by the driver: `--cpus`, `--memory`, `--memory-swap`, `--pids-limit`,
   disk quota (volume size), wall-clock idle timeout (`TERMINAL_IDLE_TIMEOUT`), per-user session cap,
   output backpressure.
5. Every terminal connection requires a signed token bound to `(user, workspace, terminal_session,
   expiry)`; tokens are single-purpose and expire in minutes. The gateway verifies signature and
   expiry, then checks scope against the requested workspace.
6. All terminal opens/closes/commands metadata are audited (`audit_logs`); command output is not
   stored unless an admin enables session recording.
7. The `local` workspace driver is development-only (no container isolation). The UI flags it, and
   production configuration refuses to boot with `WORKSPACE_DRIVER=local` when `APP_ENV=production`
   (checked by `AppServiceProvider`).

## Web security

- CSRF on all stateful routes; Inertia handles tokens automatically.
- XSS: React escaping, no `dangerouslySetInnerHTML` with user content; Monaco renders text only;
  CSP + security headers middleware (frame-ancestors for preview proxying is origin-scoped).
- Uploads: MIME sniffing (`fileinfo`), extension allow-list, size caps, stored outside `public/`,
  served through authorized controllers; images re-encoded where practical.
- SQL injection: Eloquent bindings only; no raw user input in `whereRaw`.
- Path traversal: normalized workspace paths, `..`/absolute/null-byte rejection, root confinement
  checks on every file operation (service-level).
- SSRF: preview proxy and Git URLs validated against schemes/hosts; private IP ranges blocked for
  Git clone unless explicitly allowed.
- Secrets: encrypted at rest (`encrypted` casts), masked in API responses, never broadcast, never
  logged. `APP_KEY` rotation documented for `git_repositories` / `environment_variables` re-encrypt.
- Rate limiting: auth (6/min), chat (60/min), terminal open (10/min), deployment (5/min), Git (20/min),
  search (30/min). Reverb and gateway enforce per-connection message-rate limits.
- Audit: logins, invitations, role changes, terminal opens, deployments, Git pushes, file deletes.
- HTTPS everywhere in production; secure, HttpOnly, SameSite=Lax session cookies; HSTS.

## Infrastructure

- MySQL + Redis on private networks, TLS, least-privilege DB users, automated encrypted backups.
- Queue workers run as a separate service; Horizon/monitoring in production.
- Terminal gateway and workspace hosts live in a dedicated security group with **no** route to the
  Laravel database; they only reach the Laravel internal API.
- Provider-independent adapters: AWS/Azure/GCP implementations plug into `WorkspaceDriver` and
  `DeploymentDriver` without changing application logic.
- Quotas: per-org workspace limits, CPU/RAM minutes, storage, deployment count; billing counters
  tracked in `workspace_resources` / deployment records and enforced before provisioning.

## Testing

`tests/Feature` covers authentication, authorization (viewer cannot write/deploy/terminal), file
path traversal, signed token expiry/tamper, terminal token scope, deployment queueing, Git
credential encryption, and channel authorization. `php artisan test` is the gate for every phase.
