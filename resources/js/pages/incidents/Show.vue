<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CheckController from '@/actions/App/Modules/Checks/Http/Controllers/CheckController';
import IncidentController from '@/actions/App/Modules/Incidents/Http/Controllers/IncidentController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import PageContainer from '@/components/ui-kit/PageContainer.vue';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import { durationBetween } from '@/lib/duration';
import { t } from '@/lib/i18n';

type TimelineItem = {
    at: string;
    kind: string;
    title: string;
    detail: string | null;
    actor: string | null;
    tone: 'danger' | 'warning' | 'success' | 'info' | 'muted';
};

const props = defineProps<{
    incident: {
        id: number;
        check_id: number;
        title: string;
        check: string | null;
        started_at: string;
        resolved_at: string | null;
        acknowledged_at: string | null;
        acknowledged_by: string | null;
        last_error: string | null;
        still_failing: boolean;
        resolution: string | null;
        resolved_by: string | null;
        check_status: string;
        caused_by: { id: number; title: string; check: string | null } | null;
        consequences: { id: number; check: string | null; open: boolean }[];
    };
    timeline: TimelineItem[];
}>();

const canManage = computed(() => usePage().props.auth.user.role !== 'viewer');
const isOpen = computed(() => props.incident.resolved_at === null);
const checkStillDown = computed(() =>
    ['down', 'degraded'].includes(props.incident.check_status),
);
const resolving = ref(false);

const fmt = (d: string) =>
    new Date(d).toLocaleString(undefined, {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });

const toneDot: Record<TimelineItem['tone'], string> = {
    danger: 'bg-danger',
    warning: 'bg-warning',
    success: 'bg-success',
    info: 'bg-info',
    muted: 'bg-muted-foreground/50',
};
</script>

