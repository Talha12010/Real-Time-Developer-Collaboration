import { Server } from '@hocuspocus/server';
import crypto from 'node:crypto';

const PORT = Number(process.env.COLLAB_PORT || process.env.PORT || 1234);
const ADDRESS = process.env.COLLAB_HOST || '0.0.0.0';
const SHARED_SECRET = process.env.COLLAB_SHARED_SECRET;
const INTERNAL_URL = (process.env.LARAVEL_INTERNAL_URL || 'http://127.0.0.1:8000/internal').replace(/\/$/, '');
const INTERNAL_SECRET = process.env.INTERNAL_API_SECRET || SHARED_SECRET;
const MAX_DOCUMENT_BYTES = Number(process.env.COLLAB_MAX_DOCUMENT_BYTES || 2_000_000);
const ALLOWED_ORIGINS = (process.env.COLLAB_ALLOWED_ORIGINS || '')
    .split(',')
    .map((origin) => origin.trim())
    .filter(Boolean);

if (!SHARED_SECRET) {
    console.error('[collab] COLLAB_SHARED_SECRET is required.');
    process.exit(1);
}

const loadedDocuments = new Set();
const lastPersisted = new Map();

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

function parseDocumentName(documentName) {
    const match = /^project:(\d+):file:(\d+)$/.exec(documentName || '');
    if (!match) return null;
    return { projectId: Number(match[1]), fileId: Number(match[2]) };
}

const server = Server.configure({
    name: 'devspace-collab',
    port: PORT,
    address: ADDRESS,
    quiet: process.env.COLLAB_QUIET === 'true',
    timeout: 30_000,
    debounce: Number(process.env.COLLAB_DEBOUNCE_MS || 2_000),
    maxDebounce: Number(process.env.COLLAB_MAX_DEBOUNCE_MS || 10_000),

    async onAuthenticate({ token, documentName, requestHeaders }) {
        const origin = requestHeaders.get('origin');

        if (ALLOWED_ORIGINS.length > 0 && origin && !ALLOWED_ORIGINS.includes(origin)) {
            throw new Error('Origin is not allowed.');
        }

        const payload = verifyToken(token, SHARED_SECRET);
        const document = parseDocumentName(documentName);

        if (!payload || payload.scope !== 'collab' || !document) {
            throw new Error('Unauthorized collaboration connection.');
        }

        if (Number(payload.project_id) !== document.projectId || Number(payload.file_id) !== document.fileId) {
            throw new Error('Token does not match the requested document.');
        }

        return {
            user: {
                id: payload.user_id,
                name: payload.name,
                avatar_url: payload.avatar_url ?? null,
                color: payload.color ?? null,
            },
            fileId: document.fileId,
            projectId: document.projectId,
        };
    },

    async onLoadDocument({ document, documentName, context }) {
        const parsed = parseDocumentName(documentName);
        if (!parsed) throw new Error('Invalid document name.');

        const text = document.getText('monaco');

        if (text.length > 0) {
            loadedDocuments.add(documentName);
            return;
        }

        try {
            const response = await internalFetch(`/collab/files/${parsed.fileId}`);
            const content = typeof response?.file?.content === 'string' ? response.file.content : '';

            if (content.length > 0) {
                text.insert(0, content);
            }

            lastPersisted.set(documentName, content);
            loadedDocuments.add(documentName);
        } catch (error) {
            console.error(`[collab] Failed to load ${documentName}:`, error.message);
            throw error;
        }
    },

    async onStoreDocument({ document, documentName, lastContext }) {
        const parsed = parseDocumentName(documentName);

        if (!parsed || !loadedDocuments.has(documentName)) {
            return;
        }

        const content = document.getText('monaco').toString();

        if (Buffer.byteLength(content, 'utf8') > MAX_DOCUMENT_BYTES) {
            console.error(`[collab] Refusing to persist oversized document ${documentName}`);
            return;
        }

        if (lastPersisted.get(documentName) === content) {
            return;
        }

        try {
            await internalFetch(`/collab/files/${parsed.fileId}`, {
                method: 'POST',
                body: {
                    content,
                    user_id: lastContext?.user?.id ?? null,
                },
            });
            lastPersisted.set(documentName, content);
        } catch (error) {
            console.error(`[collab] Failed to persist ${documentName}:`, error.message);
        }
    },

    async onRequest({ request, response }) {
        if (request.url === '/health' || request.url === '/healthz') {
            response.writeHead(200, { 'Content-Type': 'application/json' });
            response.end(JSON.stringify({ status: 'ok', service: 'devspace-collab' }));
        }
    },
});

server.listen().then(() => {
    console.log(`[collab] Hocuspocus listening on ${ADDRESS}:${PORT}`);
});

const shutdown = async (signal) => {
    console.log(`[collab] Received ${signal}, shutting down.`);
    try {
        await server.destroy();
    } finally {
        process.exit(0);
    }
};

process.on('SIGINT', () => void shutdown('SIGINT'));
process.on('SIGTERM', () => void shutdown('SIGTERM'));
