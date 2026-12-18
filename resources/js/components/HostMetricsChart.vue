<script setup lang="ts">
import { computed, ref } from 'vue';
import { t } from '@/lib/i18n';

export type HostMetricPoint = {
    at: string;
    cpu: number | null;
    mem: number | null;
    disk: number | null;
    load?: number | null;
};

type SeriesKey = 'cpu' | 'mem' | 'load' | 'disk';

const props = defineProps<{
    points: HostMetricPoint[];
    hours: number;
    endAt: string;
    /** Alert limits drawn as dashed lines. */
    alerts?: {
        cpu_pct: number;
        mem_pct: number;
        disk_pct: number;
        load_1m?: number | null;
    } | null;
}>();

const W = 600;
const H = 96;
const PAD = 6;

const hover = ref<number | null>(null);

const extent = computed(() => {
    const end = Date.parse(props.endAt);

    return { start: end - props.hours * 3600 * 1000, end };
});

const hasLoad = computed(() => props.points.some((p) => p.load != null));

const defs = computed(() => {
    const list: {
        key: SeriesKey;
        label: string;
        color: string;
        unit: string;
        threshold: number | null;
    }[] = [
        {
            key: 'cpu',
            label: t('CPU'),
            color: 'var(--chart-1, var(--primary))',
            unit: '%',
            threshold: props.alerts?.cpu_pct ?? null,
        },
        {
            key: 'mem',
            label: t('RAM'),
            color: 'var(--chart-2, var(--success))',
            unit: '%',
            threshold: props.alerts?.mem_pct ?? null,
        },
    ];

    if (hasLoad.value) {
        list.push({
            key: 'load',
            label: t('Load'),
            color: 'var(--chart-3, var(--warning))',
            unit: '',
            threshold: props.alerts?.load_1m ?? null,
        });
    }

    list.push({
        key: 'disk',
        label: t('Disk'),
        color: 'var(--chart-4, var(--muted-foreground))',
        unit: '%',
        threshold: props.alerts?.disk_pct ?? null,
    });

    return list;
});

function values(key: SeriesKey): (number | null)[] {
    return props.points.map((p) => p[key] ?? null);
}

function scaleMax(key: SeriesKey, threshold: number | null): number {
    if (key !== 'load') {
        return 100;
    }

    const peak = Math.max(0, ...values(key).map((v) => v ?? 0), threshold ?? 0);

    return Math.max(1, Math.ceil(peak * 1.15 * 10) / 10);
}

function x(i: number): number {
    const n = Math.max(props.points.length - 1, 1);

    return (i / n) * W;
}

const charts = computed(() =>
    defs.value.map((d) => {
        const vals = values(d.key);
        const max = scaleMax(d.key, d.threshold);
        const y = (v: number) =>
            H - PAD - (Math.min(max, Math.max(0, v)) / max) * (H - PAD * 2);

        const lines: string[] = [];
        const areas: string[] = [];
        let run: { i: number; v: number }[] = [];

        const flush = () => {
            if (run.length) {
                const pts = run.map(
                    (p) => `${x(p.i).toFixed(1)} ${y(p.v).toFixed(1)}`,
                );
                lines.push(`M${pts.join(' L')}`);
                areas.push(
                    `M${x(run[0].i).toFixed(1)} ${H} L${pts.join(' L')} L${x(run[run.length - 1].i).toFixed(1)} ${H} Z`,
                );
            }

            run = [];
        };

        vals.forEach((v, i) => {
            if (v === null) {
                flush();
            } else {
                run.push({ i, v });
            }
        });
        flush();

        const present = vals.filter((v): v is number => v !== null);
        const avg = present.length
            ? present.reduce((a, b) => a + b, 0) / present.length
            : null;

        return {
            ...d,
            vals,
            line: lines.join(' '),
            area: areas.join(' '),
            thresholdY: d.threshold === null ? null : y(d.threshold),
            avg,
            peak: present.length ? Math.max(...present) : null,
            last: [...vals].reverse().find((v) => v !== null) ?? null,
            y,
        };
    }),
);

const fmt = (v: number | null, unit: string, key: SeriesKey) =>
    v === null
        ? '—'
        : key === 'load'
          ? v.toFixed(2)
          : `${Math.round(v)}${unit}`;

function onMove(event: PointerEvent) {
    const el = event.currentTarget as HTMLElement;
    const rect = el.getBoundingClientRect();
    const ratio = Math.min(
        1,
        Math.max(0, (event.clientX - rect.left) / rect.width),
    );

    hover.value = Math.round(ratio * Math.max(props.points.length - 1, 1));
}

const hoverPoint = computed(() =>
    hover.value === null ? null : (props.points[hover.value] ?? null),
);

const hoverPct = computed(() =>
    hover.value === null
        ? 0
        : (hover.value / Math.max(props.points.length - 1, 1)) * 100,
);

