<template>
    <DashCard fill class="overflow-hidden">
        <WidgetHeader title="Keuringen en storingen" :subtitle="subtitle">
            <template #actions>
                <!--
                    De knoppen zijn ook de legenda: de kleur van het bolletje is
                    de kleur van de speld. Klik om een soort weg te laten of
                    terug te zetten.
                -->
                <button v-for="layer in shownLayers" :key="layer.key" type="button" :aria-pressed="layer.on"
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset transition-colors"
                    :class="layer.on
                        ? 'bg-white text-gray-800 ring-gray-300 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-600'
                        : 'bg-gray-50 text-gray-400 ring-gray-200 dark:bg-slate-900 dark:text-slate-500 dark:ring-slate-800'"
                    @click="toggle(layer.key)">
                    <span class="size-2 rounded-full transition-opacity" :class="layer.on ? '' : 'opacity-30'"
                        :style="{ backgroundColor: layer.color }" aria-hidden="true" />
                    {{ layer.label }}
                    <span class="tabular-nums text-gray-400 dark:text-slate-500">{{ layer.count }}</span>
                </button>
            </template>
        </WidgetHeader>

        <div class="relative min-h-0 flex-1">
            <div ref="container" class="z-0 h-full w-full" />

            <div v-if="!visiblePoints.length"
                class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center p-4">
                <p
                    class="rounded-lg bg-white/95 px-3 py-2 text-center text-sm text-gray-600 shadow-lavoro-box dark:bg-slate-900/95 dark:text-slate-300 dark:shadow-none">
                    {{ emptyText }}
                </p>
            </div>

            <p v-if="layers.inspections && on.inspections"
                class="pointer-events-none absolute left-2 top-2 z-10 flex items-center gap-1.5 rounded-md bg-white/95 px-2 py-1 text-[11px] text-gray-600 shadow-sm dark:bg-slate-900/95 dark:text-slate-300">
                <span class="size-2 rounded-full" :style="{ backgroundColor: COLORS.overdue }" aria-hidden="true" />
                Keuring te laat
            </p>

            <!--
                Een kaart die minder spelden toont dan er machines en storingen
                zijn moet dat zelf zeggen, anders leest hij als "meer is er niet".
            -->
            <p v-if="unplacedText"
                class="pointer-events-none absolute inset-x-0 bottom-0 z-10 bg-amber-50/95 px-3 py-1.5 text-center text-xs text-amber-800 dark:bg-amber-950/90 dark:text-amber-200">
                {{ unplacedText }}
            </p>
        </div>
    </DashCard>
</template>

<script setup>
import { computed, getCurrentInstance, h, onBeforeUnmount, reactive, ref, render, watch } from 'vue';
import L from 'leaflet';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';
import ServiceMapPopup from '@/Components/Dashboard/Widgets/ServiceMapPopup.vue';
import { CLUSTER_RADIUS_PX, STREET_LEVEL_ZOOM, clusterIcon, pinIcon } from '@/Components/Map/mapPin';
import { useDashboardMap } from '@/Composables/useDashboardMap';

const props = defineProps({
    /** { points, layers: { inspections, tickets }, unplaced: { inspections, tickets }, days } */
    data: { type: Object, required: true },
});

/**
 * Eén kleur per soort, zodat je van een afstand ziet wat er op een adres ligt.
 * Een storing gaat voor: daar staat iemand op een monteur te wachten. Een
 * keuring die al te laat is, krijgt rood.
 */
const COLORS = {
    tickets: 'var(--dash-series-5)',
    inspections: 'var(--dash-series-1)',
    overdue: 'var(--map-priority-high)',
};
const COLOR_ORDER = [COLORS.tickets, COLORS.overdue, COLORS.inspections];

const layers = computed(() => props.data.layers);

const on = reactive({ inspections: true, tickets: true });

const toggle = (key) => {
    on[key] = !on[key];
};

const count = (key) => props.data.points.reduce((total, point) => total + point[key].length, 0);

