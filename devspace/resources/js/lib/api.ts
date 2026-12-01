const csrfToken = (): string =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

const xsrfCookieToken = (): string => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
};

export class ApiError extends Error {
    status: number;
    errors: Record<string, string[]>;

    constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }

    firstError(): string {
        const values = Object.values(this.errors).flat();
        return values[0] ?? this.message;
    }
}

type Query = Record<string, string | number | boolean | null | undefined>;

function withQuery(url: string, query?: Query): string {
    if (!query) return url;
    const params = new URLSearchParams();
    Object.entries(query).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') {
            params.set(key, String(value));
        }
    });
    const qs = params.toString();
    return qs ? `${url}${url.includes('?') ? '&' : '?'}${qs}` : url;
}

async function request<T>(
    method: string,
    url: string,
    body?: unknown,
    options: { query?: Query; signal?: AbortSignal; headers?: Record<string, string> } = {},
): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...options.headers,
    };

    const token = csrfToken();
    if (token) {
        headers['X-CSRF-TOKEN'] = token;
    } else {
        const xsrf = xsrfCookieToken();
        if (xsrf) {
            headers['X-XSRF-TOKEN'] = xsrf;
        }
    }

    let payload: BodyInit | undefined;

    if (body instanceof FormData) {
        payload = body;
    } else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    const response = await fetch(withQuery(url, options.query), {
        method,
        headers,
        body: payload,
        credentials: 'same-origin',
        signal: options.signal,
    });

    if (response.status === 204) {
        return undefined as T;
    }

    const text = await response.text();
    const data = text ? JSON.parse(text) : {};

    if (!response.ok) {
        throw new ApiError(
            response.status,
            data.message ?? `Request failed with status ${response.status}.`,
            data.errors ?? {},
        );
    }

    return data as T;
}

export const api = {
    get: <T>(url: string, query?: Query, signal?: AbortSignal) =>
        request<T>('GET', url, undefined, { query, signal }),
    post: <T>(url: string, body?: unknown, options?: { query?: Query; signal?: AbortSignal }) =>
        request<T>('POST', url, body, options),
    put: <T>(url: string, body?: unknown) => request<T>('PUT', url, body),
    patch: <T>(url: string, body?: unknown) => request<T>('PATCH', url, body),
    delete: <T>(url: string, body?: unknown) => request<T>('DELETE', url, body),
};

export const apiUrl = (path: string): string => `/api/${path.replace(/^\/+/, '')}`;

export function errorMessage(error: unknown): string {
    if (error instanceof ApiError) return error.firstError();
    if (error instanceof Error) return error.message;
    return 'Something went wrong.';
}
