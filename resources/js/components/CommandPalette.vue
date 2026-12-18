<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import SearchController from '@/actions/App/Http/Controllers/SearchController';
import StatusDot from '@/components/ui-kit/StatusDot.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useCommandPalette } from '@/composables/useCommandPalette';
import {
    filterPages,
    moveIndex,
    pageCommands,
    type SearchAction,
    type SearchResult,
} from '@/lib/commandPalette';
import { t } from '@/lib/i18n';

type Row =
    | {
          kind: 'result';
          key: string;
          heading: string | null;
          result: SearchResult;
      }
    | {
          kind: 'page';
          key: string;
          heading: string | null;
          title: string;
          href: string;
          icon: ReturnType<typeof pageCommands>[number]['icon'];
      };

const { open, toggle } = useCommandPalette();
const page = usePage();
const canManage = computed(() => page.props.auth.user.role !== 'viewer');

const query = ref('');
const results = ref<SearchResult[]>([]);
const loading = ref(false);
const active = ref(0);
/** 0 = open the item; 1..n = its quick actions (Tab cycles). */
const column = ref(0);
const inputRef = ref<HTMLInputElement | null>(null);
const listRef = ref<HTMLElement | null>(null);

let controller: AbortController | undefined;
let debounce: ReturnType<typeof setTimeout> | undefined;

const typeHeadings: Record<SearchResult['type'], () => string> = {
    incident: () => t('Incidents'),
    check: () => t('Monitors'),
    host: () => t('Servers'),
    group: () => t('Groups'),
    channel: () => t('Alerts'),
};

const rows = computed<Row[]>(() => {
    const out: Row[] = [];
    let last: string | null = null;

    for (const result of results.value) {
        const heading =
            result.type !== last
                ? query.value.trim().length < 2
                    ? t('Open incidents')
                    : typeHeadings[result.type]()
                : null;
        last = result.type;
        out.push({
            kind: 'result',
            key: `${result.type}-${result.id}`,
            heading,
            result,
        });
    }

    filterPages(pageCommands(canManage.value), query.value)
        .slice(0, query.value.trim() === '' ? 6 : 8)
        .forEach((p, i) =>
            out.push({
                kind: 'page',
                key: `page-${p.href}`,
                heading: i === 0 ? t('Go to') : null,
                title: p.title,
                href: p.href,
                icon: p.icon,
            }),
        );

    return out;
});

const activeActions = computed<SearchAction[]>(() => {
    const row = rows.value[active.value];

    return row?.kind === 'result' ? row.result.actions : [];
});

async function load() {
    controller?.abort();
    controller = new AbortController();
    loading.value = true;

    try {
        const url = new URL(SearchController.url(), window.location.origin);
        url.searchParams.set('q', query.value.trim());
        const res = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (res.ok) {
            results.value = (
                (await res.json()) as { results: SearchResult[] }
            ).results;
        }
    } catch {
        // aborted by a newer keystroke, or offline: keep what is shown
    } finally {
        loading.value = false;
    }
}

watch(query, () => {
    clearTimeout(debounce);
    debounce = setTimeout(load, 180);
    active.value = 0;
    column.value = 0;
});

watch(open, async (isOpen) => {
    if (isOpen) {
        query.value = '';
        results.value = [];
        active.value = 0;
        column.value = 0;
        void load();
        await nextTick();
        inputRef.value?.focus();
    } else {
        controller?.abort();
    }
});

watch(rows, (list) => {
    if (active.value >= list.length) {
        active.value = Math.max(0, list.length - 1);
    }
});

function scrollActiveIntoView() {
    void nextTick(() =>
        listRef.value
            ?.querySelector('[aria-selected="true"]')
            ?.scrollIntoView({ block: 'nearest' }),
    );
}

function visit(href: string) {
    open.value = false;
    router.visit(href);
}

function run(action: SearchAction) {
    if (action.confirm && !window.confirm(action.confirm)) {
        return;
    }

    open.value = false;
    router.visit(action.url, {
        method: action.method,
        data: action.data as Record<string, never>,
        preserveScroll: true,
        preserveState: true,
    });
}

function activate(index = active.value, col = column.value) {
    const row = rows.value[index];

    if (!row) {
        return;
    }

    if (row.kind === 'page') {
        visit(row.href);

        return;
    }

    const action = col > 0 ? row.result.actions[col - 1] : undefined;

    if (action) {
        run(action);
    } else {
        visit(row.result.href);
    }
}

