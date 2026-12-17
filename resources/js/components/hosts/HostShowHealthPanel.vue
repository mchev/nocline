<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Box, Cog, HardDrive, HeartPulse } from '@lucide/vue';
import { computed } from 'vue';
import CheckController from '@/actions/App/Modules/Checks/Http/Controllers/CheckController';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import { Button } from '@/components/ui/button';
import { durationBetween, formatDuration } from '@/lib/duration';
import { formatBytes, formatGiB, formatRate } from '@/lib/formatBytes';
import { t } from '@/lib/i18n';

export type HostWorkloadRow = {
    id: number;
    type: 'service' | 'container';
    name: string;
    status: string;
    enabled: boolean;
    error: string | null;
    since: string | null;
    detail: string | null;
};

type ProcessRow = {
    pid: number;
    name: string;
    cpu_pct: number;
    mem_bytes: number;
};

export type HostHealthPayload = {
    reported_at: string | null;
    cpu_cores: number | null;
    uptime_sec: number | null;
    workloads: HostWorkloadRow[];
    disks: {
        mount: string;
        fs?: string;
        used_pct: number;
        used_bytes?: number;
        total_bytes?: number;
        inodes_pct?: number;
    }[];
    top_processes: {
        at: string;
        reason: 'cpu' | 'mem';
        cpu: ProcessRow[];
        mem: ProcessRow[];
    } | null;
    gauges: {
        swap_pct: number | null;
        iowait_pct: number | null;
        net_rx_bytes_per_sec: number | null;
        net_tx_bytes_per_sec: number | null;
    };
};

const props = defineProps<{
    health: HostHealthPayload;
    canManage: boolean;
}>();

const services = computed(() =>
    props.health.workloads.filter((w) => w.type === 'service'),
);
const containers = computed(() =>
    props.health.workloads.filter((w) => w.type === 'container'),
);
const failing = computed(
    () =>
        props.health.workloads.filter((w) => w.enabled && w.status === 'down')
            .length,
);

const gauges = computed(() =>
    [
        {
            label: t('Swap'),
            value:
                props.health.gauges.swap_pct === null
                    ? null
                    : `${Math.round(props.health.gauges.swap_pct)} %`,
            warn: (props.health.gauges.swap_pct ?? 0) >= 50,
        },
        {
            label: t('Disk wait'),
            value:
                props.health.gauges.iowait_pct === null
                    ? null
                    : `${props.health.gauges.iowait_pct.toFixed(1)} %`,
            warn: (props.health.gauges.iowait_pct ?? 0) >= 20,
        },
        {
            label: t('Network in'),
            value:
                props.health.gauges.net_rx_bytes_per_sec === null
                    ? null
                    : formatRate(props.health.gauges.net_rx_bytes_per_sec),
            warn: false,
        },
        {
            label: t('Network out'),
            value:
                props.health.gauges.net_tx_bytes_per_sec === null
                    ? null
                    : formatRate(props.health.gauges.net_tx_bytes_per_sec),
            warn: false,
        },
    ].filter((g) => g.value !== null),
);

function dotStatus(row: HostWorkloadRow): 'up' | 'down' | 'unknown' {
    if (!row.enabled) {
        return 'unknown';
    }

    return row.status === 'up' || row.status === 'down'
        ? row.status
        : 'unknown';
}

function toggle(row: HostWorkloadRow) {
    router.post(
        CheckController.bulk.url(),
        { ids: [row.id], action: row.enabled ? 'disable' : 'enable' },
        { preserveScroll: true },
    );
}

function diskTone(pct: number): string {
    if (pct >= 90) {
        return 'bg-danger';
    }

    return pct >= 80 ? 'bg-warning' : 'bg-primary';
}

const topAt = computed(() =>
    props.health.top_processes
        ? new Date(props.health.top_processes.at).toLocaleString()
        : '',
);
</script>

