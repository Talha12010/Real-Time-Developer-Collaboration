# DevSpace production deployment

The repository includes a production-oriented Docker Compose topology in
`devspace/docker-compose.production.yml`. It runs the Laravel application, Nginx,
MySQL, Redis, queue worker, scheduler, Reverb, Hocuspocus collaboration server,
and terminal gateway.

## Required host setup

Use a Linux host with Docker Engine and Compose v2. Put the application behind a
TLS reverse proxy or load balancer. The terminal gateway and workspace containers
must run on a dedicated host or security group; Docker socket access is highly
privileged and must never be exposed publicly.

1. Copy `.env.production.example` to `.env`.
2. Replace every `replace-with-*` value with a unique secret.
3. Set `APP_URL` to the public HTTPS origin.
4. Configure S3-compatible storage and a TURN server for reliable WebRTC.
5. Build and start the stack:

```sh
docker compose -f docker-compose.production.yml build
docker compose -f docker-compose.production.yml up -d
docker compose -f docker-compose.production.yml exec app php artisan migrate --force
```

## TLS and WebSockets

Nginx proxies `/app/` and `/apps/` to Reverb, `/collab` to Hocuspocus, and
`/terminal/` to the terminal gateway. Terminate TLS before Nginx and preserve
`Upgrade` and `Connection` headers. Set the public frontend URLs to `wss://`.

## Operations

- Back up the MySQL and Redis volumes and the configured object-storage bucket.
- Run `docker compose ... ps` and inspect `/up` after every deployment.
- Scale `queue` horizontally according to workload; keep one scheduler.
- Rotate `APP_KEY`, internal HMAC secrets, Git credentials, and TURN credentials
  through the secret manager, never by committing `.env`.
- Use a log collector and metrics/alerting for queue failures, workspace resource
  exhaustion, WebSocket disconnects, and failed deployments.

The cloud provider still supplies the host, DNS, TLS, backups, object storage,
and secret manager. Those resources cannot be provisioned from this repository
without provider credentials.
