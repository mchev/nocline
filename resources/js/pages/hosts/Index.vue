<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArchiveRestore,
    Copy,
    KeyRound,
    Pencil,
    Plus,
    Server,
    Trash2,
    Unplug,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import HostController from '@/actions/App/Modules/Hosts/Http/Controllers/HostController';
import GroupSelect from '@/components/GroupSelect.vue';
import HostCard, { type HostMetrics } from '@/components/HostCard.vue';
import HostDeleteDialog from '@/components/hosts/HostDeleteDialog.vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/ui-kit/EmptyState.vue';
import PageContainer from '@/components/ui-kit/PageContainer.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { groupWithDescendantIds } from '@/lib/groups';
import type { GroupOption } from '@/types/groups';

type Host = {
    id: number;
    name: string;
    group_id: number | null;
    color: string | null;
    tags: string[];
    enrolled: boolean;
    online: boolean;
    last_seen_at: string | null;
    agent_version: string | null;
    agent_outdated: boolean;
    archived_at: string | null;
    metrics: HostMetrics;
    public_ipv4: string | null;
    provider_label: string | null;
    stack: Record<string, string> | null;
    stack_warnings?: Record<string, string>;
    metric_alerts?: {
        cpu_pct: number;
        mem_pct: number;
        disk_pct: number;
        load_1m?: number | null;
    };
    resource_alert?: { active: boolean; message: string | null };
    workloads_down?: string[];
    reboot_required?: boolean;
    reboot_required_message?: string | null;
};

const props = defineProps<{
    hosts: Host[];
    groups: GroupOption[];
}>();

const page = usePage();
const role = computed(() => page.props.auth.user.role);
const canManage = computed(() => role.value !== 'viewer');
const isAdmin = computed(() => role.value === 'admin');
const hubUrl = typeof window === 'undefined' ? '' : window.location.origin;
const enrollment = computed(
    () => page.props.enrollment as { host: string; token: string } | null,
);
const enrollCommand = computed(() =>
    enrollment.value
        ? `nocline-agent enroll --hub ${hubUrl} --token ${enrollment.value.token}`
        : '',
);
const select = 'h-9 rounded-md border bg-transparent px-2 text-sm';

const q = ref('');
const showArchived = ref(false);
const archivedCount = computed(
    () => props.hosts.filter((h) => h.archived_at !== null).length,
);
const groupFilter = ref('all');
const groupByGroup = ref(true);
const groupById = computed(() => new Map(props.groups.map((g) => [g.id, g])));
const pathOf = (h: Host) =>
    h.group_id === null ? '' : (groupById.value.get(h.group_id)?.path ?? '');

const filtered = computed(() => {
    const term = q.value.trim().toLowerCase();

    return props.hosts.filter((h) => {
        if ((h.archived_at !== null) !== showArchived.value) {
            return false;
        }

        if (groupFilter.value === 'none' && h.group_id !== null) {
            return false;
        }

        if (
            !['all', 'none'].includes(groupFilter.value) &&
            (h.group_id === null ||
                !groupWithDescendantIds(
                    props.groups,
                    Number(groupFilter.value),
                ).includes(h.group_id))
        ) {
            return false;
        }

        return (
            !term ||
            [h.name, pathOf(h), ...h.tags]
                .join(' ')
                .toLowerCase()
                .includes(term)
        );
    });
});

const sections = computed(() => {
    const map = new Map<string, Host[]>();

    for (const h of filtered.value) {
        const key = groupByGroup.value
            ? pathOf(h) || t('Ungrouped')
            : t('All hosts');
        map.set(key, [...(map.get(key) ?? []), h]);
    }

    /* tree order: follow the order of `groups`; ungrouped last */
    const order = (label: string) => {
        const i = props.groups.findIndex((g) => g.path === label);

        return i === -1 ? Number.MAX_SAFE_INTEGER : i;
    };

    return [...map.entries()].sort((a, b) => order(a[0]) - order(b[0]));
});

const dialogOpen = ref(false);
const editing = ref<Host | null>(null);
const tagsInput = ref('');
const form = useForm({
    name: '',
    group_id: '' as string | number,
    tags: [] as string[],
});

function openCreate() {
    router.visit('/monitor/new?kind=server');
}

function openEdit(h: Host) {
    editing.value = h;
    form.clearErrors();
    form.defaults({
        name: h.name,
        group_id: h.group_id ?? '',
        tags: h.tags,
    }).reset();
    tagsInput.value = h.tags.join(', ');
    dialogOpen.value = true;
}

