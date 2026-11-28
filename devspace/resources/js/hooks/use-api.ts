import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

import { api, apiUrl, errorMessage } from '@/lib/api';

export function useApi<T>(url: string | null, deps: unknown[] = []) {
    const [data, setData] = useState<T | null>(null);
    const [loading, setLoading] = useState<boolean>(Boolean(url));
    const [error, setError] = useState<string | null>(null);

    const reload = useCallback(
        (silent = false) => {
            if (!url) {
                setLoading(false);
                return () => {};
            }

            const controller = new AbortController();
            if (!silent) setLoading(true);

            api.get<T>(url, undefined, controller.signal)
                .then((result) => {
                    setData(result);
                    setError(null);
                })
                .catch((err: unknown) => {
                    if ((err as Error)?.name !== 'AbortError') {
                        setError(errorMessage(err));
                    }
                })
                .finally(() => setLoading(false));

            return () => controller.abort();
            // eslint-disable-next-line react-hooks/exhaustive-deps
        },
        [url],
    );

    useEffect(() => {
        const cancel = reload();
        return cancel;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [reload, ...deps]);

    return { data, loading, error, reload, setData };
}

export function useMutation<TBody = unknown, TResult = unknown>(method: 'post' | 'put' | 'patch' | 'delete', url: string) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const mutate = async (body?: TBody, next?: (result: TResult) => void): Promise<TResult | null> => {
        setProcessing(true);
        setError(null);

        try {
            const result = (await api[method]<TResult>(url, body)) as TResult;
            next?.(result);
            return result;
        } catch (err) {
            setError(errorMessage(err));
            return null;
        } finally {
            setProcessing(false);
        }
    };

    return { mutate, processing, error };
}

export function visit(url: string, options?: Parameters<typeof router.visit>[1]) {
    router.visit(url, { preserveScroll: true, ...options });
}

export { apiUrl };
