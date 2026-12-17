<script setup lang="ts">
import { computed } from 'vue';
import HostMetaChips from '@/components/HostMetaChips.vue';
import HostStackChips from '@/components/HostStackChips.vue';
import Sparkline from '@/components/ui-kit/Sparkline.vue';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import type { HostMetrics } from '@/components/HostCard.vue';
import { hostDiskParts } from '@/lib/hostDiskCaption';
import {
    hostMetricTone,
    metricThresholdsFromAlert,
} from '@/lib/hostMetricTone';
import type { MetricSparklineTone } from '@/lib/hostMetricTone';
import { t } from '@/lib/i18n';
import { wallboardAgo, wallboardLoadScale } from '@/lib/wallboardLayout';

const props = defineProps<{
    host: {
        id: number;
        name: string;
        online: boolean;
        last_seen_at?: string | null;
        agent_version?: string | null;
        agent_outdated?: boolean;
        public_ipv4?: string | null;
        provider_label?: string | null;
        provider_region?: string | null;
        stack?: Record<string, string> | null;
        stack_warnings?: Record<string, string> | null;
        reboot_required?: boolean;
        metrics: HostMetrics;
        metric_alerts?: {
            cpu_pct: number;
            mem_pct: number;
            disk_pct: number;
            load_1m?: number | null;
        };
        resource_alert?: { active: boolean; message: string | null };
        /** Services / containers reported down by the agent. */
        workloads_down?: string[];
    };
    /** Ticking clock from the page (ms), for the "seen 12 s ago" freshness. */
    now: number;
}>();