function save() {
    form.tags = tagsInput.value
        .split(',')
        .map((x) => x.trim())
        .filter(Boolean);
    form.transform((d) => ({
        ...d,
        group_id: d.group_id === '' ? null : d.group_id,
    }));
    const options = {
        preserveScroll: true,
        onSuccess: () => (dialogOpen.value = false),
    };

    if (editing.value) {
        form.patch(HostController.update.url(editing.value.id), options);
    } else {
        form.post(HostController.store.url(), options);
    }
}

function copyCommand() {
    navigator.clipboard?.writeText(enrollCommand.value);
}

function newToken(h: Host) {
    router.post(
        HostController.enrollmentToken.url(h.id),
        {},
        { preserveScroll: true },
    );
}

function revoke(h: Host) {
    if (confirm(t('Revoke the agent token of ":name"?', { name: h.name }))) {
        router.delete(HostController.revoke.url(h.id), {
            preserveScroll: true,
        });
    }
}

const deleteOpen = ref(false);
const deleteTarget = ref<Host | null>(null);
const deleteProcessing = ref(false);

function openDelete(h: Host) {
    deleteTarget.value = h;
    deleteOpen.value = true;
}

function archiveTarget() {
    if (deleteTarget.value === null) {
        return;
    }

    deleteProcessing.value = true;
    router.post(
        HostController.archive.url(deleteTarget.value.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                deleteProcessing.value = false;
            },
            onSuccess: () => {
                deleteOpen.value = false;
                deleteTarget.value = null;
            },
        },
    );
}

function restore(h: Host) {
    router.post(HostController.restore.url(h.id), {}, { preserveScroll: true });
}

function confirmDelete() {
    if (deleteTarget.value === null) {
        return;
    }

    deleteProcessing.value = true;
    router.delete(HostController.destroy.url(deleteTarget.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
        },
        onSuccess: () => {
            deleteOpen.value = false;
            deleteTarget.value = null;
        },
    });
}

const emptyMetrics = (): HostMetrics => ({
    cpu: [],
    mem: [],
    disk: [],
    cpu_now: null,
    mem_now: null,
    disk_now: null,
});
</script>

