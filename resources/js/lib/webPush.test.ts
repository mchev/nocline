import { describe, expect, it } from 'vitest';
import { deviceLabel, urlBase64ToUint8Array } from './webPush';

describe('urlBase64ToUint8Array', () => {
    it('decodes unpadded base64url', () => {
        expect(Array.from(urlBase64ToUint8Array('AQID_-8'))).toEqual([
            1, 2, 3, 255, 239,
        ]);
    });
});

describe('deviceLabel', () => {
    it('names common browsers and systems', () => {
        expect(
            deviceLabel(
                'Mozilla/5.0 (Android 14; Mobile; rv:133.0) Gecko/133.0 Firefox/133.0',
            ),
        ).toBe('Firefox · Android');
        expect(
            deviceLabel(
                'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
            ),
        ).toBe('Safari · iOS');
    });
});
