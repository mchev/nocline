const GIB = 1024 ** 3;

/** Human disk size for wallboard (e.g. 5,2 Go). */
export function formatGiB(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined || Number.isNaN(bytes)) {
        return '—';
    }

    const gib = bytes / GIB;

    return `${new Intl.NumberFormat(undefined, {
        minimumFractionDigits: gib < 10 ? 1 : 0,
        maximumFractionDigits: 1,
    }).format(gib)} Go`;
}

const UNITS = ['o', 'Ko', 'Mo', 'Go', 'To'];

/** Human size with the largest fitting unit (e.g. 512 Mo, 1,5 Go). */
export function formatBytes(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined || Number.isNaN(bytes)) {
        return '—';
    }

    let value = Math.max(0, bytes);
    let unit = 0;

    while (value >= 1024 && unit < UNITS.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${new Intl.NumberFormat(undefined, {
        maximumFractionDigits: value < 10 && unit > 0 ? 1 : 0,
    }).format(value)} ${UNITS[unit]}`;
}

/** Network throughput (e.g. 1,2 Mo/s). */
export function formatRate(bytesPerSec: number | null | undefined): string {
    const size = formatBytes(bytesPerSec);

    return size === '—' ? size : `${size}/s`;
}
