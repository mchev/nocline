import { ref } from 'vue';

const open = ref(false);

/** Shared open state: the sidebar button and the Cmd/Ctrl+K shortcut drive the same palette. */
export function useCommandPalette() {
    return {
        open,
        show: () => (open.value = true),
        toggle: () => (open.value = !open.value),
    };
}