function onKeydown(event: KeyboardEvent) {
    switch (event.key) {
        case 'ArrowDown':
        case 'ArrowUp':
            event.preventDefault();
            active.value = moveIndex(
                active.value,
                event.key === 'ArrowDown' ? 1 : -1,
                rows.value.length,
            );
            column.value = 0;
            scrollActiveIntoView();
            break;
        case 'Tab':
            if (activeActions.value.length) {
                event.preventDefault();
                column.value = moveIndex(
                    column.value,
                    event.shiftKey ? -1 : 1,
                    activeActions.value.length + 1,
                );
            }
            break;
        case 'Enter':
            event.preventDefault();
            activate();
            break;
    }
}

function onGlobalKeydown(event: KeyboardEvent) {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        toggle();
    }
}

onMounted(() => window.addEventListener('keydown', onGlobalKeydown));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    clearTimeout(debounce);
    controller?.abort();
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-[15%] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl"
            :show-close-button="false"
            @open-auto-focus.prevent
        >
            <DialogTitle class="sr-only">{{ t('Search') }}</DialogTitle>
            <DialogDescription class="sr-only">
                {{
                    t(
                        'Find monitors, servers and incidents, jump to a page, or run a quick action.',
                    )
                }}
            </DialogDescription>

            <div class="flex items-center gap-3 border-b px-4">
                <Search
                    class="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    ref="inputRef"
                    v-model="query"
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls="command-palette-list"
                    :aria-activedescendant="
                        rows[active] ? `cp-${rows[active].key}` : undefined
                    "
                    autocomplete="off"
                    spellcheck="false"
                    class="h-12 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    :placeholder="t('Search monitors, servers, incidents…')"
                    @keydown="onKeydown"
                />
                <kbd
                    class="hidden rounded border px-1.5 py-0.5 text-[10px] text-muted-foreground sm:inline"
                    >esc</kbd
                >
            </div>

            <ul
                id="command-palette-list"
                ref="listRef"
                role="listbox"
                class="max-h-[min(24rem,60vh)] overflow-y-auto p-2"
            >
                <template v-for="(row, index) in rows" :key="row.key">
                    <li
                        v-if="row.heading"
                        role="presentation"
                        class="px-2 pt-2 pb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        {{ row.heading }}
                    </li>
                    <li
                        :id="`cp-${row.key}`"
                        role="option"
                        :aria-selected="index === active"
                        class="flex items-center gap-3 rounded-md px-2 py-2 text-sm"
                        :class="
                            index === active
                                ? 'bg-accent text-accent-foreground'
                                : ''
                        "
                        @mousemove="
                            active !== index && ((active = index), (column = 0))
                        "
                    >
                        <button
                            type="button"
                            tabindex="-1"
                            class="flex min-w-0 flex-1 items-center gap-3 rounded text-left"
                            :class="
                                index === active && column === 0
                                    ? 'ring-2 ring-ring ring-offset-2 ring-offset-accent'
                                    : ''
                            "
                            @click="activate(index, 0)"
                        >
                            <template v-if="row.kind === 'result'">
                                <StatusDot :status="row.result.status" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-medium">{{
                                        row.result.title
                                    }}</span>
                                    <span
                                        v-if="row.result.subtitle"
                                        class="block truncate text-xs text-muted-foreground"
                                        >{{ row.result.subtitle }}</span
                                    >
                                </span>
                            </template>
                            <template v-else>
                                <component
                                    :is="row.icon"
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{ row.title }}</span>
                            </template>
                        </button>

                        <span
                            v-if="row.kind === 'result' && index === active"
                            class="flex shrink-0 gap-1"
                        >
                            <button
                                v-for="(action, i) in row.result.actions"
                                :key="action.key"
                                type="button"
                                tabindex="-1"
                                class="rounded-md border bg-background px-2 py-1 text-xs font-medium hover:bg-muted"
                                :class="
                                    column === i + 1 ? 'ring-2 ring-ring' : ''
                                "
                                @click="run(action)"
                            >
                                {{ action.label }}
                            </button>
                        </span>
                    </li>
                </template>

                <li
                    v-if="!rows.length && !loading"
                    role="presentation"
                    class="px-2 py-8 text-center text-sm text-muted-foreground"
                >
                    {{ t('No results.') }}
                </li>
            </ul>

            <footer
                class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t bg-muted/40 px-4 py-2 text-[11px] text-muted-foreground"
            >
                <span>↑↓ {{ t('navigate') }}</span>
                <span>⏎ {{ t('open') }}</span>
                <span v-if="activeActions.length"
                    >Tab {{ t('quick actions') }}</span
                >
            </footer>
        </DialogContent>
    </Dialog>
</template>
