<template>
    <div class="flex flex-col gap-4">
        <!--
            De bibliotheek: alle tegels die deze persoon mag zien en die nu niet
            op het dashboard staan. Slepen zet een tegel waar je hem loslaat,
            klikken zet hem onderaan.
        -->
        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="-translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in" leave-to-class="-translate-y-2 opacity-0">
            <section v-if="editing && large" data-tour="dashboard.library"
                class="rounded-xl border border-dashed border-lavoro-blue/40 bg-lavoro-lightblue/40 p-4 dark:border-blue-500/40 dark:bg-blue-950/20">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <h2 class="text-[15px] font-semibold text-gray-900 dark:text-slate-100">Tegels</h2>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-slate-400">
                            Sleep een tegel naar je dashboard, of klik erop om hem onderaan te zetten. Versleep en
                            vergroot tegels op het dashboard zelf; met het oogje haal je er een weg.
                        </p>
                    </div>
                    <div class="flex flex-none items-center gap-2" data-tour="dashboard.library.buttons">
                        <button type="button" :disabled="busy"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                            @click="resetLayout">
                            <RotateCcwIcon class="size-4" aria-hidden="true" />
                            Standaardindeling
                        </button>
                        <button type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white hover:brightness-110"
                            @click="finish">
                            <CheckIcon class="size-4" aria-hidden="true" />
                            Klaar
                        </button>
                    </div>
                </div>

                <ul v-auto-animate class="mt-3 flex gap-3 overflow-x-auto pb-1">
                    <li v-for="widget in unplaced" :key="widget.key" class="flex-none">
                        <button type="button" draggable="true" :title="`${widget.title} op je dashboard zetten`"
                            class="flex h-full w-60 cursor-grab items-start gap-3 rounded-lg border border-gray-200 bg-white p-3 text-left shadow-lavoro-box transition hover:border-lavoro-blue/50 hover:shadow-md active:cursor-grabbing dark:border-slate-700 dark:bg-slate-900 dark:shadow-none dark:hover:border-blue-500/50"
                            @dragstart="startLibraryDrag($event, widget)" @drag="dragFromLibrary(widget)"
                            @dragend="dropFromLibrary(widget)" @click="addTile(widget)">
                            <span class="flex size-8 flex-none items-center justify-center rounded-lg bg-lavoro-blue/10">
                                <component :is="WIDGETS[widget.key].icon" class="size-4 text-lavoro-blue dark:text-blue-400"
                                    aria-hidden="true" />
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900 dark:text-slate-100">{{ widget.title }}</span>
                                <span class="mt-0.5 line-clamp-2 block text-xs text-gray-500 dark:text-slate-400">
                                    {{ widget.description }}
                                </span>
                            </span>
                        </button>
                    </li>
                    <li v-if="!unplaced.length" class="py-2 text-sm text-gray-500 dark:text-slate-400">
                        Alle tegels staan op je dashboard.
                    </li>
                </ul>
            </section>
        </Transition>

        <div v-if="large" ref="wrapper" class="-m-4" @dragover.prevent>
            <GridLayout ref="grid" v-model:layout="layout" :col-num="columns" :row-height="ROW_HEIGHT"
                :margin="[GAP, GAP]" :is-draggable="editing" :is-resizable="editing" vertical-compact
                use-css-transforms class="dashboard-grid">
                <GridItem v-for="item in layout" :key="item.i" :i="item.i" :x="item.x" :y="item.y" :w="item.w"
                    :h="item.h" :min-w="item.minW" :min-h="item.minH" :max-h="item.maxH"
                    @moved="(key) => settle({ keepPlace: key })" @resized="(key) => settle({ keepSize: key })">
                    <DashboardTile v-if="views[item.i]" :view="views[item.i]" :editing="editing"
                        @hide="removeTile(item.i)" />
                </GridItem>
            </GridLayout>
        </div>

        <!--
            Op een smal scherm is slepen en vergroten niet te doen: daar staan de
            tegels in de volgorde van het grote scherm onder elkaar, de teltegels
            twee aan twee en zo hoog als wat erin staat.
        -->
        <div v-else class="grid grid-cols-2 gap-4">
            <div v-for="item in stacked" :key="item.i"
                :class="item.i.startsWith('kpi.') ? 'col-span-2 sm:col-span-1' : 'col-span-2'"
                :style="item.i.startsWith('kpi.') ? {} : { height: `${heightOf(item)}px` }">
                <DashboardTile :view="views[item.i]" />
            </div>
        </div>

        <DashCard v-if="!editing && !layout.length">
            <div class="flex flex-col items-start gap-3 p-6 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-gray-500 dark:text-slate-400">
                    {{ library.length
                        ? 'Er staan geen tegels op je dashboard.'
                        : 'Je hebt (nog) geen rechten op een van de dashboardtegels. Vraag een beheerder om toegang.' }}
                </p>
                <button v-if="library.length && large" type="button"
                    class="inline-flex flex-none items-center gap-1.5 rounded-lg bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white hover:brightness-110"
                    @click="editing = true">
                    <LayoutDashboardIcon class="size-4" aria-hidden="true" />
                    Tegels kiezen
                </button>
            </div>
        </DashCard>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useDebounceFn, useMediaQuery } from '@vueuse/core';