const hoverLabel = computed(() => {
    if (!hoverPoint.value) {
        return null;
    }

    const d = new Date(hoverPoint.value.at);

    return props.hours > 48
        ? d.toLocaleString(undefined, {
              month: 'short',
              day: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : d.toLocaleTimeString(undefined, {
              hour: '2-digit',
              minute: '2-digit',
          });
});

const xLabels = computed(() => {
    const { start, end } = extent.value;
    const long = props.hours > 48;

    return [0, 0.25, 0.5, 0.75, 1].map((r) => {
        const d = new Date(start + (end - start) * r);

        return long
            ? d.toLocaleDateString(undefined, {
                  month: 'short',
                  day: 'numeric',
              })
            : d.toLocaleTimeString(undefined, {
                  hour: '2-digit',
                  minute: '2-digit',
              });
    });
});
</script>

<template>
    <div
        class="grid gap-3 sm:grid-cols-2"
        role="group"
        :aria-label="t('Server load (CPU, RAM, disk)')"
        @pointerleave="hover = null"
    >
        <figure
            v-for="c in charts"
            :key="c.key"
            class="min-w-0 rounded-lg border bg-card/40 p-3"
        >
            <figcaption class="mb-1 flex items-baseline justify-between gap-2">
                <span class="flex items-center gap-1.5 text-xs font-medium">
                    <span
                        class="inline-block size-2 rounded-full"
                        :style="{ backgroundColor: c.color }"
                        aria-hidden="true"
                    />
                    {{ c.label }}
                </span>
                <span class="numeric text-lg font-semibold tabular-nums">
                    {{
                        fmt(
                            hover !== null ? (c.vals[hover] ?? null) : c.last,
                            c.unit,
                            c.key,
                        )
                    }}
                </span>
            </figcaption>

            <div
                class="relative h-24 cursor-crosshair touch-none"
                @pointermove="onMove"
            >
                <svg
                    :viewBox="`0 0 ${W} ${H}`"
                    preserveAspectRatio="none"
                    class="size-full overflow-visible"
                    role="img"
                    :aria-label="`${c.label} ${fmt(c.last, c.unit, c.key)}`"
                >
                    <defs>
                        <linearGradient
                            :id="`hmc-${c.key}`"
                            x1="0"
                            y1="0"
                            x2="0"
                            y2="1"
                        >
                            <stop
                                offset="0%"
                                :stop-color="c.color"
                                stop-opacity="0.35"
                            />
                            <stop
                                offset="100%"
                                :stop-color="c.color"
                                stop-opacity="0.02"
                            />
                        </linearGradient>
                    </defs>
                    <line
                        v-for="g in [0.25, 0.5, 0.75]"
                        :key="g"
                        x1="0"
                        :x2="W"
                        :y1="H * g"
                        :y2="H * g"
                        class="stroke-border/50"
                        stroke-width="1"
                        vector-effect="non-scaling-stroke"
                    />
                    <path
                        v-if="c.area"
                        :d="c.area"
                        :fill="`url(#hmc-${c.key})`"
                    />
                    <path
                        v-if="c.line"
                        :d="c.line"
                        fill="none"
                        :stroke="c.color"
                        stroke-width="2"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                        vector-effect="non-scaling-stroke"
                    />
                    <line
                        v-if="c.thresholdY !== null"
                        x1="0"
                        :x2="W"
                        :y1="c.thresholdY"
                        :y2="c.thresholdY"
                        class="stroke-danger/70"
                        stroke-width="1"
                        stroke-dasharray="4 4"
                        vector-effect="non-scaling-stroke"
                    />
                </svg>

                <template v-if="hover !== null && hoverPoint">
                    <div
                        class="pointer-events-none absolute inset-y-0 w-px bg-foreground/40"
                        :style="{ left: `${hoverPct}%` }"
                    />
                    <span
                        v-if="c.vals[hover] != null"
                        class="pointer-events-none absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-background"
                        :style="{
                            left: `${hoverPct}%`,
                            top: `${(c.y(c.vals[hover] as number) / H) * 100}%`,
                            backgroundColor: c.color,
                        }"
                    />
                    <span
                        class="pointer-events-none absolute -top-1 rounded bg-popover px-1.5 py-0.5 text-[10px] whitespace-nowrap text-popover-foreground shadow ring-1 ring-border"
                        :style="{
                            left: `${hoverPct}%`,
                            transform:
                                hoverPct > 70
                                    ? 'translateX(-100%)'
                                    : 'translateX(6px)',
                        }"
                    >
                        {{ hoverLabel }}
                    </span>
                </template>
            </div>

            <div
                class="mt-1 flex justify-between text-[10px] text-muted-foreground"
                aria-hidden="true"
            >
                <span v-for="(l, i) in xLabels" :key="i">{{ l }}</span>
            </div>
            <p class="mt-1 text-[11px] text-muted-foreground tabular-nums">
                {{ t('avg') }} {{ fmt(c.avg, c.unit, c.key) }} · {{ t('max') }}
                {{ fmt(c.peak, c.unit, c.key) }}
            </p>
        </figure>
    </div>
</template>
