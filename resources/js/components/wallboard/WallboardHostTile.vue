<script setup lang="ts">
import { computed } from 'vue';
import HostMetaChips from '@/components/HostMetaChips.vue';
import HostStackChips from '@/components/HostStackChips.vue';
import HostVitals from '@/components/HostVitals.vue';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import type { HostMetrics } from '@/components/HostCard.vue';
import { hostStatus } from '@/lib/hostSummary';
import { t } from '@/lib/i18n';
import { wallboardAgo } from '@/lib/wallboardLayout';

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

const resourceAlert = computed(
    () => props.host.resource_alert?.active === true,
);
const workloadsDown = computed(() => props.host.workloads_down ?? []);
const status = computed(() =>
    hostStatus({
        online: props.host.online,
        resourceAlert: resourceAlert.value,
        rebootRequired: props.host.reboot_required === true,
        workloadsDown: workloadsDown.value,
    }),
);
const hostWarn = computed(() => status.value.warn);
const statusDot = computed(() => status.value.dot);
const statusLabel = computed(() => status.value.label);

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
            <HostVitals
                :metrics="host.metrics"
                :metric-alerts="host.metric_alerts"
                :workloads-down="workloadsDown"
                :resource-alert-message="
                    resourceAlert ? host.resource_alert?.message : null
                "
            />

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