import axios from 'axios';
import { GridItem, GridLayout } from 'grid-layout-plus';
import { CheckIcon, LayoutDashboardIcon, RotateCcwIcon } from '@lucide/vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import DashboardTile from '@/Components/Dashboard/DashboardTile.vue';
import { fillGaps } from '@/Components/Dashboard/fillGaps';
import { WIDGETS, dataFor, propsFor } from '@/Components/Dashboard/widgets';
import { showError } from '@/Utilities/notification';
import { temporarily, useTour } from '@/Composables/useTour';

const props = defineProps({
    /** [{ key, x, y, w, h }] as this person placed them, or the standard layout. */
    tiles: { type: Array, required: true },
    /** Every tile this person may place: [{ key, title, description, prop, w, h, min_w, min_h }]. */
    library: { type: Array, required: true },
    columns: { type: Number, required: true },
    /** The tallest a tile may be, in rows; the server refuses anything taller. */
    maxHeight: { type: Number, required: true },
    /** The page props, where each tile finds its data. */
    pageProps: { type: Object, required: true },
    trendDates: { type: Array, default: () => [] },
});

const editing = defineModel('editing', { type: Boolean, default: false });

const ROW_HEIGHT = 40;
const GAP = 16;
const DROP_ID = '__nieuw__';

const large = useMediaQuery('(min-width: 1024px)');

/** The tiles this screen can draw, by key: offered by the server and known here. */
const drawable = computed(() => Object.fromEntries(props.library
    .filter((widget) => WIDGETS[widget.key])
    .map((widget) => [widget.key, widget])));

const toItem = (tile) => ({
    i: tile.key,
    x: tile.x,
    y: tile.y,
    w: tile.w,
    h: tile.h,
    minW: drawable.value[tile.key].min_w,
    minH: drawable.value[tile.key].min_h,
    maxH: props.maxHeight,
});

const toLayout = (tiles) => fillGaps(
    tiles.filter((tile) => drawable.value[tile.key]).map(toItem),
    props.columns,
    { maxHeight: props.maxHeight },
);

const layout = ref(toLayout(props.tiles));

/**
 * Na elke sleep, elke maatverandering, elke tegel erbij of eraf: geen gaten.
 * Een tegel die nog uit de bibliotheek onderweg is, telt niet mee; die is er pas
 * als hij is losgelaten. Een tik later, zodat het rooster de laatste stap van
 * het slepen al verwerkt heeft.
 */
const settle = async (spare = {}) => {
    await nextTick();

    if (layout.value.some((item) => item.i === DROP_ID)) return;

    layout.value = fillGaps(layout.value, props.columns, { ...spare, maxHeight: props.maxHeight });
};

const placedItems = () => layout.value.filter((item) => item.i !== DROP_ID);

const unplaced = computed(() => {
    const placed = new Set(layout.value.map((item) => item.i));

    return Object.values(drawable.value).filter((widget) => !placed.has(widget.key));
});

