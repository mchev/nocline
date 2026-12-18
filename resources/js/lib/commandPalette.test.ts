import { describe, expect, it } from 'vitest';
import { matchesQuery, moveIndex, normalize } from './commandPalette';

describe('matchesQuery', () => {
    it('ignores case and accents', () => {
        expect(normalize('Tâche Planifiée')).toBe('tache planifiee');
        expect(matchesQuery('Tâche planifiée', 'TACHE')).toBe(true);
    });

    it('requires every word, in any order', () => {
        expect(matchesQuery('Shop checkout', 'check shop')).toBe(true);
        expect(matchesQuery('Shop checkout', 'shop blog')).toBe(false);
    });
});

describe('moveIndex', () => {
    it('wraps around both ends', () => {
        expect(moveIndex(0, -1, 3)).toBe(2);
        expect(moveIndex(2, 1, 3)).toBe(0);
        expect(moveIndex(0, 1, 0)).toBe(0);
    });
});
