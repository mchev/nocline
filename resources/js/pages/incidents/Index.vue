<script setup lang="ts">
import { Form, Head, Link, router, usePage } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import CheckController from '@/actions/App/Modules/Checks/Http/Controllers/CheckController';
import IncidentController from '@/actions/App/Modules/Incidents/Http/Controllers/IncidentController';
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/ui-kit/EmptyState.vue';
import PageContainer from '@/components/ui-kit/PageContainer.vue';
import PageHeader from '@/components/ui-kit/PageHeader.vue';
import StatTile from '@/components/ui-kit/StatTile.vue';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import { durationBetween, formatDuration } from '@/lib/duration';
import { t } from '@/lib/i18n';

type Incident = {
    id: number;
    check_id: number;
    title: string;
    check: string | null;
    started_at: string;
    resolved_at: string | null;
    acknowledged_at: string | null;
    acknowledged_by: string | null;
    last_error: string | null;
    consequences: { id: number; check: string | null; open: boolean }[];
};

type Paginated<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
    current_page: number;
    last_page: number;
};

defineProps<{
    incidents: Paginated<Incident>;
    filter: 'open' | 'all';
    stats: {
        days: number;
        count: number;
        mtta_sec: number | null;
        mttr_sec: number | null;
    };
}>();

const canManage = computed(() => usePage().props.auth.user.role !== 'viewer');
const fmt = (d: string) => new Date(d).toLocaleString();

function snoozeCheck(checkId: number, hours: number) {
    router.post(
        CheckController.snooze.url(checkId),
        { hours },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="t('Incidents')" />

    <PageContainer>
        <PageHeader
            :title="t('Incidents')"
            :description="
                t(
                    'Things that went wrong — acknowledge them so the team knows someone is on it.',
                )
            "
        >
            <nav class="flex gap-1" :aria-label="t('Filter')">
                <Link
                    :href="IncidentController.index.url()"
                    class="chip"
                    :class="{ 'chip-info': filter === 'all' }"
                    preserve-scroll
                >
                    {{ t('All') }}
                </Link>
                <Link
                    :href="
                        IncidentController.index.url({
                            query: { filter: 'open' },
                        })
                    "
                    class="chip"
                    :class="{ 'chip-info': filter === 'open' }"
                    preserve-scroll
                >
                    {{ t('Open only') }}
                </Link>
            </nav>
        </PageHeader>

        <section
            class="mt-4 grid gap-3 sm:grid-cols-3"
            :aria-label="t('Last :days days', { days: stats.days })"
        >
            <StatTile
                :label="t('Incidents (:days d)', { days: stats.days })"
                :value="stats.count"
            />
            <StatTile
                :label="t('Time to acknowledge')"
                :value="formatDuration(stats.mtta_sec)"
                :hint="t('Average, how fast someone takes it')"
            />
            <StatTile
                :label="t('Time to resolve')"
                :value="formatDuration(stats.mttr_sec)"
                :hint="t('Average outage length')"
            />
        </section>

        <EmptyState
            v-if="!incidents.data.length"
            class="mt-4"
            :icon="ShieldCheck"
            :title="t('No incidents.')"
            :description="t('When a monitor goes down, it shows up here.')"
        />

        <ol v-else class="mt-4 flex flex-col gap-3">
            <li
                v-for="i in incidents.data"
                :key="i.id"
                class="flex flex-wrap items-start justify-between gap-4 surface p-5"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <StatusDot
                        class="mt-2"
                        :status="
                            i.resolved_at
                                ? 'up'
                                : i.acknowledged_at
                                  ? 'warning'
                                  : 'down'
                        "
                        :pulse="!i.resolved_at && !i.acknowledged_at"
                        :label="
                            i.resolved_at
                                ? t('resolved')
                                : i.acknowledged_at
                                  ? t('acknowledged')
                                  : t('open')
                        "
                    />
                    <div class="min-w-0">
                        <h2 class="font-display text-base font-semibold">
                            <Link
                                :href="IncidentController.show.url(i.id)"
                                class="hover:underline"
                            >
                                {{ i.title }}
                            </Link>
                        </h2>
                        <p
                            v-if="i.last_error"
                            class="text-sm break-words text-muted-foreground"
                        >
                            {{ i.last_error }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ t('Started') }}
                            <time :datetime="i.started_at">{{
                                fmt(i.started_at)
                            }}</time>
                            ·
                            {{ durationBetween(i.started_at, i.resolved_at) }}
                        </p>
                        <p
                            v-if="i.consequences.length"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            {{
                                t('Also affected (no separate alert): :list', {
                                    list: i.consequences
                                        .map((c) => c.check)
                                        .filter(Boolean)
                                        .join(', '),
                                })
                            }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span v-if="i.resolved_at" class="chip chip-success">
                        {{ t('resolved :date', { date: fmt(i.resolved_at) }) }}
                    </span>
                    <span
                        v-else-if="i.acknowledged_at"
                        class="chip chip-warning"
                    >
                        {{ t('ack :user', { user: i.acknowledged_by ?? '' }) }}
                    </span>
                    <span v-else class="chip chip-danger">{{ t('open') }}</span>
                    <Button
                        v-if="canManage && !i.resolved_at"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="snoozeCheck(i.check_id, 4)"
                    >
                        {{ t('Snooze alerts 4 h') }}
                    </Button>
                    <Form
                        v-if="canManage && !i.resolved_at && !i.acknowledged_at"
                        v-bind="IncidentController.acknowledge.form(i.id)"
                    >
                        <Button type="submit" variant="outline" size="sm">
                            {{ t('Acknowledge') }}
                        </Button>
                    </Form>
                </div>
            </li>
        </ol>

        <nav
            v-if="incidents.last_page > 1"
            class="mt-4 flex items-center justify-between text-sm"
            :aria-label="t('Pagination')"
        >
            <Link
                v-if="incidents.prev_page_url"
                :href="incidents.prev_page_url"
                preserve-scroll
                class="chip"
            >
                ← {{ t('Newer') }}
            </Link>
            <span v-else />
            <span class="text-muted-foreground">
                {{ incidents.current_page }} / {{ incidents.last_page }}
            </span>
            <Link
                v-if="incidents.next_page_url"
                :href="incidents.next_page_url"
                preserve-scroll
                class="chip"
            >
                {{ t('Older') }} →
            </Link>
            <span v-else />
        </nav>
    </PageContainer>
</template>
