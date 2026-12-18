<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AgentUpdateDialog from '@/components/AgentUpdateDialog.vue';
import HostMetaChips from '@/components/HostMetaChips.vue';
import HostStackChips from '@/components/HostStackChips.vue';
import HostVitals from '@/components/HostVitals.vue';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import { hostStatus } from '@/lib/hostSummary';
import type { HostMetricAlertLimits } from '@/lib/hostSummary';
import { t } from '@/lib/i18n';
import { wallboardAgo } from '@/lib/wallboardLayout';

export type HostMetrics = {
    cpu: (number | null)[];
    mem: (number | null)[];
    disk: (number | null)[];
    cpu_now: number | null;
    mem_now: number | null;
    disk_now: number | null;
    disk_used_bytes?: number | null;
    disk_total_bytes?: number | null;
    /** Highest 5 s CPU sample of each minute. */
    cpu_max?: (number | null)[];
    cpu_peak?: number | null;
    load?: (number | null)[];
    load_now?: number | null;
};

const props = withDefaults(
    defineProps<{
        name: string;
        online: boolean;
        enrolled?: boolean;
        metrics: HostMetrics;
        agentVersion?: string | null;
        agentOutdated?: boolean;
        lastSeenAt?: string | null;
        compact?: boolean;
        detailHref?: string | null;
        accentColor?: string | null;
        publicIpv4?: string | null;
        providerLabel?: string | null;
        hostId?: number | null;
        /** When true, the “update available” badge opens a modal with the curl command. */
        updateCommandEnabled?: boolean;
        showAgentVersionBadge?: boolean;
        metricAlerts?: HostMetricAlertLimits | null;
        /** Services / containers reported down by the agent. */
        workloadsDown?: string[];
        resourceAlertActive?: boolean;
        resourceAlertMessage?: string | null;
        rebootRequired?: boolean;
        rebootRequiredMessage?: string | null;
        stack?: Record<string, string> | null;
        stackWarnings?: Record<string, string> | null;
    }>(),
    {
        compact: false,
        detailHref: null,
        accentColor: null,
        publicIpv4: null,
        providerLabel: null,
        hostId: null,
        updateCommandEnabled: false,
        showAgentVersionBadge: true,
        metricAlerts: null,
        workloadsDown: () => [],
        resourceAlertActive: false,
        resourceAlertMessage: null,
        rebootRequired: false,
        rebootRequiredMessage: null,
    },
);

const updateDialogOpen = ref(false);
const now = ref(Date.now());
let ticker: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    ticker = setInterval(() => (now.value = Date.now()), 15_000);
});
onBeforeUnmount(() => clearInterval(ticker));

function onUpdateBadgeClick() {
    if (props.updateCommandEnabled && props.hostId !== null) {
        updateDialogOpen.value = true;
    }
}

const status = computed(() =>
    hostStatus({
        online: props.online,
        enrolled: props.enrolled,
        resourceAlert: props.resourceAlertActive,
        rebootRequired: props.rebootRequired,
        workloadsDown: props.workloadsDown,
    }),
);

const showMetrics = computed(
    () => props.enrolled !== false && (props.online || !props.compact),
);

const lastSeenLabel = computed(() => {
    if (!props.lastSeenAt) {
        return t('No signal from the agent yet');
    }

    const sec = Math.max(
        0,
        Math.round((Date.now() - new Date(props.lastSeenAt).getTime()) / 1000),
    );

    if (sec < 60) {
        return t(':n s ago', { n: sec });
    }

    if (sec < 3600) {
        return t(':n min ago', { n: Math.floor(sec / 60) });
    }

    return t(':n h ago', { n: Math.floor(sec / 3600) });
});

const seenAgo = computed(() => wallboardAgo(props.lastSeenAt, now.value));
</script>

