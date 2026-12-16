import { onBeforeUnmount, onMounted, shallowRef } from 'vue';
import { useResizeObserver } from '@vueuse/core';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const RECENTER_ICON = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor"'
    + ' stroke-width="2" style="margin:5px auto;display:block"><circle cx="12" cy="12" r="7"/>'
    + '<path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>';

/**
 * The map inside a dashboard tile: OpenStreetMap over the Netherlands, zoom and
 * a button that brings every pin back in sight at the bottom right, the credit at
 * the bottom left. `fit` brings the pins in sight; it runs from that button and
 * whenever the tile changes size, so a tile dragged larger or smaller keeps its
 * map filling it with every pin still showing. `onReady` gets the map to put its
 * layers on.
 */
export function useDashboardMap(container, { fit, recenterTitle, onReady }) {
    const map = shallowRef(null);

    onMounted(() => {
        map.value = L.map(container.value, { zoomControl: false, attributionControl: false }).setView([52.1, 5.29], 7);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OSM</a>',
        }).addTo(map.value);

        L.control.attribution({ position: 'bottomleft', prefix: false }).addTo(map.value);
        L.control.zoom({ position: 'bottomright' }).addTo(map.value);

        const recenter = L.control({ position: 'bottomright' });
        recenter.onAdd = () => {
            const bar = L.DomUtil.create('div', 'leaflet-bar');
            const link = L.DomUtil.create('a', '', bar);
            link.href = '#';
            link.title = recenterTitle;
            link.innerHTML = RECENTER_ICON;
            L.DomEvent.on(link, 'click', (event) => {
                L.DomEvent.stop(event);
                fit();
            });
            return bar;
        };
        recenter.addTo(map.value);

        onReady(map.value);
    });

    useResizeObserver(container, () => {
        if (!map.value) return;
        map.value.invalidateSize({ animate: false });
        fit();
    });

    onBeforeUnmount(() => {
        map.value?.remove();
        map.value = null;
    });

    return map;
}
