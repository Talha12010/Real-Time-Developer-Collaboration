# DevSpace

DevSpace is a cloud-based real-time developer collaboration platform for distributed software teams. It combines collaborative editing, isolated cloud workspaces, an interactive browser terminal, chat, video meetings, project management, Git workflows, and application deployments in one workspace.

## Features

- Monaco editor with Yjs/Hocuspocus collaborative editing and live awareness
- Project file explorer, tabs, search, autosave, and file version history
- Docker-isolated workspaces with configurable resources
- Multi-tab browser terminal powered by xterm.js and a separate terminal gateway
- Direct, project, organization, and meeting chat
- WebRTC audio/video meetings with signaling and screen sharing
- Organizations, invitations, RBAC, projects, tasks, subtasks, Kanban, sprints, and milestones
- Git status and workflows, including local Git and GitHub API integration
- Preview servers, deployments, rollback, and custom domains
- Reverb WebSockets, queues, Redis, auditing, and notifications

## Technology stack

- **Backend:** Laravel 12, PHP 8.2+, Sanctum, Reverb, Redis, MySQL
- **Frontend:** React 19, TypeScript, Inertia.js, Tailwind CSS, Zustand
- **Collaboration:** Monaco Editor, Yjs, Hocuspocus
- **Terminal:** xterm.js, Node.js, node-pty, Docker
- **Infrastructure:** Docker Compose, Nginx, MySQL, Redis
- **Meetings:** WebRTC with STUN/TURN

## Repository layout

```text
.
├── devspace/                 # Laravel application and React frontend
├── services/
│   ├── collab-server/        # Yjs/Hocuspocus collaboration service
│   └── terminal-gateway/     # Secured WebSocket terminal gateway
├── docs/                     # Architecture, database, API, security, and deployment docs
└── Prompt.txt                # Original project specification
```

## Prerequisites

- PHP 8.2 or newer
- Composer
- Node.js 20 or newer
- SQLite for local development
- Docker and Docker Compose for isolated workspaces and production

## Local development

```powershell
cd devspace
Copy-Item .env.example .env
composer install
php artisan key:generate
php artisan migrate
npm install
composer run dev
```

Open `http://localhost:8000` when Laravel's development server starts.

The `composer run dev` command starts the Laravel server, queue listener, log viewer, and Vite development server.

For Docker-isolated workspaces, install Docker and set:

```dotenv
WORKSPACE_DRIVER=docker
```

The `local` workspace driver is intended only for development and does not provide container isolation.

## Production deployment

1. Copy `devspace/.env.production.example` to `devspace/.env`.
2. Replace all placeholder secrets.
3. Set `APP_URL`, database credentials, Redis credentials, storage settings, and WebRTC TURN settings.
4. Build and start the production stack:

```sh
cd devspace
docker compose -f docker-compose.production.yml build
docker compose -f docker-compose.production.yml up -d
docker compose -f docker-compose.production.yml exec app php artisan migrate --force
```

See [Deployment](docs/DEPLOYMENT.md) for reverse proxy, TLS, WebSocket, backup, and operations guidance.

## Configuration

Key environment variables include:

| Variable | Purpose |
|---|---|
| `APP_URL` | Public application origin |
| `DB_CONNECTION` / `DB_HOST` | Database configuration |
| `REDIS_HOST` / `REDIS_PASSWORD` | Redis configuration |
| `BROADCAST_CONNECTION` | Laravel broadcast/Reverb configuration |
| `WORKSPACE_DRIVER` | `local`, `docker`, or cloud workspace adapter |
| `INTERNAL_API_SECRET` | HMAC authentication for internal services |
| `COLLAB_SHARED_SECRET` | Hocuspocus/Laravel collaboration authentication |
| `TERMINAL_GATEWAY_SECRET` | Terminal gateway authentication |
| `FILESYSTEM_DISK` | `local` or S3-compatible storage |

Never commit `.env` files or real credentials.

## Testing and quality checks

```powershell
cd devspace
php artisan test
npm run build
npm run lint
npm run format:check
```

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Database schema](docs/DATABASE.md)
- [API](docs/API.md)
- [WebSockets](docs/WEBSOCKETS.md)
- [Security and container isolation](docs/SECURITY.md)
- [Deployment](docs/DEPLOYMENT.md)
- [Implementation roadmap](docs/ROADMAP.md)

## Security

Terminal commands must execute inside isolated project containers and never directly on the Laravel host. Browser access is authenticated and authorized by Laravel, while short-lived signed tokens scope terminal and collaborative sessions. Production uses resource limits, Docker socket isolation, private networks, audit logging, encrypted secrets, and least-privilege policies.

Refer to [Security](docs/SECURITY.md) before deploying or enabling terminal workspaces.

## License

MIT. See `devspace/composer.json` for package metadata; add a separate LICENSE file if distributing the complete project.