<template>
    <Head :title="t('Servers')" />

    <PageContainer size="wide">
        <header class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <h1
                    class="font-display text-xl font-semibold tracking-tight md:text-2xl"
                >
                    {{ t('Servers') }}
                </h1>
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'Servers running nocline-agent and pushing metrics to the hub.',
                        )
                    }}
                </p>
            </div>
            <Button v-if="canManage" size="sm" @click="openCreate">
                <Plus class="size-4" aria-hidden="true" />
                {{ t('Add a server') }}
            </Button>
        </header>

        <div
            v-if="enrollment"
            class="surface border-warning/40 bg-warning/10 p-5 text-sm"
            role="status"
        >
            <p class="font-medium">
                {{
                    t(
                        'Enrollment token for :host (shown once, valid for 24 h). Run this on the server:',
                        { host: enrollment.host },
                    )
                }}
            </p>
            <div class="mt-3 flex items-start gap-2">
                <code
                    class="block flex-1 surface-muted p-3 break-all select-all"
                    >{{ enrollCommand }}</code
                >
                <Button
                    size="icon"
                    variant="outline"
                    :title="t('Copy')"
                    :aria-label="t('Copy')"
                    @click="copyCommand"
                >
                    <Copy class="size-4" />
                </Button>
            </div>
        </div>

        <search v-if="hosts.length" class="surface px-3 py-2">
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent
            >
                <Input
                    v-model="q"
                    class="w-56"
                    type="search"
                    :placeholder="t('Search name, tag…')"
                    :aria-label="t('Search')"
                    autocomplete="off"
                    autocorrect="off"
                    autocapitalize="none"
                    spellcheck="false"
                />
                <select
                    v-model="groupFilter"
                    :class="select"
                    :aria-label="t('Group')"
                >
                    <option value="all">{{ t('All groups') }}</option>
                    <option value="none">{{ t('No group') }}</option>
                    <option
                        v-for="g in groups"
                        :key="g.id"
                        :value="String(g.id)"
                    >
                        {{ g.path }}
                    </option>
                </select>
                <label
                    v-if="archivedCount > 0 || showArchived"
                    class="ml-auto flex min-h-10 items-center gap-2 text-sm text-muted-foreground"
                >
                    <input
                        v-model="showArchived"
                        type="checkbox"
                        class="size-4 accent-primary"
                    />
                    {{ t('Archived (:count)', { count: archivedCount }) }}
                </label>
                <label
                    class="flex min-h-10 items-center gap-2 text-sm text-muted-foreground"
                    :class="{ 'ml-auto': archivedCount === 0 && !showArchived }"
                >
                    <input
                        v-model="groupByGroup"
                        type="checkbox"
                        class="size-4 accent-primary"
                    />
                    {{ t('Show by group') }}
                </label>
            </form>
        </search>

        <EmptyState
            v-if="!hosts.length"
            :icon="Server"
            :title="t('No hosts yet')"
            :description="
                t(
                    'A host is a server running the nocline-agent, which pushes its metrics to the hub.',
                )
            "
        >
            <Button v-if="canManage" @click="openCreate">{{
                t('Add your first server')
            }}</Button>
        </EmptyState>
        <EmptyState
            v-else-if="!filtered.length"
            :title="t('No host matches these filters.')"
        />

        <section
            v-for="[label, items] in sections"
            :key="label"
            class="space-y-3"
        >
            <header v-if="groupByGroup" class="flex items-center gap-2">
                <h2 class="font-display text-sm font-semibold">{{ label }}</h2>
                <span class="chip">{{ items.length }}</span>
            </header>
            <div class="host-grid grid gap-3">
                <HostCard
                    v-for="h in items"
                    :key="h.id"
                    :name="h.name"
                    :online="h.online"
                    :enrolled="h.enrolled"
                    :metrics="h.metrics ?? emptyMetrics()"
                    :agent-version="h.agent_version"
                    :agent-outdated="h.agent_outdated"
                    :host-id="h.id"
                    :update-command-enabled="canManage && h.enrolled"
                    :last-seen-at="h.last_seen_at"
                    :detail-href="HostController.show.url(h.id)"
                    :accent-color="h.color"
                    :public-ipv4="h.public_ipv4"
                    :provider-label="h.provider_label"
                    :stack="h.stack"
                    :stack-warnings="h.stack_warnings"
                    :metric-alerts="h.metric_alerts ?? null"
                    :resource-alert-active="h.resource_alert?.active ?? false"
                    :resource-alert-message="h.resource_alert?.message ?? null"
                    :workloads-down="h.workloads_down ?? []"
                    :reboot-required="h.reboot_required ?? false"
                    :reboot-required-message="h.reboot_required_message ?? null"
                >
                    <template v-if="canManage && h.archived_at" #actions>
                        <Button
                            v-if="isAdmin"
                            size="sm"
                            variant="outline"
                            @click="restore(h)"
                        >
                            <ArchiveRestore class="size-4" aria-hidden="true" />
                            {{ t('Restore') }}
                        </Button>
                    </template>
                    <template v-else-if="canManage" #actions>
                        <Button
                            size="icon"
                            variant="ghost"
                            :title="t('New enrollment token')"
                            :aria-label="t('New enrollment token')"
                            @click="newToken(h)"
                        >
                            <KeyRound class="size-4" />
                        </Button>
                        <Button
                            v-if="h.enrolled"
                            size="icon"
                            variant="ghost"
                            :title="t('Revoke agent')"
                            :aria-label="t('Revoke agent')"
                            @click="revoke(h)"
                        >
                            <Unplug class="size-4" />
                        </Button>
                        <Button
                            size="icon"
                            variant="ghost"
                            :title="t('Settings')"
                            :aria-label="t('Settings')"
                            @click="router.visit(HostController.show.url(h.id))"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            v-if="isAdmin"
                            size="icon"
                            variant="ghost"
                            :title="t('Archive or delete')"
                            :aria-label="t('Archive or delete')"
                            @click="openDelete(h)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </template>
                </HostCard>
            </div>
        </section>

        <HostDeleteDialog
            v-if="deleteTarget"
            v-model:open="deleteOpen"
            :host-name="deleteTarget.name"
            :enrolled="deleteTarget.enrolled"
            :processing="deleteProcessing"
            @confirm="confirmDelete"
            @archive="archiveTarget"
        />

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ t('Edit server') }}</DialogTitle>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="save">
                    <div class="field-stack">
                        <Label for="host-name">{{ t('Name') }}</Label>
                        <Input id="host-name" v-model="form.name" required />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="field-stack">
                        <Label for="host-group">{{ t('Group') }}</Label>
                        <GroupSelect
                            id="host-group"
                            v-model="form.group_id"
                            :groups="groups"
                        />
                        <InputError :message="form.errors.group_id" />
                    </div>
                    <div class="field-stack">
                        <Label for="host-tags">{{
                            t('Tags (comma separated)')
                        }}</Label>
                        <Input
                            id="host-tags"
                            v-model="tagsInput"
                            :placeholder="t('prod, wordpress, eu')"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="dialogOpen = false"
                            >{{ t('Cancel') }}</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            t('Save')
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>

<style scoped>
.host-grid {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr));
}
</style>
