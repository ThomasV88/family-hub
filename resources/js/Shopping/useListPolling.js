import { onBeforeUnmount, toValue, watch } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Live progress by polling (no websockets): every `seconds` while `active` is true, reload only the list and its items.
 *
 * A tick is skipped while `skip()` is true (a mark request is queued or running, a dialog is open), and the reload is async
 * so it can never abort a visit that is in flight. `stopOn(status)` decides which failed answers end the polling for good:
 * the interval is cleared and never restarts by itself, so a revoked link held open on several phones behind one NAT cannot
 * burn the per-IP limit. `onStop(response)` tells the page why. Cleared on unmount.
 */
export function useListPolling({ active, skip = () => false, seconds = 10, stopOn = () => false, onStop = () => {}, only = ['list', 'items'] }) {
    let timer = null;
    let stopped = false;

    function clear() {
        if (timer !== null) clearInterval(timer);
        timer = null;
    }

    function stop(response) {
        stopped = true;
        clear();
        onStop(response);
    }

    function tick() {
        if (stopped || skip()) return;
        router.reload({
            only,
            preserveScroll: true,
            preserveState: true,
            async: true,
            onHttpException: (response) => {
                if (stopOn(response?.status)) stop(response);

                return false;
            },
            onNetworkError: () => {},
        });
    }

    watch(() => Boolean(toValue(active)), (on) => {
        if (on && !stopped && timer === null) timer = setInterval(tick, seconds * 1000);
        if (!on) clear();
    }, { immediate: true });

    onBeforeUnmount(clear);

    return { stop: () => stop(null) };
}
