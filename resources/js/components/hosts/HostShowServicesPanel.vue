<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Link2, Search, Unlink } from '@lucide/vue';
import { computed, ref } from 'vue';
import CheckController from '@/actions/App/Modules/Checks/Http/Controllers/CheckController';
import HostLinkMonitorsDialog from '@/components/hosts/HostLinkMonitorsDialog.vue';
import EmptyState from '@/components/ui-kit/EmptyState.vue';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { checkTypeLabel } from '@/lib/checks';
import { t } from '@/lib/i18n';

export type LinkedCheckRow = {
    id: number;
    name: string;
    type: string;
    target: string;
    status: string;
    enabled: boolean;
};

export type AttachableCheckRow = {
    id: number;
    name: string;
    type: string;
    target?: string | null;
};

const props = defineProps<{
    linkedChecks: LinkedCheckRow[];
    attachableChecks: AttachableCheckRow[];
    canManage: boolean;
    processing?: boolean;
}>();

const emit = defineEmits<{
    attach: [ids: number[]];
    detach: [check: LinkedCheckRow];
}>();

const linkOpen = ref(false);
const query = ref('');
const onlyFailing = ref(false);

const isFailing = (c: LinkedCheckRow) =>
    c.enabled && (c.status === 'down' || c.status === 'degraded');

const failingCount = computed(
    () => props.linkedChecks.filter(isFailing).length,
);

const visible = computed(() => {
    const q = query.value.trim().toLowerCase();

    return props.linkedChecks
        .filter(
            (c) =>
                (!onlyFailing.value || isFailing(c)) &&
                (q === '' ||
                    c.name.toLowerCase().includes(q) ||
                    (c.target ?? '').toLowerCase().includes(q)),
        )
        .sort(
            (a, b) =>
                Number(isFailing(b)) - Number(isFailing(a)) ||
                a.name.localeCompare(b.name),
        );
});

function dotStatus(c: LinkedCheckRow) {
    if (!c.enabled) {
        return 'unknown' as const;
    }

    return c.status === 'degraded'
        ? ('warning' as const)
        : (c.status as 'up' | 'down' | 'unknown');
}

function onAttach(ids: number[]) {
    emit('attach', ids);
    linkOpen.value = false;
}
</script>

<template>
    <section class="surface p-5" aria-labelledby="host-services-heading">
        <header class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2
                id="host-services-heading"
                class="flex items-center gap-2 text-sm font-semibold"
            >
                {{ t('Monitors linked to this server') }}
                <span class="chip">{{ linkedChecks.length }}</span>
                <span v-if="failingCount" class="chip chip-danger">
                    {{ t(':n down', { n: failingCount }) }}
                </span>
            </h2>
            <Button
                v-if="canManage"
                size="sm"
                :disabled="attachableChecks.length === 0"
                @click="linkOpen = true"
            >
                <Link2 class="size-4" aria-hidden="true" />
                {{ t('Link monitors') }}
            </Button>
        </header>

        <div v-if="linkedChecks.length > 5" class="mb-3 flex flex-wrap gap-2">
            <div class="relative min-w-48 flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="query"
                    class="h-9 pl-9"
                    :placeholder="t('Filter linked monitors…')"
                    :aria-label="t('Filter linked monitors…')"
                />
            </div>
            <Button
                v-if="failingCount"
                size="sm"
                :variant="onlyFailing ? 'default' : 'outline'"
                @click="onlyFailing = !onlyFailing"
            >
                {{ t('Failing only') }}
            </Button>
        </div>

        <ul v-if="visible.length" class="divide-y divide-border" role="list">
            <li
                v-for="check in visible"
                :key="check.id"
                class="group flex items-center gap-3 py-2.5 first:pt-0 last:pb-0"
            >
                <StatusDot :status="dotStatus(check)" />
                <Link
                    :href="CheckController.show.url(check.id)"
                    class="min-w-0 flex-1"
                >
                    <p class="truncate font-medium group-hover:text-primary">
                        {{ check.name }}
                    </p>
                    <p class="truncate text-xs text-muted-foreground">
                        {{ checkTypeLabel(check.type) }}
                        <template v-if="check.target">
                            · {{ check.target }}
                        </template>
                        <template v-if="!check.enabled">
                            · {{ t('Paused') }}
                        </template>
                    </p>
                </Link>
                <Button
                    v-if="canManage"
                    size="icon"
                    variant="ghost"
                    class="opacity-60 group-hover:opacity-100 focus-visible:opacity-100"
                    :title="t('Unlink')"
                    :aria-label="t('Unlink')"
                    @click="emit('detach', check)"
                >
                    <Unlink class="size-4" />
                </Button>
            </li>
        </ul>
        <p
            v-else-if="linkedChecks.length"
            class="py-4 text-center text-sm text-muted-foreground"
        >
            {{ t('No monitor matches your search.') }}
        </p>
        <EmptyState
            v-else
            :title="t('No monitors linked yet')"
            :description="
                t(
                    'Link websites or port checks that run on this server to see them here and in its incidents.',
                )
            "
        />

        <HostLinkMonitorsDialog
            v-model:open="linkOpen"
            :checks="attachableChecks"
            :processing="processing"
            @attach="onAttach"
        />
    </section>
</template>
