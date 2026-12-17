import { describe, expect, it } from 'vitest';
import {
    httpCredentialsPayload,
    httpOptionsFromConfig,
    httpOptionsPayload,
    parseHeaderLines,
} from '@/lib/httpCheckOptions';

describe('parseHeaderLines', () => {
    it('keeps "Name: value" lines and ignores the rest', () => {
        expect(
            parseHeaderLines('X-Env: prod\n\nnot a header\nAuthorization: a:b'),
        ).toEqual({ 'X-Env': 'prod', Authorization: 'a:b' });
    });
});

describe('httpOptionsPayload', () => {
    it('round-trips stored config and nulls defaults so the server drops them', () => {
        const form = httpOptionsFromConfig({
            method: 'POST',
            headers: { 'X-Env': 'prod' },
            keyword: 'ok',
        });

        expect(httpOptionsPayload(form)).toMatchObject({
            method: 'POST',
            headers: { 'X-Env': 'prod' },
            keyword: 'ok',
            keyword_mode: null,
            verify_tls: null,
            follow_redirects: null,
        });
    });

    it('drops the body for GET requests', () => {
        const form = { ...httpOptionsFromConfig({}), body: '{"a":1}' };

        expect(httpOptionsPayload(form).body).toBeNull();
    });
});

describe('httpCredentialsPayload', () => {
    it('clears stored secrets when authentication is turned off', () => {
        const none = {
            kind: 'none' as const,
            username: '',
            password: '',
            bearer_token: '',
        };

        expect(httpCredentialsPayload(none, { kind: 'basic' })).toEqual({
            clear: true,
        });
        expect(httpCredentialsPayload(none, null)).toBeNull();
    });
});