<template>
    <Head :title="incident.title" />

    <PageContainer class="space-y-6">
        <nav class="text-sm text-muted-foreground">
            <Link
                :href="IncidentController.index.url()"
                class="hover:underline"
            >
                ← {{ t('Incidents') }}
            </Link>
        </nav>

        <header class="space-y-3 surface p-5">
            <div class="flex flex-wrap items-start gap-3">
                <StatusDot
                    class="mt-2"
                    :status="
                        !isOpen
                            ? 'up'
                            : incident.acknowledged_at
                              ? 'warning'
                              : 'down'
                    "
                    :pulse="isOpen && !incident.acknowledged_at"
                />
                <div class="min-w-0 flex-1">
                    <h1 class="font-display text-xl font-semibold text-balance">
                        {{ incident.title }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        <Link
                            :href="CheckController.show.url(incident.check_id)"
                            class="hover:underline"
                        >
                            {{ incident.check }}
                        </Link>
                        ·
                        {{
                            isOpen
                                ? t('ongoing for :d', {
                                      d: durationBetween(incident.started_at),
                                  })
                                : t('lasted :d', {
                                      d: durationBetween(
                                          incident.started_at,
                                          incident.resolved_at,
                                      ),
                                  })
                        }}
                    </p>
                </div>
                <span v-if="!isOpen" class="chip chip-success">{{
                    t('resolved')
                }}</span>
                <span
                    v-else-if="incident.acknowledged_at"
                    class="chip chip-warning"
                >
                    {{
                        t('ack :user', { user: incident.acknowledged_by ?? '' })
                    }}
                </span>
                <span v-else class="chip chip-danger">{{ t('open') }}</span>
            </div>

            <p
                v-if="incident.last_error"
                class="rounded-md border border-danger/30 bg-danger/5 px-3 py-2 font-mono text-xs break-words"
            >
                {{ incident.last_error }}
            </p>

            <p
                v-if="incident.caused_by"
                class="rounded-md border border-info/40 bg-info/5 px-3 py-2 text-sm"
            >
                {{ t('This is a consequence of another outage:') }}
                <Link
                    :href="IncidentController.show.url(incident.caused_by.id)"
                    class="font-medium underline"
                >
                    {{ incident.caused_by.check ?? incident.caused_by.title }}
                </Link>
                {{ t('— no separate alert was sent.') }}
            </p>

            <div v-if="incident.consequences.length" class="text-sm">
                <p class="font-medium">
                    {{ t('Also affected by this outage') }}
                </p>
                <ul class="mt-1 flex flex-wrap gap-1.5">
                    <li v-for="c in incident.consequences" :key="c.id">
                        <Link
                            :href="IncidentController.show.url(c.id)"
                            class="chip"
                            :class="c.open ? 'chip-danger' : 'chip-success'"
                        >
                            {{ c.check }}
                        </Link>
                    </li>
                </ul>
            </div>

            <p
                v-if="!isOpen && checkStillDown"
                class="rounded-md border border-warning/40 bg-warning/10 px-3 py-2 text-sm"
            >
                {{
                    t(
                        'Closed by hand while the check is still failing: a new incident will open only after it recovers and fails again.',
                    )
                }}
            </p>

            <div v-if="canManage && isOpen" class="flex flex-wrap gap-2">
                <Form
                    v-if="!incident.acknowledged_at"
                    v-bind="IncidentController.acknowledge.form(incident.id)"
                >
                    <Button type="submit" size="sm">
                        {{ t('Acknowledge') }}
                    </Button>
                </Form>
                <Button
                    v-if="!resolving"
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="resolving = true"
                >
                    {{ t('Close the incident') }}
                </Button>
            </div>

            <Form
                v-if="resolving && isOpen"
                v-bind="IncidentController.resolve.form(incident.id)"
                class="space-y-2 rounded-md border p-3"
                #default="{ errors, processing }"
                @success="resolving = false"
            >
                <label for="resolve-note" class="text-sm font-medium">
                    {{ t('What happened? (optional)') }}
                </label>
                <textarea
                    id="resolve-note"
                    name="note"
                    rows="3"
                    class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                />
                <InputError :message="errors.note" />
                <p v-if="checkStillDown" class="text-xs text-warning">
                    {{
                        t(
                            'The check is still failing: closing now silences it until it recovers.',
                        )
                    }}
                </p>
                <div class="flex gap-2">
                    <Button type="submit" size="sm" :disabled="processing">
                        {{ t('Close the incident') }}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        @click="resolving = false"
                    >
                        {{ t('Cancel') }}
                    </Button>
                </div>
            </Form>
        </header>

        <section class="surface p-5" :aria-label="t('Timeline')">
            <h2 class="mb-4 font-display text-base font-semibold">
                {{ t('Timeline') }}
            </h2>
            <ol class="relative space-y-4 border-l border-border pl-5">
                <li
                    v-for="(item, idx) in timeline"
                    :key="`${item.kind}-${item.at}-${idx}`"
                    class="relative"
                >
                    <span
                        class="absolute top-1.5 -left-[1.6rem] size-2.5 rounded-full ring-4 ring-card"
                        :class="toneDot[item.tone]"
                        aria-hidden="true"
                    />
                    <p class="text-sm font-medium">
                        {{ item.title }}
                        <span
                            v-if="item.actor"
                            class="font-normal text-muted-foreground"
                        >
                            · {{ item.actor }}
                        </span>
                    </p>
                    <p
                        v-if="item.detail"
                        class="text-sm break-words whitespace-pre-line text-muted-foreground"
                    >
                        {{ item.detail }}
                    </p>
                    <time
                        :datetime="item.at"
                        class="text-xs text-muted-foreground tabular-nums"
                        >{{ fmt(item.at) }}</time
                    >
                </li>
            </ol>

            <Form
                v-if="canManage"
                v-bind="IncidentController.storeNote.form(incident.id)"
                class="mt-6 space-y-2"
                reset-on-success
                #default="{ errors, processing }"
            >
                <label for="note-body" class="text-sm font-medium">
                    {{ t('Add a note') }}
                </label>
                <textarea
                    id="note-body"
                    name="body"
                    rows="2"
                    required
                    class="w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                    :placeholder="t('What you checked, the cause, the fix…')"
                />
                <InputError :message="errors.body" />
                <Button type="submit" size="sm" :disabled="processing">
                    {{ t('Add the note') }}
                </Button>
            </Form>
        </section>
    </PageContainer>
</template>