/** What each tile on the dashboard draws, worked out once per change instead of once per use in the template. */
const views = computed(() => Object.fromEntries(placedItems().map(({ i: key }) => {
    const data = dataFor(key, drawable.value[key], props.pageProps);

    return [key, {
        title: drawable.value[key].title,
        tour: WIDGETS[key].tour,
        component: WIDGETS[key].component,
        attrs: data === null ? null : propsFor(key, data, { trendDates: props.trendDates }),
    }];
})));

const stacked = computed(() => [...placedItems()].sort((a, b) => a.y - b.y || a.x - b.x));

const heightOf = (item) => item.h * ROW_HEIGHT + (item.h - 1) * GAP;

const bottom = () => placedItems().reduce((lowest, item) => Math.max(lowest, item.y + item.h), 0);

/**
 * Bewaren gaat vanzelf, een tel nadat er niets meer verschuift: een sleepbeweging
 * is honderd kleine verschuivingen, en die horen één keer bewaard te worden.
 * Alleen tijdens het aanpassen: wie nooit iets verschuift, houdt de
 * standaardindeling, en krijgt een nieuwe standaard vanzelf mee.
 */
const signature = () => JSON.stringify(placedItems().map(({ i, x, y, w, h }) => [i, x, y, w, h]).sort());

let saved = signature();
const busy = ref(false);

/** @returns {Promise<boolean>} whether the server now holds the layout on screen */
const save = async () => {
    const current = signature();

    if (current === saved) return true;

    try {
        await axios.put('/dashboard/layout', {
            tiles: placedItems().map(({ i, x, y, w, h }) => ({ key: i, x, y, w, h })),
        });
        saved = current;

        return true;
    } catch (error) {
        showError(error.response?.data?.message ?? 'De indeling van je dashboard kon niet worden bewaard.');

        return false;
    }
};

const saveSoon = useDebounceFn(save, 700);

watch(signature, () => {
    if (editing.value) saveSoon();
});

/**
 * A tile put on from the library has no data yet: the page asks for that one
 * block, after the layout is saved, because the server only gathers what is on it.
 */
const fetchDataFor = async (widget) => {
    if (await save()) router.reload({ only: [widget.prop] });
};

const addTile = async (widget, at = null) => {
    if (layout.value.some((item) => item.i === widget.key)) return;

    const tile = toItem({
        key: widget.key,
        x: Math.min(at?.x ?? 0, props.columns - widget.w),
        y: at?.y ?? bottom(),
        w: widget.w,
        h: widget.h,
    });

    layout.value.push(tile);

    /** Dropped among other tiles: the grid makes room for it the way it does for a dragged one. */
    if (at) {
        await nextTick();
        grid.value?.dragEvent('dragend', tile.i, tile.x, tile.y, tile.h, tile.w);
    }

    await settle({ keepPlace: widget.key });
    fetchDataFor(widget);
};

const removeTile = (key) => {
    layout.value = layout.value.filter((item) => item.i !== key);
    settle();
};

const resetLayout = async () => {
    busy.value = true;

    try {
        const { data } = await axios.delete('/dashboard/layout');
        layout.value = toLayout(data.tiles);
        saved = signature();
        router.reload();
    } catch (error) {
        showError(error.response?.data?.message ?? 'De standaardindeling kon niet worden teruggezet.');
    } finally {
        busy.value = false;
    }
};

const finish = async () => {
    if (await save()) editing.value = false;
};

/**
 * Slepen vanuit de bibliotheek. De browser meldt tijdens het slepen niet overal
 * waar de muis is (Firefox geeft nullen), dus die wordt op het document
 * bijgehouden. Komt de muis boven het dashboard, dan krijgt het rooster een
 * onzichtbare tegel van de juiste maat die meeschuift: zo maken de andere
 * tegels al plaats voordat je loslaat.
 */
const grid = ref(null);
const wrapper = ref(null);
const mouse = { x: 0, y: 0 };
let dropAt = null;

const trackMouse = (event) => {
    mouse.x = event.clientX;
    mouse.y = event.clientY;
};

