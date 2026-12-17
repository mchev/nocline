import type {
    HttpCredentialsInput,
    HttpOptionsConfig,
} from '@/components/checks/CheckHttpOptionsFields.vue';

type StoredConfig = Record<string, unknown>;

/** Form state from the check's stored `config` (headers map → "Name: value" lines). */
export function httpOptionsFromConfig(
    config: StoredConfig | undefined,
): HttpOptionsConfig {
    const c = config ?? {};
    const headers = (c.headers ?? {}) as Record<string, string>;

    return {
        method: typeof c.method === 'string' ? c.method : 'GET',
        expected_status:
            typeof c.expected_status === 'number' ? c.expected_status : '',
        follow_redirects: c.follow_redirects === true,
        verify_tls: c.verify_tls !== false,
        keyword: typeof c.keyword === 'string' ? c.keyword : '',
        keyword_mode: c.keyword_mode === 'absent' ? 'absent' : 'present',
        json_path: typeof c.json_path === 'string' ? c.json_path : '',
        json_expected:
            typeof c.json_expected === 'string' ? c.json_expected : '',
        headers_text: Object.entries(headers)
            .map(([k, v]) => `${k}: ${v}`)
            .join('\n'),
        body: typeof c.body === 'string' ? c.body : '',
    };
}

/** "Name: value" lines → header map; blank and malformed lines are ignored. */
export function parseHeaderLines(text: string): Record<string, string> {
    const headers: Record<string, string> = {};

    for (const line of text.split('\n')) {
        const i = line.indexOf(':');

        if (i <= 0) {
            continue;
        }

        const name = line.slice(0, i).trim();

        if (name !== '') {
            headers[name] = line.slice(i + 1).trim();
        }
    }

    return headers;
}

/**
 * Payload sent to the server. Empty values are sent as null so the server removes them
 * (partial update), defaults (GET, TLS on, no redirects) are not stored.
 */
export function httpOptionsPayload(
    o: HttpOptionsConfig,
): Record<string, unknown> {
    const headers = parseHeaderLines(o.headers_text);

    return {
        method: o.method === 'GET' ? null : o.method,
        expected_status:
            o.expected_status === '' ? null : Number(o.expected_status),
        follow_redirects: o.follow_redirects ? true : null,
        verify_tls: o.verify_tls ? null : false,
        keyword: o.keyword || null,
        keyword_mode:
            o.keyword && o.keyword_mode === 'absent' ? 'absent' : null,
        json_path: o.json_path || null,
        json_expected: o.json_path && o.json_expected ? o.json_expected : null,
        headers: Object.keys(headers).length ? headers : null,
        body: ['GET', 'HEAD'].includes(o.method) ? null : o.body || null,
    };
}

export function httpCredentialsPayload(
    c: HttpCredentialsInput,
    stored: { kind: string } | null,
): Record<string, unknown> | null {
    if (c.kind === 'none') {
        return stored ? { clear: true } : null;
    }

    // Blank secret fields keep the stored value; the server drops the other auth type.
    return c.kind === 'bearer'
        ? { bearer_token: c.bearer_token }
        : { username: c.username, password: c.password };
}
