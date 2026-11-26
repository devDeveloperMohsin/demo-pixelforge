import { usePoll } from '@inertiajs/vue3';
import { onMounted, watch } from 'vue';
import type { Generation } from '@/types/generation';

/**
 * Re-fetch the given props every few seconds while any generation is still in
 * flight, and stop once they are all final.
 */
export function useGenerationPolling(
    generations: () => Generation[],
    only: string[],
    interval = 2500,
) {
    const { start, stop } = usePoll(
        interval,
        { only },
        { autoStart: false, keepAlive: false },
    );

    const sync = () => {
        const active = generations().some(
            (generation) =>
                generation.status !== 'succeeded' &&
                generation.status !== 'failed',
        );

        if (active) {
            start();
        } else {
            stop();
        }
    };

    onMounted(sync);
    watch(generations, sync);
}
