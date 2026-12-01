import crypto from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import os from 'node:os';
import pty from 'node-pty';
import { WebSocketServer } from 'ws';

const PORT = Number(process.env.TERMINAL_GATEWAY_PORT || process.env.PORT || 8090);
const HOST = process.env.TERMINAL_GATEWAY_HOST || '0.0.0.0';
const SHARED_SECRET = process.env.TERMINAL_GATEWAY_SECRET;
const INTERNAL_URL = (process.env.LARAVEL_INTERNAL_URL || 'http://127.0.0.1:8000/internal').replace(/\/$/, '');
const INTERNAL_SECRET = process.env.INTERNAL_API_SECRET || SHARED_SECRET;
const IDLE_TIMEOUT_MS = Number(process.env.TERMINAL_IDLE_TIMEOUT || 1800) * 1000;
const AUTH_TIMEOUT_MS = Number(process.env.TERMINAL_AUTH_TIMEOUT || 10) * 1000;
const MAX_SESSIONS_PER_USER = Number(process.env.TERMINAL_MAX_SESSIONS_PER_USER || 4);
const ALLOWED_ORIGINS = (process.env.TERMINAL_ALLOWED_ORIGINS || '')
    .split(',')
    .map((origin) => origin.trim())
    .filter(Boolean);
const USE_DOCKER_EXEC = process.env.WORKSPACE_DRIVER !== 'local';
const MAX_BUFFERED_BYTES = 1_500_000;

if (!SHARED_SECRET) {
    console.error('[gateway] TERMINAL_GATEWAY_SECRET is required.');
    process.exit(1);
}

const sessionsByUser = new Map();

function base64UrlDecode(value) {
    return Buffer.from(value, 'base64url');
}

function verifyToken(token, secret) {
    if (typeof token !== 'string') return null;
    const parts = token.split('.');
    if (parts.length !== 3 || parts[0] !== 'v1') return null;

    const [, encoded, signature] = parts;
    const expected = crypto.createHmac('sha256', secret).update(encoded).digest('base64url');
    const signatureBuffer = Buffer.from(signature);
    const expectedBuffer = Buffer.from(expected);

    if (signatureBuffer.length !== expectedBuffer.length || !crypto.timingSafeEqual(signatureBuffer, expectedBuffer)) {
        return null;
    }

    let payload;
    try {
        payload = JSON.parse(base64UrlDecode(encoded).toString('utf8'));
    } catch {
        return null;
    }

    if (typeof payload.exp !== 'number' || Math.floor(Date.now() / 1000) > payload.exp) {
        return null;
    }

    return payload;
}

async function internalFetch(path, { method = 'GET', body } = {}) {
    const payload = body === undefined ? '' : JSON.stringify(body);
    const timestamp = Math.floor(Date.now() / 1000).toString();
    const signature = crypto.createHmac('sha256', INTERNAL_SECRET).update(`${timestamp}.${payload}`).digest('hex');

    const response = await fetch(`${INTERNAL_URL}${path}`, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-DevSpace-Timestamp': timestamp,
            'X-DevSpace-Signature': signature,
        },
        body: payload === '' ? undefined : payload,
        signal: AbortSignal.timeout(15_000),
    });

    if (!response.ok) {
        throw new Error(`Internal request ${path} failed with ${response.status}`);
    }

    return response.json();
}

function sanitizedEnv() {
    const allowed = [
        'PATH',
        'HOME',
        'USER',
        'LOGNAME',
        'SHELL',
        'LANG',
        'LC_ALL',
        'TZ',
        'TMPDIR',
        'TEMP',
        'TMP',
        'SYSTEMROOT',
        'COMSPEC',
        'PATHEXT',
        'WINDIR',
    ];

    const env = {};

    for (const key of allowed) {
        if (process.env[key]) env[key] = process.env[key];
    }

    env.TERM = 'xterm-256color';
    env.COLORTERM = 'truecolor';
    env.LANG = env.LANG || 'C.UTF-8';

    return env;
}

function stripAnsi(value) {
    return value.replace(/\x1b\[[0-9;?]*[A-Za-z]|\x1b\][^\x07]*\x07/g, '');
}

