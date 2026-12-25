import { router } from '@inertiajs/vue3';
import { useIdle, useIntervalFn } from '@vueuse/core';
import { watch } from 'vue';
import { toast } from 'vue-sonner';

/**
 * Repeats something while a person is at the screen, and once when they come back.
 * Each request keeps them signed in, so it stops after 5 quiet minutes.
 */
export function useWhileHere(refresh: () => void, ms: number) {
    const { idle } = useIdle(5 * 60_000);

    useIntervalFn(() => {
        if (!idle.value && !document.hidden) {
            refresh();
        }
    }, ms);
    watch(idle, (away) => {
        if (!away) {
            refresh();
        }
    });

    return idle;
}

const PAUSED = 'live-page-paused';

/** Keeps these parts of the page up to date, and says so when it stops. */
export function useLivePage(only: string[], ms = 30_000) {
    const idle = useWhileHere(() => router.reload({ only }), ms);

    watch(idle, (away, _, onCleanup) => {
        if (away) {
            toast.warning('This page stopped updating', {
                id: PAUSED,
                description: 'Move the mouse or touch the screen to go on.',
                duration: Infinity,
            });
            onCleanup(() => toast.dismiss(PAUSED));
        }
    });
}
