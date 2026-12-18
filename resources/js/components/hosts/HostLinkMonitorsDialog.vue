<script setup lang="ts">
import { Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { AttachableCheckRow } from '@/components/hosts/HostShowServicesPanel.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { checkTypeLabel } from '@/lib/checks';
import { t } from '@/lib/i18n';

const open = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    checks: AttachableCheckRow[];
    processing?: boolean;
}>();

const emit = defineEmits<{
    attach: [ids: number[]];
}>();

const query = ref('');
const typeFilter = ref<string | null>(null);
const selected = ref<Set<number>>(new Set());

watch(open, (isOpen) => {
    if (isOpen) {
        query.value = '';
        typeFilter.value = null;
        selected.value = new Set();
    }
});

const types = computed(() => [...new Set(props.checks.map((c) => c.type))]);

const filtered = computed(() => {
    const q = query.value.trim().toLowerCase();

    return props.checks.filter(
        (c) =>
            (typeFilter.value === null || c.type === typeFilter.value) &&
            (q === '' ||
                c.name.toLowerCase().includes(q) ||
                (c.target ?? '').toLowerCase().includes(q)),
    );
});

const allVisibleSelected = computed(
    () =>
        filtered.value.length > 0 &&
        filtered.value.every((c) => selected.value.has(c.id)),
);

function toggle(id: number, on: boolean | 'indeterminate') {
    const next = new Set(selected.value);

    if (on === true) {
        next.add(id);
    } else {
        next.delete(id);
    }

    selected.value = next;
}

function toggleVisible() {
    const next = new Set(selected.value);

    for (const c of filtered.value) {
        if (allVisibleSelected.value) {
            next.delete(c.id);
        } else {
            next.add(c.id);
        }
    }

    selected.value = next;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="flex max-h-[85vh] flex-col sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{
                    t('Link monitors to this server')
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        t(
                            'Search, tick as many monitors as you like, then link them in one go.',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>

            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="query"
                    class="pl-9"
                    :placeholder="t('Search by name or address…')"
                    :aria-label="t('Search by name or address…')"
                    autofocus
                />
            </div>

            <div v-if="types.length > 1" class="flex flex-wrap gap-1.5">
                <button
                    type="button"
                    class="chip cursor-pointer"
                    :class="{ 'chip-primary': typeFilter === null }"
                    @click="typeFilter = null"
                >
                    {{ t('All') }}
                </button>
                <button
                    v-for="type in types"
                    :key="type"
                    type="button"
                    class="chip cursor-pointer"
                    :class="{ 'chip-primary': typeFilter === type }"
                    @click="typeFilter = typeFilter === type ? null : type"
                >
                    {{ checkTypeLabel(type) }}
                </button>
            </div>

            <div
                class="flex items-center justify-between text-xs text-muted-foreground"
            >
                <button
                    type="button"
                    class="underline-offset-4 hover:underline disabled:no-underline disabled:opacity-50"
                    :disabled="filtered.length === 0"
                    @click="toggleVisible"
                >
                    {{
                        allVisibleSelected
                            ? t('Deselect the :n shown', { n: filtered.length })
                            : t('Select the :n shown', { n: filtered.length })
                    }}
                </button>
                <span>{{ t(':n selected', { n: selected.size }) }}</span>
            </div>

            <ul
                class="min-h-32 flex-1 divide-y divide-border overflow-y-auto rounded-md border"
                role="list"
            >
                <li v-for="c in filtered" :key="c.id">
                    <label
                        class="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-muted/40"
                    >
                        <Checkbox
                            :model-value="selected.has(c.id)"
                            @update:model-value="toggle(c.id, $event)"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{
                                c.name
                            }}</span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                            >
                                {{ checkTypeLabel(c.type) }}
                                <template v-if="c.target">
                                    · {{ c.target }}
                                </template>
                            </span>
                        </span>
                    </label>
                </li>
                <li
                    v-if="filtered.length === 0"
                    class="px-3 py-8 text-center text-sm text-muted-foreground"
                >
                    {{ t('No monitor matches your search.') }}
                </li>
            </ul>

            <DialogFooter>
                <Button variant="outline" type="button" @click="open = false">
                    {{ t('Cancel') }}
                </Button>
                <Button
                    type="button"
                    :disabled="selected.size === 0 || processing"
                    @click="emit('attach', [...selected])"
                >
                    {{ t('Link :n monitor(s)', { n: selected.size }) }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
