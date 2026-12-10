import { http } from '@inertiajs/react';

type Endpoint = {
    url: string;
    method: 'get' | 'post' | 'put' | 'patch' | 'delete';
};

export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly data: Record<string, unknown> = {},
    ) {
        super(message);
    }
}

function parse(body: string): Record<string, unknown> {
    if (!body) {
        return {};
    }

    try {
        const parsed: unknown = JSON.parse(body);

        return typeof parsed === 'object' && parsed !== null
            ? (parsed as Record<string, unknown>)
            : {};
    } catch {
        return {};
    }
}

/**
 * A JSON request through Inertia's HTTP client, which adds the CSRF header.
 * Failed requests throw an ApiError carrying Laravel's message.
 */
export async function api<T>(
    endpoint: Endpoint,
    data?: Record<string, unknown>,
): Promise<T> {
    try {
        const response = await http.getClient().request({
            method: endpoint.method,
            url: endpoint.url,
            data,
            headers: { Accept: 'application/json' },
        });

        return parse(response.data) as T;
    } catch (error) {
        if (
            typeof error === 'object' &&
            error !== null &&
            'response' in error
        ) {
            const response = (
                error as { response: { status: number; data: string } }
            ).response;
            const body = parse(response.data);
            const message =
                typeof body.message === 'string' && body.message !== ''
                    ? body.message
                    : `Request failed (${response.status}).`;

            throw new ApiError(message, response.status, body);
        }

        throw new ApiError(
            'Could not reach the app server. Try again in a moment.',
            0,
        );
    }
}

export function errorMessage(error: unknown): string {
    return error instanceof Error ? error.message : 'Something went wrong.';
}