<template>
    <section class="surface p-5" aria-labelledby="host-health-heading">
        <header class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2
                id="host-health-heading"
                class="flex items-center gap-2 text-sm font-semibold"
            >
                <HeartPulse class="size-4 text-primary" aria-hidden="true" />
                {{ t('System health') }}
                <span v-if="failing" class="chip text-danger">
                    {{ t(':count failing', { count: failing }) }}
                </span>
            </h2>
            <p
                v-if="health.reported_at"
                class="flex flex-wrap gap-x-3 text-xs text-muted-foreground"
            >
                <span v-if="health.cpu_cores">
                    {{ t(':count CPU cores', { count: health.cpu_cores }) }}
                </span>
                <span v-if="health.uptime_sec">
                    {{
                        t('Up for :duration', {
                            duration: formatDuration(health.uptime_sec),
                        })
                    }}
                </span>
                <span>
                    {{
                        t('Updated :ago ago', {
                            ago: durationBetween(health.reported_at),
                        })
                    }}
                </span>
            </p>
        </header>

        <p v-if="!health.reported_at" class="text-sm text-muted-foreground">
            {{
                t(
                    'Update the agent on this server to see its services, containers and disks here.',
                )
            }}
        </p>

        <div v-else class="space-y-5">
            <dl
                v-if="gauges.length"
                class="grid grid-cols-2 gap-3 sm:grid-cols-4"
            >
                <div
                    v-for="g in gauges"
                    :key="g.label"
                    class="rounded-md border px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">{{ g.label }}</dt>
                    <dd
                        class="font-semibold tabular-nums"
                        :class="{ 'text-warning': g.warn }"
                    >
                        {{ g.value }}
                    </dd>
                </div>
            </dl>

            <div
                v-for="group in [
                    {
                        key: 'service',
                        rows: services,
                        icon: Cog,
                        title: t('Services'),
                    },
                    {
                        key: 'container',
                        rows: containers,
                        icon: Box,
                        title: t('Containers'),
                    },
                ]"
                :key="group.key"
            >
                <template v-if="group.rows.length">
                    <h3
                        class="mb-2 flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        <component
                            :is="group.icon"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        {{ group.title }}
                    </h3>
                    <ul class="divide-y divide-border" role="list">
                        <li
                            v-for="row in group.rows"
                            :key="row.id"
                            class="flex flex-wrap items-center gap-3 py-2"
                        >
                            <StatusDot
                                :status="dotStatus(row)"
                                :pulse="row.enabled && row.status === 'down'"
                            />
                            <div class="min-w-0 flex-1">
                                <Link
                                    :href="CheckController.show.url(row.id)"
                                    class="truncate font-medium hover:underline"
                                    :class="{
                                        'text-muted-foreground': !row.enabled,
                                    }"
                                >
                                    {{ row.name }}
                                </Link>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    <template v-if="!row.enabled">
                                        {{ t('Not watched') }}
                                    </template>
                                    <template
                                        v-else-if="
                                            row.status === 'down' && row.error
                                        "
                                    >
                                        <span class="text-danger">{{
                                            row.error
                                        }}</span>
                                        <template v-if="row.since">
                                            ·
                                            {{
                                                t('for :duration', {
                                                    duration: durationBetween(
                                                        row.since,
                                                    ),
                                                })
                                            }}
                                        </template>
                                    </template>
                                    <template v-else>
                                        {{ row.detail }}
                                    </template>
                                </p>
                            </div>
                            <Button
                                v-if="canManage"
                                size="sm"
                                variant="ghost"
                                @click="toggle(row)"
                            >
                                {{ row.enabled ? t('Ignore') : t('Watch') }}
                            </Button>
                        </li>
                    </ul>
                </template>
            </div>

            <div v-if="health.disks.length">
                <h3
                    class="mb-2 flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    <HardDrive class="size-3.5" aria-hidden="true" />
                    {{ t('Disks') }}
                </h3>
                <ul class="space-y-2" role="list">
                    <li v-for="disk in health.disks" :key="disk.mount">
                        <div
                            class="flex items-baseline justify-between gap-3 text-sm"
                        >
                            <span class="truncate font-mono text-xs">
                                {{ disk.mount }}
                            </span>
                            <span
                                class="shrink-0 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatGiB(disk.used_bytes) }} /
                                {{ formatGiB(disk.total_bytes) }}
                                · {{ Math.round(disk.used_pct) }} %
                                <template v-if="(disk.inodes_pct ?? 0) >= 80">
                                    ·
                                    <span class="text-warning">
                                        {{
                                            t('inodes :pct %', {
                                                pct: Math.round(
                                                    disk.inodes_pct ?? 0,
                                                ),
                                            })
                                        }}
                                    </span>
                                </template>
                            </span>
                        </div>
                        <div
                            class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                            role="meter"
                            :aria-valuenow="Math.round(disk.used_pct)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="disk.mount"
                        >
                            <div
                                class="h-full rounded-full"
                                :class="diskTone(disk.used_pct)"
                                :style="{
                                    width: `${Math.min(100, disk.used_pct)}%`,
                                }"
                            />
                        </div>
                    </li>
                </ul>
            </div>

            <div v-if="health.top_processes">
                <h3
                    class="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    {{ t('Busiest processes') }}
                </h3>
                <p class="mb-2 text-xs text-muted-foreground">
                    {{
                        health.top_processes.reason === 'cpu'
                            ? t('Captured during the last CPU peak (:at).', {
                                  at: topAt,
                              })
                            : t('Captured during the last memory peak (:at).', {
                                  at: topAt,
                              })
                    }}
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <table class="w-full text-sm">
                        <caption class="sr-only">
                            {{
                                t('CPU')
                            }}
                        </caption>
                        <thead>
                            <tr class="text-left text-xs text-muted-foreground">
                                <th class="font-medium">{{ t('Process') }}</th>
                                <th class="text-right font-medium">CPU</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in health.top_processes.cpu"
                                :key="`cpu-${p.pid}`"
                            >
                                <td class="truncate py-0.5 font-mono text-xs">
                                    {{ p.name }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ p.cpu_pct.toFixed(0) }} %
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <table class="w-full text-sm">
                        <caption class="sr-only">
                            {{
                                t('RAM')
                            }}
                        </caption>
                        <thead>
                            <tr class="text-left text-xs text-muted-foreground">
                                <th class="font-medium">{{ t('Process') }}</th>
                                <th class="text-right font-medium">
                                    {{ t('RAM') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in health.top_processes.mem"
                                :key="`mem-${p.pid}`"
                            >
                                <td class="truncate py-0.5 font-mono text-xs">
                                    {{ p.name }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ formatBytes(p.mem_bytes) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</template>
