/** Human duration for incident stats: "45 s", "12 min", "3 h 05", "2 d 4 h". */
export function formatDuration(seconds: number | null | undefined): string {
    if (seconds === null || seconds === undefined || seconds < 0) {
        return '—';
    }

    if (seconds < 60) {
        return `${Math.round(seconds)} s`;
    }

    const minutes = Math.floor(seconds / 60);

    if (minutes < 60) {
        return `${minutes} min`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours} h ${String(minutes % 60).padStart(2, '0')}`;
    }

    return `${Math.floor(hours / 24)} d ${hours % 24} h`;
}

/** Duration between two ISO dates (end defaults to now). */
export function durationBetween(
    startIso: string,
    endIso?: string | null,
    nowMs = Date.now(),
): string {
    const end = endIso ? Date.parse(endIso) : nowMs;

    return formatDuration((end - Date.parse(startIso)) / 1000);
}
