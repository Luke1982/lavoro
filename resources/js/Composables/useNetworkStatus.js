import { computed, ref, watch } from 'vue';
import { useCapacitor } from './useCapacitor.js';

const device_online = ref(typeof navigator === 'undefined' ? true : navigator.onLine);
const server_reachable = ref(true);
const connection_type = ref('unknown');
const is_online = computed(() => device_online.value && server_reachable.value);

const back_online_listeners = new Set();
let initialized = false;
let probe_timer = null;

const PROBE_URL = '/up';
const PROBE_EVERY_MS = 10000;

/**
 * Whether the server can be reached, not only whether the phone has a network.
 *
 * Wifi without internet, a basement with one bar: the phone then says it is
 * connected and every request still fails. So a request that fails for lack of
 * a connection marks the server unreachable (markUnreachable), and from then on
 * a small request to /up every ten seconds decides when it is back. Any answer
 * from the server in the meantime counts as well (markReachable).
 */
export function markUnreachable() {
    if (!server_reachable.value) return;

    server_reachable.value = false;
    probe_timer = setInterval(probe, PROBE_EVERY_MS);
}

export function markReachable() {
    if (server_reachable.value) return;

    server_reachable.value = true;
    clearInterval(probe_timer);
    probe_timer = null;
}

async function probe() {
    const response = await fetch(PROBE_URL, { cache: 'no-store', credentials: 'omit' }).catch(() => null);
    if (response?.ok) markReachable();
}

function setDeviceOnline(online) {
    device_online.value = online;
    if (online) probe();
}

watch(is_online, (online) => {
    if (online) back_online_listeners.forEach((listener) => listener());
});

/** Called each time the server can be reached again after it could not. */
export function onBackOnline(listener) {
    back_online_listeners.add(listener);

    return () => back_online_listeners.delete(listener);
}

export function isOnline() {
    return is_online.value;
}

export function useNetworkStatus() {
    const { is_native } = useCapacitor();

    async function init() {
        if (initialized) return;
        initialized = true;

        if (is_native) {
            const { Network } = await import('@capacitor/network');
            const status = await Network.getStatus();
            device_online.value = status.connected;
            connection_type.value = status.connectionType;

            await Network.addListener('networkStatusChange', (status) => {
                connection_type.value = status.connectionType;
                setDeviceOnline(status.connected);
            });
        } else {
            device_online.value = navigator.onLine;
            window.addEventListener('online', () => setDeviceOnline(true));
            window.addEventListener('offline', () => setDeviceOnline(false));
        }
    }

    return { is_online, connection_type, init };
}
