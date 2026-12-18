<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import HostMetricsChart, {
    type HostMetricPoint,
} from '@/components/HostMetricsChart.vue';
import { t } from '@/lib/i18n';

defineProps<{
    enrolled: boolean;
    chartHours: number;
    chartLoading: boolean;
    chartPoints: HostMetricPoint[];
    chartEndAt: string;
    alerts?: {
        cpu_pct: number;
        mem_pct: number;
        disk_pct: number;
        load_1m?: number | null;
    } | null;
}>();

const emit = defineEmits<{
    hoursChange: [hours: number];
}>();

const ranges = [
    { hours: 1, label: '1 h' },
    { hours: 6, label: '6 h' },
    { hours: 24, label: '24 h' },
    { hours: 168, label: '7 d' },
    { hours: 720, label: '30 d' },
];
</script>

<template>
    <section
        v-if="enrolled"
        class="surface p-5"
        :aria-label="t('Server load (CPU, RAM, disk)')"
    >
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 text-sm font-semibold">
                {{ t('Server load (CPU, RAM, disk)') }}
                <span
                    v-if="chartHours <= 24"
                    class="chip text-[10px] chip-success"
                    :title="t('Refreshes automatically')"
                >
                    {{ t('Live') }}
                </span>
                <LoaderCircle
                    v-if="chartLoading"
                    class="size-3.5 animate-spin text-muted-foreground"
                    aria-hidden="true"
                />
            </h2>
            <div
                class="inline-flex rounded-md border p-0.5"
                role="group"
                :aria-label="t('Range')"
            >
                <button
                    v-for="r in ranges"
                    :key="r.hours"
                    type="button"
                    class="rounded px-2.5 py-1 text-xs font-medium transition-colors"
                    :class="
                        chartHours === r.hours
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="chartHours === r.hours"
                    @click="emit('hoursChange', r.hours)"
                >
                    {{ r.label }}
                </button>
            </div>
        </div>

        <HostMetricsChart
            :points="chartPoints"
            :hours="chartHours"
            :end-at="chartEndAt"
            :alerts="alerts"
        />
        <p
            v-if="!chartLoading && chartPoints.length === 0"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            {{
                t(
                    'No metrics yet — data appears a few minutes after the agent connects.',
                )
            }}
        </p>
    </section>
</template>