type MetricRow = {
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

const alerts = computed(() => props.host.metric_alerts);
const m = computed(() => props.host.metrics);

const pct = (v: number | null | undefined) =>
    v === null || v === undefined ? '—' : `${Math.round(v)}%`;

function percentTone(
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

const rows = computed<MetricRow[]>(() => {
    const cpuPeak = m.value.cpu_peak ?? null;
    const showPeak =
        cpuPeak !== null &&
        m.value.cpu_now !== null &&
        cpuPeak - m.value.cpu_now >= 5;
    const loadThreshold = alerts.value?.load_1m ?? null;
    const loadNow = m.value.load_now ?? null;
    const loadSeries = m.value.load ?? [];

    const out: MetricRow[] = [
        {
            key: 'cpu',
            label: t('CPU'),
            series: m.value.cpu,
            peaks: m.value.cpu_max,
            max: 100,
            threshold: alerts.value?.cpu_pct ?? null,
            // Colour follows the worst of "now" and the last-minute peak, so a spike is visible at a glance.
            tone: percentTone(
                Math.max(m.value.cpu_now ?? 0, lastValue(m.value.cpu_max) ?? 0),
                alerts.value?.cpu_pct,
            ),
            display: pct(m.value.cpu_now),
            sub: showPeak ? t('peak :value', { value: pct(cpuPeak) }) : null,
        },
        {
            key: 'mem',
            label: t('RAM'),
            series: m.value.mem,
            max: 100,
            threshold: alerts.value?.mem_pct ?? null,
            tone: percentTone(m.value.mem_now, alerts.value?.mem_pct),
            display: pct(m.value.mem_now),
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
});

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

const diskParts = computed(() => hostDiskParts(m.value));
const diskTone = computed(() =>
    percentTone(m.value.disk_now, alerts.value?.disk_pct),
);
const diskFill = computed(() =>
    Math.min(100, Math.max(0, m.value.disk_now ?? 0)),
);

const resourceAlert = computed(
    () => props.host.resource_alert?.active === true,
);
const rebootRequired = computed(() => props.host.reboot_required === true);
const workloadsDown = computed(() => props.host.workloads_down ?? []);
const hostWarn = computed(
    () =>
        props.host.online &&
        (resourceAlert.value ||
            rebootRequired.value ||
            workloadsDown.value.length > 0),
);

const statusDot = computed(() => {
    if (!props.host.online) {
        return 'down' as const;
    }

    if (workloadsDown.value.length) {
        return 'down' as const;
    }

    if (resourceAlert.value) {
        return 'warning' as const;
    }

    if (rebootRequired.value) {
        return 'maintenance' as const;
    }

    return 'up' as const;
});

const statusLabel = computed(() => {
    if (!props.host.online) {
        return t('Offline');
    }

    const parts: string[] = [];

    if (workloadsDown.value.length) {
        parts.push(
            t(':count service(s) down', { count: workloadsDown.value.length }),
        );
    }

    if (resourceAlert.value) {
        parts.push(t('High load'));
    }

    if (rebootRequired.value) {
        parts.push(t('Reboot required'));
    }

    return parts.length ? parts.join(' · ') : t('Online');
});

const seenAgo = computed(() =>
    wallboardAgo(props.host.last_seen_at, props.now),
);

const hasStackWarnings = computed(
    () => Object.keys(props.host.stack_warnings ?? {}).length > 0,
);
</script>

<template>
    <li
        class="wb-host-card"
        :class="{
            'wb-host-card--up': host.online && !hostWarn,
            'wb-host-card--down': !host.online,
            'wb-host-card--warn': hostWarn,
        }"
    >
        <header class="wb-host-head">
            <StatusDot
                :status="statusDot"
                :pulse="!host.online"
                class="shrink-0 scale-125"
            />
            <h3 class="wb-host-name">{{ host.name }}</h3>
            <span
                v-if="seenAgo && host.online"
                class="wb-host-seen numeric"
                :title="$t('Last seen')"
            >
                {{ seenAgo }}
            </span>
            <span
                class="wb-host-chip"
                :class="{
                    'wb-host-chip--ok': host.online && !hostWarn,
                    'wb-host-chip--down': !host.online,
                    'wb-host-chip--warn': hostWarn,
                }"
            >
                {{ statusLabel }}
            </span>
        </header>

        <template v-if="host.online">
            <ul class="wb-host-metrics" role="list">
                <li
                    v-for="row in rows"
                    :key="row.key"
                    class="wb-host-metric"
                    :data-tone="row.tone"
                >
                    <span class="wb-host-metric-label">{{ row.label }}</span>
                    <Sparkline
                        subtle
                        class="wb-host-spark"
                        :values="row.series"
                        :peaks="row.peaks"
                        :max="row.max"
                        :threshold="row.threshold"
                        :tone="row.tone"
                        :label="`${row.label} ${row.display}`"
                    />
                    <span class="wb-host-metric-val numeric">
                        {{ row.display }}
                        <small v-if="row.sub" class="wb-host-metric-sub">{{
                            row.sub
                        }}</small>
                    </span>
                </li>
                <li class="wb-host-metric" :data-tone="diskTone">
                    <span class="wb-host-metric-label">{{ t('Disk') }}</span>
                    <span
                        class="wb-host-disk-bar"
                        role="meter"
                        :aria-valuenow="diskFill"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="t('Disk')"
                    >
                        <span
                            class="wb-host-disk-fill"
                            :style="{ width: `${diskFill}%` }"
                        />
                        <span
                            v-if="diskParts.bytes"
                            class="wb-host-disk-bytes numeric"
                            >{{ diskParts.bytes }}</span
                        >
                    </span>
                    <span class="wb-host-metric-val numeric">{{
                        diskParts.percent
                    }}</span>
                </li>
            </ul>

            <p
                v-if="workloadsDown.length"
                class="wb-host-alert wb-host-alert--down"
            >
                {{ t('Down:') }} {{ workloadsDown.join(', ') }}
            </p>

            <p
                v-if="resourceAlert && host.resource_alert?.message"
                class="wb-host-alert"
            >
                {{ host.resource_alert.message }}
            </p>

            <div class="wb-host-extra">
                <HostMetaChips
                    v-if="host.public_ipv4 || host.provider_label"
                    compact
                    class="wb-host-meta"
                    :public-ipv4="host.public_ipv4"
                    :provider-label="host.provider_label"
                    :provider-region="host.provider_region"
                />
                <HostStackChips
                    v-if="host.stack"
                    class="wb-host-stack"
                    :class="{ 'wb-host-stack--warn': hasStackWarnings }"
                    :stack="host.stack"
                    :stack-warnings="host.stack_warnings"
                />
                <p
                    v-if="host.agent_version"
                    class="wb-host-agent numeric"
                    :class="{ 'wb-host-agent--old': host.agent_outdated }"
                >
                    {{ t('Agent') }} v{{ host.agent_version }}
                </p>
            </div>
        </template>

        <div v-else class="wb-host-offline">
            <p class="wb-host-offline-title">{{ t('Offline') }}</p>
            <p v-if="seenAgo" class="wb-host-offline-since numeric">
                {{ t('Last seen :ago ago', { ago: seenAgo }) }}
            </p>
        </div>
    </li>
</template>

<style scoped>
.wb-host-card {
    --fs: var(--wb-host-name, 0.95rem);
    display: flex;
    flex-direction: column;
    gap: 0.35em;
    min-width: 0;
    min-height: 0;
    overflow: hidden;
    padding: 0.5em 0.6em;
    list-style: none;
    background: color-mix(in oklch, var(--card) 92%, transparent);
    border: 1px solid var(--border);
    border-radius: 0.35rem;
    container-type: size;
    container-name: host;
}

.wb-host-card--down {
    background: color-mix(in oklch, var(--danger) 22%, var(--card));
    border-color: var(--danger);
    animation: wb-pulse 1.5s ease-in-out infinite;
}

.wb-host-card--warn {
    background: color-mix(in oklch, var(--warning) 18%, var(--card));
    border-color: color-mix(in oklch, var(--warning) 65%, var(--border));
}

.wb-host-head {
    display: flex;
    flex-shrink: 0;
    gap: 0.4em;
    align-items: center;
    min-width: 0;
}

.wb-host-name {
    flex: 1;
    margin: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    font-size: var(--fs);
    font-weight: 700;
    white-space: nowrap;
}

.wb-host-seen {
    flex-shrink: 0;
    font-size: calc(var(--fs) * 0.7);
    color: var(--muted-foreground);
}

.wb-host-chip {
    flex-shrink: 0;
    padding: 0.1em 0.4em;
    font-size: calc(var(--fs) * 0.65);
    font-weight: 800;
    line-height: 1.2;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    border-radius: 0.2rem;
}

.wb-host-chip--ok {
    color: color-mix(in oklch, var(--success) 25%, white);
    background: color-mix(in oklch, var(--success) 55%, transparent);
}

.wb-host-chip--down {
    color: white;
    background: var(--danger);
}

.wb-host-chip--warn {
    color: color-mix(in oklch, var(--warning) 15%, #111);
    background: var(--warning);
}

/* Metrics take all the room the tile has: rows stretch, sparklines grow with them. */
.wb-host-metrics {
    display: grid;
    flex: 1 1 auto;
    grid-auto-rows: minmax(1.4em, 1fr);
    gap: 0.3em;
    min-height: 0;
    margin: 0;
    padding: 0;
    list-style: none;
}

.wb-host-metric {
    --tone: var(--muted-foreground);
    display: grid;
    grid-template-columns: 2.6em minmax(0, 1fr) 3.6em;
    gap: 0.45em;
    align-items: center;
    min-height: 0;
}

.wb-host-metric[data-tone='neutral'] {
    --tone: var(--chart-2);
}

.wb-host-metric[data-tone='warning'] {
    --tone: var(--warning);
}

.wb-host-metric[data-tone='danger'] {
    --tone: var(--danger);
}

.wb-host-metric-label {
    font-size: calc(var(--fs) * 0.7);
    font-weight: 600;
    color: var(--muted-foreground);
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.wb-host-metric-val {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    font-size: calc(var(--fs) * 1.15);
    font-weight: 800;
    line-height: 1;
    color: var(--foreground);
}

.wb-host-metric[data-tone='warning'] .wb-host-metric-val,
.wb-host-metric[data-tone='danger'] .wb-host-metric-val {
    color: var(--tone);
}

.wb-host-metric-sub {
    margin-top: 0.15em;
    font-size: 0.5em;
    font-weight: 600;
    color: var(--warning);
    white-space: nowrap;
}

:deep(.wb-host-spark) {
    align-self: stretch;
    height: auto;
    min-height: 1.3em;
}

.wb-host-disk-bar {
    position: relative;
    display: flex;
    align-items: center;
    height: min(1.4em, 100%);
    overflow: hidden;
    background: color-mix(in oklch, var(--muted) 45%, transparent);
    border: 1px solid color-mix(in oklch, var(--border) 50%, transparent);
    border-radius: 0.2rem;
}

.wb-host-disk-fill {
    position: absolute;
    inset: 0 auto 0 0;
    background: color-mix(in oklch, var(--tone) 55%, transparent);
}

.wb-host-disk-bytes {
    position: relative;
    padding: 0 0.4em;
    overflow: hidden;
    font-size: calc(var(--fs) * 0.62);
    color: var(--foreground);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.wb-host-alert {
    flex-shrink: 0;
    margin: 0;
    overflow: hidden;
    font-size: calc(var(--fs) * 0.68);
    font-weight: 600;
    color: var(--warning);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.wb-host-alert--down {
    color: var(--danger);
}

/* Secondary info only when the tile is tall enough; stack warnings (EOL) win a slot earlier. */
.wb-host-extra {
    display: none;
    flex-shrink: 0;
    flex-wrap: wrap;
    gap: 0.25em 0.5em;
    align-items: center;
    font-size: calc(var(--fs) * 0.62);
}

.wb-host-extra > * {
    display: none;
}

@container host (min-height: 190px) {
    .wb-host-extra,
    .wb-host-extra > .wb-host-stack--warn {
        display: flex;
    }
}

@container host (min-height: 240px) {
    .wb-host-extra > * {
        display: flex;
    }
}

.wb-host-meta,
.wb-host-stack {
    font-size: inherit;
}

.wb-host-meta :deep(.chip),
.wb-host-stack :deep(.chip) {
    padding: 0.06em 0.3em;
    font-size: inherit;
}

.wb-host-agent {
    margin: 0;
    color: var(--muted-foreground);
}

.wb-host-agent--old {
    font-weight: 700;
    color: var(--warning);
}

.wb-host-offline {
    display: flex;
    flex: 1;
    flex-direction: column;
    justify-content: center;
    gap: 0.2em;
}

.wb-host-offline-title {
    margin: 0;
    font-size: calc(var(--fs) * 1.3);
    font-weight: 800;
    color: var(--danger);
    text-transform: uppercase;
}

.wb-host-offline-since {
    margin: 0;
    font-size: calc(var(--fs) * 0.75);
    color: color-mix(in oklch, var(--danger) 40%, var(--foreground));
}

/* Many servers on a small screen: one line of numbers, no charts. */
@container host (max-height: 130px) {
    .wb-host-metrics {
        grid-template-columns: repeat(auto-fit, minmax(4.5em, 1fr));
        grid-auto-rows: auto;
        align-content: center;
    }

    .wb-host-metric {
        grid-template-columns: auto auto;
        gap: 0.3em;
        justify-content: start;
        align-items: baseline;
    }

    .wb-host-metric :deep(.wb-host-spark),
    .wb-host-disk-bar,
    .wb-host-metric-sub {
        display: none;
    }

    .wb-host-metric-val {
        font-size: var(--fs);
    }
}

@keyframes wb-pulse {
    0%,
    100% {
        filter: brightness(1);
    }

    50% {
        filter: brightness(1.12);
    }
}
</style>
