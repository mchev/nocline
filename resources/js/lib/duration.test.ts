import { describe, expect, it } from 'vitest';
import { durationBetween, formatDuration } from '@/lib/duration';

describe('formatDuration', () => {
    it('scales from seconds to days', () => {
        expect(formatDuration(45)).toBe('45 s');
        expect(formatDuration(12 * 60)).toBe('12 min');
        expect(formatDuration(3 * 3600 + 5 * 60)).toBe('3 h 05');
        expect(formatDuration(52 * 3600)).toBe('2 d 4 h');
        expect(formatDuration(null)).toBe('—');
    });

    it('measures between two dates', () => {
        expect(
            durationBetween('2026-12-17T10:00:00Z', '2026-12-17T10:30:00Z'),
        ).toBe('30 min');
    });
});
