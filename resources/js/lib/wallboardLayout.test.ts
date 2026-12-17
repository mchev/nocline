import { describe, expect, it } from 'vitest';
import {
    wallboardAgo,
    wallboardGridLayout,
    wallboardLoadScale,
    wallboardSiteCaption,
    wallboardSiteHasTitle,
    wallboardSiteLabel,
} from '@/lib/wallboardLayout';

describe('wallboardGridLayout', () => {
    it('fills a wide pane with more columns', () => {
        const wide = wallboardGridLayout(50, 1200, 600);
        const narrow = wallboardGridLayout(50, 600, 600);

        expect(wide.cols).toBeGreaterThan(narrow.cols);
        expect(wide.cols * wide.rows).toBeGreaterThanOrEqual(50);
    });

    it('balances eight host tiles as four and four', () => {
        const layout = wallboardGridLayout(8, 1200, 200, 4, {
            minCellW: 160,
            minCellH: 72,
        });

        expect(layout.cols).toBe(4);
        expect(layout.rows).toBe(2);
        expect(layout.fits).toBe(true);
    });

    it('reports when tiles cannot reach the minimum size', () => {
        const layout = wallboardGridLayout(12, 800, 300, 4, {
            minCellW: 220,
            minCellH: 150,
        });

        expect(layout.fits).toBe(false);
    });
});

describe('wallboardSiteLabel', () => {
    it('prefers the hostname for long names', () => {
        expect(
            wallboardSiteLabel({
                name: 'Production shop — https://shop.example.com',
                target: 'https://www.shop.example.com/path',
            }),
        ).toBe('shop.example.com');
    });
});

describe('wallboardSiteCaption', () => {
    it('shows a custom title once', () => {
        expect(
            wallboardSiteHasTitle({
                name: 'Boutique prod',
                target: 'https://shop.example.com',
            }),
        ).toBe(true);
        expect(
            wallboardSiteCaption({
                name: 'Boutique prod',
                target: 'https://shop.example.com',
            }),
        ).toBe('Boutique prod');
    });

    it('falls back to the URL when the name is only the address', () => {
        expect(
            wallboardSiteHasTitle({
                name: 'shop.example.com',
                target: 'https://shop.example.com/blog',
            }),
        ).toBe(false);
        expect(
            wallboardSiteCaption({
                name: 'shop.example.com',
                target: 'https://shop.example.com/blog',
            }),
        ).toBe('shop.example.com/blog');
    });
});

describe('wallboardAgo', () => {
    const now = Date.parse('2026-12-17T12:00:00Z');

    it('formats seconds, minutes, hours and days', () => {
        expect(wallboardAgo('2026-12-17T11:59:48Z', now)).toBe('12 s');
        expect(wallboardAgo('2026-12-17T11:56:00Z', now)).toBe('4 min');
        expect(wallboardAgo('2026-12-17T09:55:00Z', now)).toBe('2 h 05');
        expect(wallboardAgo('2026-12-14T12:00:00Z', now)).toBe('3 d');
    });

    it('returns null without a usable date', () => {
        expect(wallboardAgo(null, now)).toBeNull();
        expect(wallboardAgo('nope', now)).toBeNull();
    });
});

describe('wallboardLoadScale', () => {
    it('leaves headroom above the highest load or the alert threshold', () => {
        expect(wallboardLoadScale([0.2, 0.4, null], null)).toBe(1);
        expect(wallboardLoadScale([1.2, 3.1], null)).toBe(4);
        expect(wallboardLoadScale([0.5], 4)).toBe(5);
    });
});