function spawnShell(runtime, cols, rows) {
    const workspace = runtime.workspace || {};
    const driver = workspace.driver || 'local';
    const containerId = workspace.container_id;

    if (driver === 'docker' && containerId) {
        if (!/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/.test(containerId)) {
            throw new Error('Invalid workspace container identifier.');
        }

        return pty.spawn(
            'docker',
            [
                'exec',
                '-it',
                '-w',
                '/workspace',
                containerId,
                'sh',
                '-lc',
                'if command -v bash >/dev/null 2>&1; then exec bash -l; else exec sh; fi',
            ],
            {
                name: 'xterm-256color',
                cols,
                rows,
                env: sanitizedEnv(),
            },
        );
    }

    if (USE_DOCKER_EXEC) {
        throw new Error('Workspace container is not running. Start the workspace first.');
    }

    const shell = process.platform === 'win32'
        ? (process.env.WORKSPACE_SHELL || 'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe')
        : (process.env.WORKSPACE_SHELL || 'bash');
    const args = process.platform === 'win32' ? ['-NoLogo', '-NoProfile'] : ['-l'];
    const cwd = workspace.root_path && fs.existsSync(workspace.root_path) ? workspace.root_path : os.tmpdir();

    return pty.spawn(shell, args, {
        name: 'xterm-256color',
        cols,
        rows,
        cwd,
        env: sanitizedEnv(),
    });
}

function send(socket, payload) {
    if (socket.readyState === socket.OPEN) {
        socket.send(JSON.stringify(payload));
    }
}

function audit(payload) {
    internalFetch('/terminal/audit', { method: 'POST', body: payload }).catch((error) => {
        console.error('[gateway] Audit write failed:', error.message);
    });
}

const server = http.createServer((request, response) => {
    if (request.url === '/health' || request.url === '/healthz') {
        response.writeHead(200, { 'Content-Type': 'application/json' });
        response.end(JSON.stringify({ status: 'ok', service: 'devspace-terminal-gateway' }));
        return;
    }

    response.writeHead(404, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify({ message: 'Not found.' }));
});

const wss = new WebSocketServer({ noServer: true, maxPayload: 1_000_000, perMessageDeflate: false });

server.on('upgrade', (request, socket, head) => {
    const url = new URL(request.url || '/', `http://${request.headers.host || 'localhost'}`);

    if (url.pathname !== '/ws') {
        socket.destroy();
        return;
    }

    wss.handleUpgrade(request, socket, head, (websocket) => {
        wss.emit('connection', websocket, request, url);
    });
});

