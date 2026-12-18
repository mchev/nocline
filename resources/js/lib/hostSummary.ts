import type { HostMetrics } from '@/components/HostCard.vue';
import {
    hostMetricTone,
    metricThresholdsFromAlert,
} from '@/lib/hostMetricTone';
import type { MetricSparklineTone } from '@/lib/hostMetricTone';
import { t } from '@/lib/i18n';
import { wallboardLoadScale } from '@/lib/wallboardLayout';

export type HostMetricAlertLimits = {
    cpu_pct: number;
    mem_pct: number;
    disk_pct: number;
    load_1m?: number | null;
};

export type HostMetricRow = {
    key: 'cpu' | 'mem' | 'load';
    label: string;
    series: (number | null)[];
    peaks?: (number | null)[];
    max: number;
    threshold: number | null;
    tone: MetricSparklineTone;
    display: string;
    sub: string | null;
};

export type HostStatusInput = {
    online: boolean;
    enrolled?: boolean;
    resourceAlert?: boolean;
    rebootRequired?: boolean;
    workloadsDown?: string[];
};

export type HostStatusDot =
    | 'up'
    | 'down'
    | 'warning'
    | 'maintenance'
    | 'unknown';

export const pct = (v: number | null | undefined): string =>
    v === null || v === undefined ? '—' : `${Math.round(v)}%`;

export function percentTone(
    now: number | null,
    alertPct: number | undefined,
): MetricSparklineTone {
    return hostMetricTone(
        now,
        false,
        alertPct === undefined
            ? undefined
            : metricThresholdsFromAlert(alertPct),
    );
}

function lastValue(series: (number | null)[] | undefined): number | null {
    if (!series) {
        return null;
    }

    for (let i = series.length - 1; i >= 0; i--) {
        if (series[i] !== null) {
            return series[i];
        }
    }

    return null;
}

/** CPU / RAM / load rows, identical on the wallboard, dashboard and servers list. */
export function hostMetricRows(
    m: HostMetrics,
    alerts?: HostMetricAlertLimits | null,
): HostMetricRow[] {
    const cpuPeak = m.cpu_peak ?? null;
    const showPeak =
        cpuPeak !== null && m.cpu_now !== null && cpuPeak - m.cpu_now >= 5;
    const loadThreshold = alerts?.load_1m ?? null;
    const loadNow = m.load_now ?? null;
    const loadSeries = m.load ?? [];

    const out: HostMetricRow[] = [
        {
            key: 'cpu',
            label: t('CPU'),
            series: m.cpu,
            peaks: m.cpu_max,
            max: 100,
            threshold: alerts?.cpu_pct ?? null,
            // Colour follows the worst of "now" and the last-minute peak, so a spike is visible at a glance.
            tone: percentTone(
                Math.max(m.cpu_now ?? 0, lastValue(m.cpu_max) ?? 0),
                alerts?.cpu_pct,
            ),
            display: pct(m.cpu_now),
            sub: showPeak ? t('peak :value', { value: pct(cpuPeak) }) : null,
        },
        {
            key: 'mem',
            label: t('RAM'),
            series: m.mem,
            max: 100,
            threshold: alerts?.mem_pct ?? null,
            tone: percentTone(m.mem_now, alerts?.mem_pct),
            display: pct(m.mem_now),
            sub: null,
        },
    ];

    if (loadNow !== null || loadSeries.some((v) => v !== null)) {
        out.push({
            key: 'load',
            label: t('Load'),
            series: loadSeries,
            max: wallboardLoadScale(loadSeries, loadThreshold),
            threshold: loadThreshold,
            tone:
                loadNow !== null && loadThreshold !== null
                    ? hostMetricTone(loadNow, false, {
                          warning: loadThreshold * 0.8,
                          danger: loadThreshold,
                      })
                    : 'neutral',
            display: loadNow === null ? '—' : loadNow.toFixed(2),
            sub: null,
        });
    }

    return out;
}

/** Dot, chip label and warning state shared by every server tile. */
export function hostStatus(input: HostStatusInput): {
    dot: HostStatusDot;
    label: string;
    warn: boolean;
    down: boolean;
} {
    if (input.enrolled === false) {
        return {
            dot: 'unknown',
            label: t('Not enrolled'),
            warn: false,
            down: false,
        };
    }

    if (!input.online) {
        return { dot: 'down', label: t('Offline'), warn: false, down: true };
    }

    const workloads = input.workloadsDown ?? [];
    const parts: string[] = [];

    if (workloads.length) {
        parts.push(t(':count service(s) down', { count: workloads.length }));
    }

    if (input.resourceAlert) {
        parts.push(t('High load'));
    }

    if (input.rebootRequired) {
        parts.push(t('Reboot required'));
    }

    const dot: HostStatusDot = workloads.length
        ? 'down'
        : input.resourceAlert
          ? 'warning'
          : input.rebootRequired
            ? 'maintenance'
            : 'up';

    return {
        dot,
        label: parts.length ? parts.join(' · ') : t('Online'),
        warn: parts.length > 0,
        down: false,
    };
}
