/**
 * JSON requests to this app's own routes. Laravel sets the XSRF-TOKEN
 * cookie; a write sends it back in the X-XSRF-TOKEN header.
 */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export class HttpError extends Error {
    constructor(public readonly status: number) {
        super(`HTTP ${status}`);
    }
}

export async function requestJson<T>(
    url: string,
    method: 'get' | 'post' | 'delete' = 'get',
    body?: Record<string, unknown>,
): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (method !== 'get') {
        headers['Content-Type'] = 'application/json';
        headers['X-XSRF-TOKEN'] = xsrfToken();
    }

    const response = await fetch(url, {
        method: method.toUpperCase(),
        headers,
        body: body ? JSON.stringify(body) : undefined,
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new HttpError(response.status);
    }

    return (await response.json()) as T;
}