wss.on('connection', async (socket, request, url) => {
    let closed = false;
    let ptyProcess = null;
    let idleTimer = null;
    let commandBuffer = '';
    let outputTail = '';
    let terminalSessionId = null;
    let userId = null;
    let alive = true;

    const authTimer = setTimeout(() => {
        if (!ptyProcess) {
            send(socket, { type: 'error', message: 'Authentication timed out.' });
            socket.close(4401, 'Authentication timeout');
        }
    }, AUTH_TIMEOUT_MS);

    const cleanup = (reason) => {
        if (closed) return;
        closed = true;

        clearTimeout(authTimer);
        if (idleTimer) clearTimeout(idleTimer);

        if (ptyProcess) {
            try {
                ptyProcess.kill();
            } catch {
                // already exited
            }
        }

        if (terminalSessionId) {
            audit({
                terminal_session_id: terminalSessionId,
                event: 'close',
                output: stripAnsi(outputTail).slice(-2000),
            });
        }

        if (userId) {
            sessionsByUser.set(userId, Math.max(0, (sessionsByUser.get(userId) || 1) - 1));
        }

        if (socket.readyState === socket.OPEN) {
            socket.close(1000, reason || 'closed');
        }
    };

    const resetIdle = () => {
        if (idleTimer) clearTimeout(idleTimer);
        idleTimer = setTimeout(() => {
            send(socket, { type: 'output', data: '\r\n\x1b[33m[Session closed after inactivity]\x1b[0m\r\n' });
            cleanup('idle timeout');
        }, IDLE_TIMEOUT_MS);
    };

    socket.on('pong', () => {
        alive = true;
    });

    const heartbeat = setInterval(() => {
        if (!alive) {
            cleanup('heartbeat timeout');
            clearInterval(heartbeat);
            return;
        }
        alive = false;
        try {
            socket.ping();
        } catch {
            // socket already closed
        }
    }, 30_000);

    socket.on('close', () => {
        clearInterval(heartbeat);
        cleanup('client disconnected');
    });

    socket.on('error', () => {
        clearInterval(heartbeat);
        cleanup('socket error');
    });

    const token = url.searchParams.get('token');
    const payload = verifyToken(token, SHARED_SECRET);

    if (!payload || payload.scope !== 'terminal') {
        send(socket, { type: 'error', message: 'Unauthorized terminal connection.' });
        socket.close(4401, 'Unauthorized');
        return;
    }

    userId = Number(payload.user_id);
    terminalSessionId = Number(payload.terminal_session_id);

    if ((sessionsByUser.get(userId) || 0) >= MAX_SESSIONS_PER_USER) {
        send(socket, { type: 'error', message: 'Too many terminal sessions. Close one first.' });
        socket.close(4429, 'Too many sessions');
        return;
    }

    const origin = request.headers.origin;
    if (ALLOWED_ORIGINS.length > 0 && origin && !ALLOWED_ORIGINS.includes(origin)) {
        send(socket, { type: 'error', message: 'Origin is not allowed.' });
        socket.close(4403, 'Forbidden origin');
        return;
    }

    let runtime;

    try {
        runtime = await internalFetch(`/workspaces/${Number(payload.workspace_id)}`);
    } catch (error) {
        send(socket, { type: 'error', message: 'Workspace could not be resolved.' });
        socket.close(4404, 'Workspace unavailable');
        return;
    }

    if (!runtime?.workspace || Number(runtime.workspace.id) !== Number(payload.workspace_id)) {
        send(socket, { type: 'error', message: 'Workspace mismatch.' });
        socket.close(4403, 'Forbidden');
        return;
    }

    try {
        ptyProcess = spawnShell(runtime, 120, 30);
    } catch (error) {
        send(socket, { type: 'error', message: error.message || 'Could not start shell.' });
        socket.close(1011, 'Spawn failed');
        return;
    }

    clearTimeout(authTimer);
    sessionsByUser.set(userId, (sessionsByUser.get(userId) || 0) + 1);
    resetIdle();

    audit({ terminal_session_id: terminalSessionId, event: 'open' });

    send(socket, { type: 'ready', terminal_session_id: terminalSessionId, user: payload.user_name });

    ptyProcess.onData((data) => {
        if (closed) return;
        outputTail = (outputTail + data).slice(-4000);
        resetIdle();

        if (socket.bufferedAmount > MAX_BUFFERED_BYTES) {
            try {
                ptyProcess.pause();
            } catch {
                // ignore
            }
            const resume = () => {
                try {
                    ptyProcess.resume();
                } catch {
                    // ignore
                }
            };
            setTimeout(resume, 100);
        }

        send(socket, { type: 'output', data });
    });

    ptyProcess.onExit(({ exitCode }) => {
        send(socket, { type: 'exit', code: exitCode ?? 0 });
        clearInterval(heartbeat);
        cleanup('process exited');
    });

    socket.on('message', (raw) => {
        if (closed) return;

        let message;
        try {
            message = JSON.parse(raw.toString());
        } catch {
            return;
        }

        if (message.type === 'input' && typeof message.data === 'string') {
            ptyProcess.write(message.data);
            resetIdle();

            for (const character of message.data) {
                if (character === '\r' || character === '\n') {
                    const command = commandBuffer.trim();
                    commandBuffer = '';
                    if (command.length > 0) {
                        audit({
                            terminal_session_id: terminalSessionId,
                            event: 'command',
                            command: command.slice(0, 2000),
                        });
                    }
                } else if (character === '\x7f') {
                    commandBuffer = commandBuffer.slice(0, -1);
                } else if (character >= ' ' || character === '\t') {
                    commandBuffer = (commandBuffer + character).slice(-2000);
                }
            }
        } else if (message.type === 'resize') {
            const cols = Math.max(20, Math.min(500, Number(message.cols) || 120));
            const rows = Math.max(5, Math.min(200, Number(message.rows) || 30));
            try {
                ptyProcess.resize(cols, rows);
            } catch {
                // pty may already be closed
            }
        } else if (message.type === 'close') {
            cleanup('client requested close');
        }
    });
});

server.listen(PORT, HOST, () => {
    console.log(`[gateway] Terminal gateway listening on ${HOST}:${PORT} (driver: ${USE_DOCKER_EXEC ? 'docker' : 'local'})`);
});

const shutdown = () => {
    console.log('[gateway] Shutting down.');
    wss.clients.forEach((client) => client.close(1001, 'Server shutting down'));
    server.close(() => process.exit(0));
    setTimeout(() => process.exit(0), 3000).unref();
};

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
