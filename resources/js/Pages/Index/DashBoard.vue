<template>
    <div class="flex flex-col gap-4 pb-4">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-slate-50">Dashboard</h1>
                <p class="mt-0.5 text-sm text-gray-500 dark:text-slate-400">
                    Welkom terug, {{ firstName }}! <span aria-hidden="true">👋</span>
                </p>
            </div>

            <div class="flex flex-none items-center gap-2">
            <TourButton tour="lavoro" data-tour="dashboard.tour" assistant-spot="dashboard.assistant" />
            <!--
                Schuiven en vergroten kan alleen met een muis op een groot
                scherm; op een telefoon staan de tegels onder elkaar.
            -->
            <button v-if="library.length" type="button" :aria-pressed="editing" data-tour="dashboard.arrange"
                class="hidden items-center gap-2 rounded-lg border px-3.5 py-2.5 text-sm font-medium shadow-lavoro-box transition-colors lg:inline-flex dark:shadow-none"
                :class="editing
                    ? 'border-lavoro-blue bg-lavoro-blue/10 text-lavoro-blue dark:border-blue-500 dark:text-blue-300'
                    : 'border-gray-200 bg-white text-gray-800 hover:bg-gray-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800'"
                @click="editing = !editing">
                <LayoutDashboardIcon class="size-4" aria-hidden="true" />
                <span>Indeling aanpassen</span>
            </button>
            <Menu as="div" class="relative flex-none" data-tour="dashboard.period">
                <MenuButton
                    class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3.5 py-2.5 text-sm font-medium text-gray-800 shadow-lavoro-box hover:bg-gray-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:shadow-none dark:hover:bg-slate-800">
                    <CalendarIcon class="size-4 text-gray-400 dark:text-slate-500" aria-hidden="true" />
                    <span>{{ period.range_label }}</span>
                    <ChevronDownIcon class="size-4 text-gray-400 dark:text-slate-500" aria-hidden="true" />
                </MenuButton>
                <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100"
                    leave-to-class="opacity-0">
                    <MenuItems
                        class="absolute right-0 z-30 mt-2 w-56 origin-top-right overflow-hidden rounded-lg bg-white py-1 shadow-lg outline-1 outline-black/5 dark:bg-slate-800 dark:outline-white/10">
                        <MenuItem v-for="option in periodOptions" :key="option.value" v-slot="{ active }">
                        <button type="button" @click="selectPeriod(option.value)"
                            :class="['flex w-full items-center justify-between px-4 py-2.5 text-left text-sm', active ? 'bg-gray-50 dark:bg-slate-700' : '', option.value === period.value ? 'font-semibold text-gray-900 dark:text-slate-50' : 'text-gray-700 dark:text-slate-200']">
                            {{ option.title }}
                            <CheckIcon v-if="option.value === period.value" class="size-4 text-lavoro-blue dark:text-blue-400"
                                aria-hidden="true" />
                        </button>
                        </MenuItem>
                    </MenuItems>
                </transition>
            </Menu>

            <!--
                Dezelfde vier soorten en dezelfde la als de plusknop op mobiel:
                dit is één plek erbij om ze te openen, geen tweede manier om ze
                aan te maken. Staat er niets in dat deze persoon mag aanmaken,
                dan is er ook geen knop.
            -->
            <Menu v-if="createActions.length" as="div" class="relative flex-none" data-tour="dashboard.create">
                <MenuButton
                    class="inline-flex items-center gap-2 rounded-lg bg-lavoro-blue px-3.5 py-2.5 text-sm font-semibold text-white shadow-lavoro-box hover:brightness-110 dark:shadow-none">
                    <PlusIcon class="size-4" aria-hidden="true" />
                    <span>Nieuw</span>
                    <ChevronDownIcon class="size-4 opacity-70" aria-hidden="true" />
                </MenuButton>
                <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100"
                    leave-to-class="opacity-0">
                    <MenuItems
                        class="absolute right-0 z-30 mt-2 w-56 origin-top-right overflow-hidden rounded-lg bg-white py-1 shadow-lg outline-1 outline-black/5 dark:bg-slate-800 dark:outline-white/10">
                        <MenuItem v-for="action in createActions" :key="action.id" v-slot="{ active }">
                        <button type="button" @click="startCreating(action)"
                            :class="['flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm text-gray-700 dark:text-slate-200', active ? 'bg-gray-50 dark:bg-slate-700' : '']">
                            <span class="flex size-7 flex-none items-center justify-center rounded-lg bg-lavoro-blue/10">
                                <component :is="navIcon(action.icon)" class="size-4 text-lavoro-blue dark:text-blue-400" />
                            </span>
                            {{ action.label }}
                        </button>
                        </MenuItem>
                    </MenuItems>
                </transition>
            </Menu>
            </div>
        </header>

        <CreateDrawer v-model="creatingOpen" :action="creatingAction" />

        <DashboardGrid v-model:editing="editing" :tiles="tiles" :library="library" :columns="columns"
            :max-height="maxHeight" :page-props="$props" :trend-dates="trendDates" />
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/vue';
import { CalendarIcon, CheckIcon, ChevronDownIcon, LayoutDashboardIcon, PlusIcon } from '@lucide/vue';
import dayjs from '@/Utilities/dayjs';
import { useMenu } from '@/Composables/useMenu.js';
import { navIcon } from '@/Navigation/icons';
import CreateDrawer from '@/Components/Layout/CreateDrawer.vue';
import DashboardGrid from '@/Components/Dashboard/DashboardGrid.vue';
import TourButton from '@/Components/Tour/TourButton.vue';

const props = defineProps({
    period: { type: Object, required: true },
    periodOptions: { type: Array, default: () => [] },
    /** [{ key, x, y, w, h }]: the tiles on this person's dashboard. */
    tiles: { type: Array, default: () => [] },
    /** Every tile this person may place, on the dashboard or not. */
    library: { type: Array, default: () => [] },
    columns: { type: Number, default: 30 },
    maxHeight: { type: Number, default: 30 },
    kpis: { type: Array, default: null },
    openOrders: { type: Object, default: null },
    mapPoints: { type: Object, default: null },
    agenda: { type: Array, default: null },
    upcomingInspections: { type: Array, default: null },
    recentOrders: { type: Array, default: null },
    openTickets: { type: Array, default: null },
    serviceMap: { type: Object, default: null },
});

/**
 * De soorten records die deze persoon mag aanmaken komen uit het menu, net als
 * bij de plusknop op mobiel. Wie er een bijzet, zet hem op beide plekken bij.
 */
const { createActions } = useMenu();

const creatingOpen = ref(false);
const creatingAction = ref(null);

const startCreating = (action) => {
    creatingAction.value = action;
    creatingOpen.value = true;
};

const editing = ref(false);

const firstName = computed(() => (usePage().props.auth?.user?.name ?? '').split(' ')[0] || 'collega');

const selectPeriod = (value) => {
    router.get('/', { period: value }, { preserveScroll: true, replace: true });
};

/**
 * Eén datum per staafje, zodat de tooltip de dag bij de naam kan noemen.
 *
 * Bewust via dayjs en niet via toISOString(): die rekent naar UTC om, en ten
 * oosten van Greenwich is lokale middernacht daar de dag ervoor — dan schuift de
 * hele reeks een dag op en noemt de tooltip de verkeerde dag.
 */
const trendDates = computed(() => {
    const dates = [];
    const end = dayjs(props.period.end);

    for (let day = dayjs(props.period.start); !day.isAfter(end); day = day.add(1, 'day')) {
        dates.push(day.format('YYYY-MM-DD'));
    }

    return dates;
});
</script>
