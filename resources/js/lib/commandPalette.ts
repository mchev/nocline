import {
    Activity,
    BellRing,
    CalendarClock,
    FolderTree,
    Globe,
    KeyRound,
    LayoutGrid,
    Plus,
    Radar,
    Server,
    Siren,
    Tv,
    UserRound,
    Wrench,
} from '@lucide/vue';
import type { Component } from 'vue';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as channelsIndex } from '@/routes/alertes/channels';
import { index as checksIndex } from '@/routes/checks';
import { index as coffreIndex } from '@/routes/coffre';
import { index as groupsIndex } from '@/routes/groups';
import { index as hostsIndex } from '@/routes/hosts';
import { index as incidentsIndex } from '@/routes/incidents';
import { index as maintenanceIndex } from '@/routes/maintenance';
import { create as monitorCreate } from '@/routes/monitor';
import { index as probesIndex } from '@/routes/probes';
import { edit as profileEdit } from '@/routes/profile';
import { index as renewalsIndex } from '@/routes/renewals';
import { index as statusPagesIndex } from '@/routes/status-pages';
import { index as wallboardsIndex } from '@/routes/wallboards';

export type SearchAction = {
    key: string;
    label: string;
    method: 'post' | 'delete';
    url: string;
    data: Record<string, unknown>;
    confirm: string | null;
};

export type SearchResult = {
    type: 'check' | 'host' | 'incident' | 'group' | 'channel';
    id: number;
    title: string;
    subtitle: string | null;
    status: 'up' | 'down' | 'warning' | 'unknown' | 'maintenance';
    href: string;
    actions: SearchAction[];
};

export type PageCommand = {
    title: string;
    href: string;
    icon: Component;
    /** Extra words that also match (e.g. "servers" for the Hosts page). */
    keywords?: string;
};

/** Lowercase without accents, so "tâche" finds "tache". */
export function normalize(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

/** Every word of the query must appear in the text. */
export function matchesQuery(text: string, query: string): boolean {
    const haystack = normalize(text);

    return normalize(query)
        .split(/\s+/)
        .filter(Boolean)
        .every((word) => haystack.includes(word));
}

/** Next index in a list of `length` items, wrapping around both ends. */
export function moveIndex(
    index: number,
    delta: number,
    length: number,
): number {
    if (length === 0) {
        return 0;
    }

    return (index + delta + length) % length;
}

/** Pages and "new…" shortcuts, as shown in the palette (translated at call time). */
export function pageCommands(canManage: boolean): PageCommand[] {
    const pages: PageCommand[] = [
        ...(canManage
            ? [
                  {
                      title: t('Add a monitor'),
                      href: monitorCreate().url,
                      icon: Plus,
                      keywords: 'new create site server website',
                  },
              ]
            : []),
        { title: t('Dashboard'), href: dashboard().url, icon: LayoutGrid },
        {
            title: t('Monitors'),
            href: checksIndex().url,
            icon: Activity,
            keywords: 'checks',
        },
        {
            title: t('Servers'),
            href: hostsIndex().url,
            icon: Server,
            keywords: 'hosts agents',
        },
        { title: t('Incidents'), href: incidentsIndex().url, icon: Siren },
        {
            title: t('Renewals'),
            href: renewalsIndex().url,
            icon: CalendarClock,
            keywords: 'domain ssl certificate',
        },
        {
            title: t('Alerts'),
            href: channelsIndex().url,
            icon: BellRing,
            keywords: 'channels slack email notifications',
        },
        { title: t('Status pages'), href: statusPagesIndex().url, icon: Globe },
        {
            title: t('Wallboards'),
            href: wallboardsIndex().url,
            icon: Tv,
            keywords: 'tv screen',
        },
        { title: t('Groups'), href: groupsIndex().url, icon: FolderTree },
        { title: t('Maintenance'), href: maintenanceIndex().url, icon: Wrench },
        { title: t('Probes'), href: probesIndex().url, icon: Radar },
        ...(canManage
            ? [
                  {
                      title: t('Vault'),
                      href: coffreIndex().url,
                      icon: KeyRound,
                      keywords: 'secrets passwords',
                  },
              ]
            : []),
        {
            title: t('Profile'),
            href: profileEdit().url,
            icon: UserRound,
            keywords: 'settings notifications account',
        },
    ];

    return pages;
}

export function filterPages(
    pages: PageCommand[],
    query: string,
): PageCommand[] {
    const q = query.trim();

    return q === ''
        ? pages
        : pages.filter((p) =>
              matchesQuery(`${p.title} ${p.keywords ?? ''}`, q),
          );
}
