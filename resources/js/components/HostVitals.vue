<script setup lang="ts">
import { computed } from 'vue';
import type { HostMetrics } from '@/components/HostCard.vue';
import Sparkline from '@/components/ui-kit/Sparkline.vue';
import { hostDiskParts } from '@/lib/hostDiskCaption';
import { hostMetricRows, percentTone } from '@/lib/hostSummary';
import type { HostMetricAlertLimits } from '@/lib/hostSummary';
import { t } from '@/lib/i18n';

/**
 * CPU / RAM / load sparklines, disk gauge and alert lines of a server.
 * Shared by the wallboard tile, the dashboard and the servers list; sized by `--fs` on a parent.
 */
const props = defineProps<{
    metrics: HostMetrics;
    metricAlerts?: HostMetricAlertLimits | null;
    workloadsDown?: string[];
    resourceAlertMessage?: string | null;
}>();

const rows = computed(() => hostMetricRows(props.metrics, props.metricAlerts));
const diskParts = computed(() => hostDiskParts(props.metrics));
const diskTone = computed(() =>
    percentTone(props.metrics.disk_now, props.metricAlerts?.disk_pct),
);
const diskFill = computed(() =>
    Math.min(100, Math.max(0, props.metrics.disk_now ?? 0)),
);
</script>

<template>
    <div class="hv">
        <ul class="hv-metrics" role="list">
            <li
                v-for="row in rows"
                :key="row.key"
                class="hv-metric"
                :data-tone="row.tone"
            >
                <span class="hv-label">{{ row.label }}</span>
                <Sparkline
                    subtle
                    class="hv-spark"
                    :values="row.series"
                    :peaks="row.peaks"
                    :max="row.max"
                    :threshold="row.threshold"
                    :tone="row.tone"
                    :label="`${row.label} ${row.display}`"
                />
                <span class="hv-val numeric">
                    {{ row.display }}
                    <small v-if="row.sub" class="hv-sub">{{ row.sub }}</small>
                </span>
            </li>
            <li class="hv-metric" :data-tone="diskTone">
                <span class="hv-label">{{ t('Disk') }}</span>
                <span
                    class="hv-disk"
                    role="meter"
                    :aria-valuenow="diskFill"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="t('Disk')"
                >
                    <span
                        class="hv-disk-fill"
                        :style="{ width: `${diskFill}%` }"
                    />
                    <span
                        v-if="diskParts.bytes"
                        class="hv-disk-bytes numeric"
                        >{{ diskParts.bytes }}</span
                    >
                </span>
                <span class="hv-val numeric">{{ diskParts.percent }}</span>
            </li>
        </ul>

        <p v-if="workloadsDown?.length" class="hv-alert hv-alert--down">
            {{ t('Down:') }} {{ workloadsDown.join(', ') }}
        </p>
        <p v-if="resourceAlertMessage" class="hv-alert">
            {{ resourceAlertMessage }}
        </p>
    </div>
</template>

<style scoped>
.hv {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 0.35em;
    min-height: 0;
    font-size: var(--fs, 0.85rem);
}

/* Metrics take all the room the tile has: rows stretch, sparklines grow with them. */
.hv-metrics {
    display: grid;
    flex: 1 1 auto;
    grid-auto-rows: minmax(var(--hv-row, 1.4em), 1fr);
    gap: 0.3em;
    min-height: 0;
    margin: 0;
    padding: 0;
    list-style: none;
}

.hv-metric {
    --tone: var(--muted-foreground);
    display: grid;
    grid-template-columns: 2.6em minmax(0, 1fr) 3.6em;
    gap: 0.45em;
    align-items: center;
    min-height: 0;
}

.hv-metric[data-tone='neutral'] {
    --tone: var(--chart-2);
}

.hv-metric[data-tone='warning'] {
    --tone: var(--warning);
}

.hv-metric[data-tone='danger'] {
    --tone: var(--danger);
}

.hv-label {
    font-size: 0.7em;
    font-weight: 600;
    color: var(--muted-foreground);
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.hv-val {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    font-size: 1.15em;
    font-weight: 800;
    line-height: 1;
    color: var(--foreground);
}

.hv-metric[data-tone='warning'] .hv-val,
.hv-metric[data-tone='danger'] .hv-val {
    color: var(--tone);
}

.hv-sub {
    margin-top: 0.15em;
    font-size: 0.5em;
    font-weight: 600;
    color: var(--warning);
    white-space: nowrap;
}

:deep(.hv-spark) {
    align-self: stretch;
    height: auto;
    min-height: 1.3em;
}

.hv-disk {
    position: relative;
    display: flex;
    align-items: center;
    height: min(1.4em, 100%);
    overflow: hidden;
    background: color-mix(in oklch, var(--muted) 45%, transparent);
    border: 1px solid color-mix(in oklch, var(--border) 50%, transparent);
    border-radius: 0.2rem;
}

.hv-disk-fill {
    position: absolute;
    inset: 0 auto 0 0;
    background: color-mix(in oklch, var(--tone) 55%, transparent);
}

.hv-disk-bytes {
    position: relative;
    padding: 0 0.4em;
    overflow: hidden;
    font-size: 0.62em;
    color: var(--foreground);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hv-alert {
    flex-shrink: 0;
    margin: 0;
    overflow: hidden;
    font-size: 0.68em;
    font-weight: 600;
    color: var(--warning);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hv-alert--down {
    color: var(--danger);
}

/* Many servers on a small wallboard: one line of numbers, no charts. */
@container host (max-height: 130px) {
    .hv-metrics {
        grid-template-columns: repeat(auto-fit, minmax(4.5em, 1fr));
        grid-auto-rows: auto;
        align-content: center;
    }

    .hv-metric {
        grid-template-columns: auto auto;
        gap: 0.3em;
        justify-content: start;
        align-items: baseline;
    }

    .hv-metric :deep(.hv-spark),
    .hv-disk,
    .hv-sub {
        display: none;
    }

    .hv-val {
        font-size: 1em;
    }
}
</style>
