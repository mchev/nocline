/**
 * Short two-tone chime for a new incident on the wallboard, synthesised with Web Audio (no asset).
 * Browsers only allow sound after a user gesture: `unlock()` must run from a click.
 */
export function createWallboardChime() {
    let ctx: AudioContext | null = null;

    function context(): AudioContext | null {
        if (ctx) {
            return ctx;
        }

        const Ctor =
            window.AudioContext ??
            (window as unknown as { webkitAudioContext?: typeof AudioContext })
                .webkitAudioContext;

        ctx = Ctor ? new Ctor() : null;

        return ctx;
    }

    function tone(audio: AudioContext, freq: number, start: number) {
        const osc = audio.createOscillator();
        const gain = audio.createGain();
        osc.type = 'sine';
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.25, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.35);
        osc.connect(gain).connect(audio.destination);
        osc.start(start);
        osc.stop(start + 0.4);
    }

    return {
        /** True while the browser still blocks sound (no click yet). */
        locked(): boolean {
            const audio = context();

            return audio === null || audio.state !== 'running';
        },
        async unlock(): Promise<void> {
            await context()?.resume();
        },
        play(): void {
            const audio = context();

            if (!audio || audio.state !== 'running') {
                return;
            }

            const now = audio.currentTime;
            tone(audio, 880, now);
            tone(audio, 660, now + 0.22);
        },
    };
}

/**
 * Ids present in `current` that were not in `known` (new incidents since the last refresh).
 * The first load only seeds `known`, so opening the board does not chime for existing incidents.
 */
export function newIncidentIds(
    known: Set<number> | null,
    current: number[],
): number[] {
    if (known === null) {
        return [];
    }

    return current.filter((id) => !known.has(id));
}