<template>
    <div class="contents">
        <article
            class="host-card flex flex-col surface"
            :class="{
                'gap-3 p-4': !compact,
                'gap-2 p-3': compact,
                'border-danger/40': status.down || status.dot === 'down',
                'border-warning/50': status.warn && status.dot !== 'down',
                'opacity-70': enrolled === false,
            }"
            :style="
                accentColor
                    ? { borderLeftWidth: '4px', borderLeftColor: accentColor }
                    : undefined
            "
        >
            <header class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <h3
                        class="flex items-center gap-2 truncate font-display font-semibold"
                        :class="compact ? 'text-sm' : 'text-base'"
                    >
                        <StatusDot
                            :status="status.dot"
                            :pulse="status.dot === 'down'"
                        />
                        <Link
                            v-if="detailHref"
                            :href="detailHref"
                            class="truncate hover:text-primary hover:underline"
                        >
                            {{ name }}
                        </Link>
                        <span v-else class="truncate">{{ name }}</span>
                    </h3>
                    <HostMetaChips
                        v-if="!compact && (publicIpv4 || providerLabel)"
                        class="mt-0.5"
                        compact
                        :public-ipv4="publicIpv4"
                        :provider-label="providerLabel"
                    />
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    <span
                        class="chip"
                        :class="{
                            'chip-success':
                                enrolled !== false && online && !status.warn,
                            'chip-danger':
                                enrolled !== false &&
                                (!online || status.dot === 'down'),
                            'chip-warning':
                                online && status.warn && status.dot !== 'down',
                        }"
                    >
                        {{ status.label }}
                    </span>
                    <span
                        v-if="seenAgo && online"
                        class="numeric text-xs text-muted-foreground"
                        :title="t('Last seen')"
                    >
                        {{ seenAgo }}
                    </span>
                    <button
                        v-if="
                            showAgentVersionBadge &&
                            agentVersion &&
                            agentOutdated &&
                            updateCommandEnabled &&
                            hostId
                        "
                        type="button"
                        class="chip cursor-pointer font-mono text-xs chip-warning tabular-nums underline-offset-2 hover:underline"
                        :aria-label="
                            t('Get command to update the agent on :name', {
                                name,
                            })
                        "
                        @click.stop="onUpdateBadgeClick"
                    >
                        {{ agentVersion }} · {{ t('Update') }}
                    </button>
                    <span
                        v-else-if="showAgentVersionBadge && agentVersion"
                        class="chip font-mono text-xs tabular-nums"
                        :class="{ 'chip-warning': agentOutdated }"
                        :title="t('Agent version')"
                    >
                        {{ agentVersion }}
                    </span>
                </div>
            </header>

            <HostMetaChips
                v-if="compact && (publicIpv4 || providerLabel)"
                compact
                class="px-0.5"
                :public-ipv4="publicIpv4"
                :provider-label="providerLabel"
            />

            <HostStackChips
                v-if="stack"
                class="px-0.5"
                :stack="stack"
                :stack-warnings="stackWarnings"
            />

            <p
                v-if="rebootRequired && rebootRequiredMessage"
                class="text-xs text-pretty text-warning"
                role="status"
            >
                {{ rebootRequiredMessage }}
            </p>

            <div
                v-if="!showMetrics"
                class="flex flex-col gap-2 rounded-md border border-dashed border-border/80 bg-muted/20 px-3 py-2.5 text-sm"
            >
                <p class="text-pretty text-muted-foreground">
                    {{ lastSeenLabel }}
                </p>
                <Link
                    v-if="detailHref"
                    :href="detailHref"
                    class="w-fit text-sm font-medium text-primary underline-offset-4 hover:underline"
                >
                    {{ t('Open server') }}
                </Link>
            </div>

            <HostVitals
                v-else
                class="host-vitals"
                :metrics="metrics"
                :metric-alerts="metricAlerts"
                :workloads-down="online ? workloadsDown : []"
                :resource-alert-message="
                    resourceAlertActive && online ? resourceAlertMessage : null
                "
            />

            <footer
                v-if="$slots.actions"
                class="mt-auto -mb-1 flex flex-wrap items-center gap-1 border-t pt-2"
            >
                <slot name="actions" />
            </footer>
        </article>

        <AgentUpdateDialog
            v-if="hostId && updateCommandEnabled"
            :open="updateDialogOpen"
            :host-id="hostId"
            :host-name="name"
            :agent-version="agentVersion ?? null"
            @update:open="updateDialogOpen = $event"
        />
    </div>
</template>

<style scoped>
.host-card {
    container: host-card / inline-size;
}

.host-vitals {
    --fs: 0.85rem;
    --hv-row: 1.9em;
}
</style>