const shownLayers = computed(() => [
    { key: 'tickets', label: 'Storingen', color: COLORS.tickets },
    { key: 'inspections', label: 'Keuringen', color: COLORS.inspections },
]
    .filter((layer) => layers.value[layer.key])
    .map((layer) => ({ ...layer, on: on[layer.key], count: count(layer.key) })));

const subtitle = computed(() => (layers.value.inspections
    ? `Keuringen binnen ${props.data.days} dagen of te laat, open storingen`
    : 'Open storingen'));

/** Each address with only the kinds that are switched on; an address with nothing left drops off the map. */
const visiblePoints = computed(() => props.data.points
    .map((point) => ({
        ...point,
        inspections: layers.value.inspections && on.inspections ? point.inspections : [],
        tickets: layers.value.tickets && on.tickets ? point.tickets : [],
    }))
    .filter((point) => point.inspections.length || point.tickets.length));

const emptyText = computed(() => (shownLayers.value.some((layer) => layer.on)
    ? 'Niets op een bekend adres'
    : 'Zet storingen of keuringen aan'));

const unplacedText = computed(() => {
    const parts = [];
    const missing = props.data.unplaced;

    if (layers.value.tickets && on.tickets && missing.tickets) {
        parts.push(missing.tickets === 1 ? '1 storing' : `${missing.tickets} storingen`);
    }
    if (layers.value.inspections && on.inspections && missing.inspections) {
        parts.push(missing.inspections === 1 ? '1 machine' : `${missing.inspections} machines`);
    }

    return parts.length ? `${parts.join(' en ')} niet op de kaart: geen adres met bekende coördinaten` : '';
});

const colorOf = (point) => {
    if (point.tickets.length) return COLORS.tickets;
    if (point.inspections.some((inspection) => inspection.days < 0)) return COLORS.overdue;
    return COLORS.inspections;
};

const numberOf = (point) => point.tickets.length + point.inspections.length;

const container = ref(null);

const clusters = L.markerClusterGroup({
    maxClusterRadius: CLUSTER_RADIUS_PX,
    disableClusteringAtZoom: STREET_LEVEL_ZOOM,
    showCoverageOnHover: false,
    iconCreateFunction: (cluster) => {
        const clustered = cluster.getAllChildMarkers().map((marker) => marker.options.point);

        return clusterIcon({
            colors: clustered.map(colorOf),
            order: COLOR_ORDER,
            number: clustered.reduce((total, point) => total + numberOf(point), 0),
        });
    },
});

const fit = () => {
    if (!map.value || !visiblePoints.value.length) return;

    map.value.fitBounds(L.latLngBounds(visiblePoints.value.map((point) => [point.lat, point.lon])).pad(0.15), {
        animate: false,
        maxZoom: STREET_LEVEL_ZOOM,
    });
};

/**
 * Each balloon is a small Vue tree of its own, rendered into the element Leaflet
 * shows, with the app's context so its links and plugins work as on the page.
 * Redrawing the pins unmounts the old ones instead of leaving them behind.
 */
const appContext = getCurrentInstance().appContext;
let balloons = [];

const unmountBalloons = () => {
    balloons.forEach((element) => render(null, element));
    balloons = [];
};

const balloonFor = (point) => {
    const element = document.createElement('div');
    const balloon = h(ServiceMapPopup, { point });
    balloon.appContext = appContext;
    render(balloon, element);
    balloons.push(element);

    return element;
};

const draw = () => {
    if (!map.value) return;

    clusters.clearLayers();
    unmountBalloons();

    visiblePoints.value.forEach((point) => {
        L.marker([point.lat, point.lon], {
            icon: pinIcon({ color: colorOf(point), number: numberOf(point) }),
            point,
        })
            .bindPopup(balloonFor(point), { maxWidth: 320 })
            .addTo(clusters);
    });

    fit();
};

onBeforeUnmount(unmountBalloons);

const map = useDashboardMap(container, {
    fit,
    recenterTitle: 'Alle adressen in beeld',
    onReady: (leaflet) => {
        clusters.addTo(leaflet);
        draw();
    },
});

watch(visiblePoints, draw);
</script>
