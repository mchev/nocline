import { describe, expect, it } from 'vitest';
import { formatBytes, formatRate } from './formatBytes';

describe('formatBytes', () => {
    it('picks the largest fitting unit', () => {
        expect(formatBytes(512)).toBe('512 o');
        expect(formatBytes(1536)).toMatch(/^1[.,]5 Ko$/);
        expect(formatBytes(300 * 1024 ** 2)).toBe('300 Mo');
    });

    it('handles missing values', () => {
        expect(formatBytes(null)).toBe('—');
        expect(formatRate(undefined)).toBe('—');
        expect(formatRate(2048)).toBe('2 Ko/s');
    });
});