onMounted(() => document.addEventListener('dragover', trackMouse));
onBeforeUnmount(() => document.removeEventListener('dragover', trackMouse));

const overGrid = () => {
    const rect = wrapper.value?.getBoundingClientRect();

    return rect && mouse.x > rect.left && mouse.x < rect.right && mouse.y > rect.top && mouse.y < rect.bottom
        ? rect
        : null;
};

const startLibraryDrag = (event, widget) => {
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', widget.key);
};

const dragFromLibrary = (widget) => {
    if (!grid.value) return;

    const rect = overGrid();

    if (rect && !layout.value.some((item) => item.i === DROP_ID)) {
        layout.value.push({ i: DROP_ID, x: 0, y: bottom(), w: widget.w, h: widget.h });
    }

    const index = layout.value.findIndex((item) => item.i === DROP_ID);
    const item = grid.value.getItem(DROP_ID);

    if (index === -1 || !item) return;

    if (item.wrapper) item.wrapper.style.display = 'none';

    const box = rect ?? wrapper.value.getBoundingClientRect();
    const top = mouse.y - box.top;
    const left = mouse.x - box.left;

    Object.assign(item.state, { top, left });
    const position = item.calcXY(top, left);

    if (rect) {
        grid.value.dragEvent('dragstart', DROP_ID, position.x, position.y, widget.h, widget.w);
        dropAt = { x: layout.value[index].x, y: layout.value[index].y };
    } else {
        grid.value.dragEvent('dragend', DROP_ID, position.x, position.y, widget.h, widget.w);
        layout.value = layout.value.filter((entry) => entry.i !== DROP_ID);
        dropAt = null;
    }
};

/**
 * Waar de muis het rooster raakt, in kolommen en rijen. Voor een tegel die zo
 * snel is losgelaten dat de meeschuivende tegel er nog niet was.
 */
const cellUnder = (rect) => ({
    x: Math.max(0, Math.min(props.columns - 1, Math.floor((mouse.x - rect.left) / (rect.width / props.columns)))),
    y: Math.max(0, Math.floor((mouse.y - rect.top) / (ROW_HEIGHT + GAP))),
});

const dropFromLibrary = (widget) => {
    const rect = overGrid();
    const at = rect ? (dropAt ?? cellUnder(rect)) : null;

    if (layout.value.some((item) => item.i === DROP_ID)) {
        grid.value?.dragEvent('dragend', DROP_ID, dropAt?.x ?? 0, dropAt?.y ?? 0, widget.h, widget.w);
        layout.value = layout.value.filter((item) => item.i !== DROP_ID);
    }

    dropAt = null;

    if (at) addTile(widget, at);
};

/**
 * The rondleiding turns arranging on for its steps, and shows moving, resizing
 * and hiding on one tile, the top left one, rather than on every tile at once.
 */
const firstTile = () => [...(wrapper.value?.querySelectorAll('[data-tour="dashboard.tile"]') ?? [])]
    .map((element) => ({ element, rect: element.getBoundingClientRect() }))
    .sort((a, b) => a.rect.top - b.rect.top || a.rect.left - b.rect.left)[0]?.element ?? null;

useTour('lavoro', { openArrange: () => temporarily(editing, true) }, {
    spots: {
        'dashboard.tile': firstTile,
        'dashboard.tile.hide': () => firstTile()?.querySelector('[data-tour="dashboard.tile.hide"]') ?? null,
    },
});
</script>

<style>
.dashboard-grid {
    --vgl-placeholder-bg: var(--color-lavoro-blue, #2563eb);
    --vgl-placeholder-opacity: 15%;
    --vgl-resizer-size: 14px;
    --vgl-resizer-border-color: var(--color-lavoro-blue, #2563eb);
    --vgl-resizer-border-width: 3px;
}

.dashboard-grid .vgl-item--placeholder {
    border-radius: 0.75rem;
}

.dashboard-grid .vgl-item__resizer {
    z-index: 20;
    right: 4px;
    bottom: 4px;
}

.dashboard-grid .vgl-item--dragging {
    opacity: 0.9;
    filter: drop-shadow(0 12px 24px rgb(15 23 42 / 0.18));
}
</style>
