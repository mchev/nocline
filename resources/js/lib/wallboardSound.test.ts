import { describe, expect, it } from 'vitest';
import { newIncidentIds } from './wallboardSound';

describe('newIncidentIds', () => {
    it('stays silent on the first load', () => {
        expect(newIncidentIds(null, [1, 2])).toEqual([]);
    });

    it('returns only incidents not seen before', () => {
        expect(newIncidentIds(new Set([1, 2]), [2, 3, 4])).toEqual([3, 4]);
        expect(newIncidentIds(new Set([1, 2]), [1])).toEqual([]);
    });
});
