<template>
    <IndexHeaderComponent title="Aankomende activiteiten" subtitle="Machines en storingen die gepland moeten worden"
        :icon="CalendarCogIcon" search-url="/upcomingactivities"
        search-placeholder="Zoek op klantnaam, merk, model of serienummer" :search-other-params="searchOtherParams"
        local-storage-key="upcomingActivitiesSearch" input-id="upcomingActivitiesSearchInput">
        <template #actions>
            <div class="flex flex-col sm:flex-row gap-2 sm:gap-4 items-end sm:items-stretch">
                <TourButton tour="activiteiten" data-tour="activities.tour" />
                <SelectMenuComponent v-model="form.days" :icon="daysIcon" :spin="loading" :options="daysOptions"
                    data-tour="activities.days" />
                <button type="button" data-tour="activities.map" @click="openMap()"
                    class="rounded-lavoro-sm bg-lavoro-blue text-white pl-3 pr-2 sm:px-5 py-3 cursor-pointer text-sm flex items-center">
                    <MapIcon class="size-5 inline-block mr-2" />
                    <span class="hidden sm:inline">Kaart</span>
                </button>
            </div>
        </template>
    </IndexHeaderComponent>
    <div class="mb-4 flex flex-wrap items-start gap-2">
        <UpcomingAssetsFilters v-if="view === 'table'" :options="table.filters" :query="table.query"
            data-tour="activities.filters" />
        <div class="ml-auto flex flex-wrap items-center justify-end gap-x-4 gap-y-2">
            <div v-if="contractAssets.choosable || contractAssets.forced" data-tour="activities.contracts"
                class="flex flex-wrap items-center gap-2 text-sm text-gray-700 dark:text-slate-300">
                <span>Contractmachines</span>
                <SegmentedToggle v-model="contractFilter" :options="contractFilterOptions"
                    :disabled="contractAssets.forced" v-tooltip="contractToggleTitle" />
            </div>
            <SegmentedToggle v-model="chosenView" :options="viewOptions" data-tour="activities.views" />
        </div>
    </div>
    <UpcomingAssetsTable v-if="view === 'table'" :table="table" v-model:selected-assets="form.selectedAssets"
        v-model:selected-tickets="form.selectedTickets" />
    <div v-if="view === 'list' && expiredAssets.length > 0" class="mb-8">
        <h3 class="text-lg font-medium text-red-600 dark:text-red-400 mb-4">Klanten met vervallen machines</h3>
        <div v-for="mainAsset in expiredAssets" :key="`expiredAsset${mainAsset.id}`"
            :id="`customer-section-${mainAsset.customer.id}`" class="my-8">
            <CustomerUpcomingActivity :main-asset="mainAsset" v-model:selected-assets="form.selectedAssets"
                v-model:selected-tickets="form.selectedTickets" :selection-state="selectionState"
                :get-non-planned-tickets="getNonPlannedTickets" :get-planned-tickets="getPlannedTickets"
                @select-all="selectAllFor" :is-expired="true" />
        </div>
    </div>
    <div v-if="view === 'list' && upcomingAssets.length > 0" class="mb-8">
        <h3 class="text-lg font-medium text-green-600 dark:text-green-400 mb-4">Klanten met aankomende machines</h3>

        <div v-for="mainAsset in upcomingAssets" :key="`mainAsset${mainAsset.id}`"
            :id="`customer-section-${mainAsset.customer.id}`" class="my-8">
            <CustomerUpcomingActivity :main-asset="mainAsset" v-model:selected-assets="form.selectedAssets"
                v-model:selected-tickets="form.selectedTickets" :selection-state="selectionState"
                :get-non-planned-tickets="getNonPlannedTickets" :get-planned-tickets="getPlannedTickets"
                @select-all="selectAllFor" />
        </div>
    </div>
    <div v-if="canCreateWorkOrder !== 'no' && canCreateServiceOrder" class="h-40" aria-hidden="true"></div>
    <div class="fixed z-30 transition-[bottom,right] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
        :style="{ bottom: `${corner.bottom + 16}px`, right: `${corner.right + 16}px` }">
        <div v-auto-animate class="flex flex-col gap-2" data-tour="activities.workorder">
            <p v-if="form.errors.assets"
                class="rounded-md bg-red-50 p-2 text-sm text-red-700 shadow-lg ring-1 ring-red-600/20 dark:ring-red-500/30 dark:bg-red-950 dark:text-red-300">
                {{ form.errors.assets }}
            </p>
            <button v-if="canCreateWorkOrder === 'yes' && canCreateServiceOrder"
                @click="createServiceOrder(false)" v-auto-animate
                class="cursor-pointer bg-amber-700 hover:bg-amber-800 dark:bg-amber-600 dark:hover:bg-amber-700 text-white p-2 rounded-md disabled:bg-red-600 disabled:cursor-not-allowed transition-colors shadow-lg">
                <ClipboardDocumentCheckIcon class="w-6 h-6 inline-block mr-2" />
                <span>Maak een werkbon aan en blijf hier</span>
            </button>
            <button v-if="canCreateWorkOrder !== 'no' && canCreateServiceOrder"
                :disabled="canCreateWorkOrder !== 'yes'" @click="createServiceOrder(true)" v-auto-animate
                class="cursor-pointer bg-amber-700 hover:bg-amber-800 dark:bg-amber-600 dark:hover:bg-amber-700 text-white p-2 rounded-md disabled:bg-red-600 disabled:cursor-not-allowed transition-colors shadow-lg">
                <ClipboardDocumentCheckIcon class="w-6 h-6 inline-block mr-2" />
                <span v-if="canCreateWorkOrder === 'yes'">Maak een werkbon aan en open die</span>
                <span v-else-if="canCreateWorkOrder === 'diffCustomers'">Selecteer storingen en keuringen van één
                    klant</span>
                <span v-else-if="canCreateWorkOrder === 'diffLocations'">Selecteer storingen en keuringen op één
                    adres</span>
            </button>
            <button v-if="canCreateWorkOrder === 'yes' && canCreateServiceOrder"
                @click="createServiceOrderAndPlan" v-auto-animate
                class="cursor-pointer bg-blue-600 hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-600 text-white p-2 rounded-md disabled:bg-red-600 disabled:cursor-not-allowed transition-colors shadow-lg">
                <CalendarIcon class="w-6 h-6 inline-block mr-2" />
                <span>Maak werkbon en plan deze in</span>
            </button>
        </div>
    </div>
    <div v-if="planningModalOpen" class="fixed inset-0 bg-gray-900 bg-opacity-50 z-40" @click="closePlanningModal">
    </div>
    <div v-if="planningModalOpen" class="fixed inset-0 flex items-center justify-center z-50 p-4" v-auto-animate>
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col"
            @click.stop>
            <div class="p-4 border-b dark:border-slate-700">
                <h3 class="text-lg font-medium text-gray-900 dark:text-slate-100">Plan Werkbon</h3>
            </div>
            <div class="p-4 overflow-y-auto" v-auto-animate>
                <div v-if="!eventForm.service_order_id" class="text-center p-4">
                    <p>Werkbon aanmaken...</p>
                </div>
                <div v-else-if="!eventSuccessfullyCreated">
                    <div class="flex flex-wrap -mx-2">
                        <div class="w-full lg:w-1/2 px-2 mb-4">
                            <TextInput v-model="eventForm.start_date" label="Startdatum" type="date" class="w-full"
                                :has-error="Boolean(eventForm.errors.start)" :error-message="eventForm.errors.start" />
                        </div>
                        <div class="w-full lg:w-1/2 px-2 mb-4">
                            <TextInput v-model="eventForm.start_time" label="Starttijd" type="time" class="w-full"
                                :has-error="Boolean(eventForm.errors.start)" :error-message="eventForm.errors.start" />
                        </div>
                        <div class="w-full lg:w-1/2 px-2 mb-4">
                            <TextInput v-model="eventForm.end_date" label="Einddatum" type="date" class="w-full"
                                :has-error="Boolean(eventForm.errors.end)" :error-message="eventForm.errors.end" />
                        </div>
                        <div class="w-full lg:w-1/2 px-2 mb-4">
                            <TextInput v-model="eventForm.end_time" label="Eindtijd" type="time" class="w-full"
                                :has-error="Boolean(eventForm.errors.end)" :error-message="eventForm.errors.end" />
                        </div>
                        <div class="w-full px-2 mb-4">
                            <ComboBox v-model="eventForm.event_type_id" :options="eventTypes" label="Type"
                                class="w-full" />
                        </div>
                        <div class="w-full px-2 mb-4">
                            <ComboBox v-model="eventForm.executing_user_ids" :options="allUsers"
                                label="Uitvoerende gebruikers" class="w-full" :multiple="true" />
                            <p v-if="eventForm.errors.executing_user_ids"
                                class="text-sm text-red-600 dark:text-red-400 mt-1">
                                {{ eventForm.errors.executing_user_ids }}
                            </p>
                        </div>
                    </div>
                    <CollisionList v-if="collisionWarning.collision" :collision="collisionWarning.collision"
                        @alternative="takeAlternative" />
                </div>
                <div v-else class="text-center p-4">
                    <p class="text-lg text-green-600 dark:text-green-400">Werkbon succesvol ingepland!</p>
                </div>
            </div>
            <div class="p-4 border-t dark:border-slate-700 flex justify-end gap-2" v-if="eventForm.service_order_id">
                <div v-if="!eventSuccessfullyCreated" class="flex gap-2">
                    <button @click="closePlanningModal"
                        class="px-4 py-2 bg-gray-200 text-gray-800 rounded-md hover:bg-gray-300 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600">
                        Annuleren
                    </button>
                    <button @click="submitEvent" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700"
                        :disabled="eventForm.processing">
                        {{ collisionWarning.collision ? 'Toch opslaan' : 'Opslaan' }}
                    </button>
                </div>
                <div v-else class="flex gap-2">
                    <button @click="closePlanningModal"
                        class="px-4 py-2 bg-gray-200 text-gray-800 rounded-md hover:bg-gray-300 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600">
                        Sluiten
                    </button>
                    <a :href="`/serviceorders/${eventForm.service_order_id}`"
                        class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 flex items-center">
                        Naar werkbon
                    </a>
                    <a :href="calendarHref"
                        class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 flex items-center">
                        Naar planner
                    </a>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import ComboBox from '@/Components/UI/ComboBox.vue';
import SelectMenuComponent from '@/Components/UI/SelectMenuComponent.vue';
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue';
import TourButton from '@/Components/Tour/TourButton.vue';
import { useTour, addressStartingTour } from '@/Composables/useTour';
import { useBottomBars } from '@/Composables/useBottomBars.js';
import { ClipboardDocumentCheckIcon, CalendarIcon } from '@heroicons/vue/24/outline';
import { CalendarDaysIcon, LoaderCircle, MapIcon, CalendarCogIcon, LayoutListIcon, TableIcon } from '@lucide/vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { watch, ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { formatLocalDateAsISO, hasPermission, localToUtcDatetime, nlTime } from '@/Utilities/Utilities';
import { EVERY_ADDRESS, countPicked, withPicks, withoutPicks, workPick, workSelectionState } from '@/Utilities/workSelection';
import { useQueryParams } from '@/Composables/useQueryParams';
import { useUpcomingContractAssets } from '@/Composables/useUpcomingContractAssets';
import TextInput from '@/Components/UI/TextInput.vue';
import axios from 'axios';
import CollisionList from '@/Components/Planner/CollisionList.vue';
import { alternativeMoments, useInlineCollisions } from '@/Composables/useCollisionConfirm.js';
import CustomerUpcomingActivity from '@/Components/CustomerUpcomingActivity.vue';
import UpcomingAssetsFilters from '@/Components/ActivityList/UpcomingAssetsFilters.vue';
import UpcomingAssetsTable from '@/Components/ActivityList/UpcomingAssetsTable.vue';
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue';
import { showError, showSuccess } from '@/Utilities/notification.js';
import { openWindow } from '@/Utilities/windows.js';

const { view, table, upcomingAssets, expiredAssets, eventTypes, allUsers, contractAssets } = defineProps({
    /** 'list': a card per customer, 'table': a row per machine. */
    view: {
        type: String,
        required: true
    },
    /** Only sent for the table view. */
    table: {
        type: Object,
        default: null
    },
    /** Only sent for the list view. */
    upcomingAssets: {
        type: Array,
        default: () => []
    },
    expiredAssets: {
        type: Array,
        default: () => []
    },
    eventTypes: {
        type: Array,
        default: () => []
    },
    allUsers: {
        type: Array,
        default: () => []
    },
    /** { filter, marked, forced, choosable }: machines under a running maintenance contract. */
    contractAssets: {
        type: Object,
        required: true
    }
});

const form = useForm({
    days: new URL(window.location).searchParams.get('days') ?? '60',
    selectedAssets: [],
    selectedTickets: [],
});

const loading = ref(false);
const planningModalOpen = ref(false);
const eventSuccessfullyCreated = ref(false);
const createdEvent = ref(null);

const calendarHref = computed(() => {
    if (!createdEvent.value) return '/planner';
    const params = new URLSearchParams({
        gotodate: createdEvent.value.start.split('T')[0],
        highlightevent: createdEvent.value.id,
        executing_user_ids: (createdEvent.value.executing_users || []).map(u => u.id).join(','),
    });
    return `/planner?${params.toString()}`;
});

const eventForm = useForm({
    service_order_id: null,
    start_date: '',
    start_time: '',
    end_date: '',
    end_time: '',
    event_type_id: eventTypes[0]?.id || null,
    executing_user_ids: [],
    eventable_type: '\\App\\Models\\ServiceOrder',
    name: 'Werkbon ingepland',
    status: 'Gepland',
});

const collisionWarning = useInlineCollisions(() => [
    eventForm.start_date, eventForm.start_time, eventForm.end_date, eventForm.end_time, eventForm.executing_user_ids,
]);

const daysIcon = computed(() => loading.value ? LoaderCircle : CalendarDaysIcon);

const { params, visit } = useQueryParams();

/** A search keeps the view, the window and the table's filters, but starts on page 1. */
const searchOtherParams = computed(() => Object.fromEntries(
    Object.entries(params.value).filter(([key]) => key !== 'search' && key !== 'page')
));

const viewOptions = [
    { value: 'list', label: 'Per klant', icon: LayoutListIcon },
    { value: 'table', label: 'Tabel', icon: TableIcon },
];

/** Follows the toggle at once; the page itself follows `view` once the other view has loaded. */
const chosenView = ref(view);
watch(() => view, (value) => { chosenView.value = value; });
watch(chosenView, (value) => {
    if (value !== view) {
        visit({ view: value });
    }
});

const { filter: contractFilter } = useUpcomingContractAssets(() => contractAssets);

const contractFilterOptions = [
    { value: 'only', label: 'Alleen' },
    { value: 'mixed', label: 'Gemengd' },
    { value: 'hide', label: 'Verbergen' },
];

const contractToggleTitle = computed(() => ({
    only: 'Alleen machines onder een onderhoudscontract',
    mixed: 'Alle machines; die onder een onderhoudscontract hebben een label',
    hide: contractAssets.forced
        ? 'Machines onder een onderhoudscontract zijn voor iedereen verborgen (Instellingen)'
        : 'Machines onder een onderhoudscontract verborgen',
})[contractFilter.value]);

/** A werkbon is for one customer and one place, so a selection spanning two cannot become one. */
const canCreateWorkOrder = computed(() => workSelectionState(form.selectedAssets, form.selectedTickets));

watch([() => form.selectedAssets, () => form.selectedTickets], () => form.clearErrors('assets'));

const canCreateServiceOrder = computed(() => hasPermission('serviceorder.create'));

const daysOptions = [
    { value: '60', title: 'Aankomende 60 dagen', shortTitle: '60' },
    { value: '90', title: 'Aankomende 90 dagen', shortTitle: '90' },
    { value: '180', title: 'Aankomende 180 dagen', shortTitle: '180' },
    { value: '365', title: 'Aankomende 365 dagen', shortTitle: '365' },
]

watch(() => form.days, (newValue) => {
    loading.value = true;
    visit({ days: newValue }, {
        onFinish: () => {
            loading.value = false;
            showSuccess(`Activiteiten voor de aankomende ${newValue} dagen zijn geladen.`);
        },
    });
});

const createServiceOrder = (redirect) => {
    if (canCreateWorkOrder.value !== 'yes') {
        return;
    }
    form.transform(data => {
        return {
            ...data,
            customer_id: data.selectedTickets.length > 0
                ? data.selectedTickets[0].customer_id
                : data.selectedAssets[0].customer_id,
            tickets: data.selectedTickets.map(ticket => ticket.id),
            assets: data.selectedAssets.map(asset => asset.id),
            redirect
        };
    }).post('/serviceorders', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('selectedAssets', 'selectedTickets');
        }
    });
};

const createServiceOrderAndPlan = () => {
    if (canCreateWorkOrder.value !== 'yes') {
        return;
    }
    planningModalOpen.value = true;
    const transformedData = {
        ...form.data(),
        customer_id: form.selectedTickets.length > 0
            ? form.selectedTickets[0].customer_id
            : form.selectedAssets[0].customer_id,
        tickets: form.selectedTickets.map(ticket => ticket.id),
        assets: form.selectedAssets.map(asset => asset.id),
        json: true
    };

    axios.post('/serviceorders', transformedData)
        .then(response => {
            if (response.data.id) {
                eventForm.service_order_id = response.data.id;
                const now = new Date();
                eventForm.start_date = formatLocalDateAsISO(now);
                eventForm.start_time = now.toTimeString().slice(0, 5);
                now.setHours(now.getHours() + 1);
                eventForm.end_date = formatLocalDateAsISO(now);
                eventForm.end_time = now.toTimeString().slice(0, 5);
                eventForm.executing_user_ids = [usePage().props.auth.user.id];
                form.reset('selectedAssets', 'selectedTickets');
            } else {
                closePlanningModal();
                showError('Kon werkbon niet aanmaken.');
            }
        })
        .catch(error => {
            console.error(error);
            closePlanningModal();
            showError('Er is een fout opgetreden bij het aanmaken van de werkbon.');
        });
};

/** Plans at the free time the warning offers. */
const takeAlternative = (alternative) => {
    const { start, end } = alternativeMoments(alternative);
    eventForm.start_date = formatLocalDateAsISO(start);
    eventForm.start_time = nlTime(start);
    eventForm.end_date = formatLocalDateAsISO(end);
    eventForm.end_time = nlTime(end);
    submitEvent();
};

const submitEvent = () => {
    const eventData = {
        ...eventForm.data(),
        eventable_id: eventForm.service_order_id,
        start: localToUtcDatetime(eventForm.start_date, eventForm.start_time).slice(0, 16),
        end: localToUtcDatetime(eventForm.end_date, eventForm.end_time).slice(0, 16),
        ...collisionWarning.allow(),
    };

    axios.post('/api/events', eventData)
        .then((response) => {
            showSuccess('Werkbon succesvol ingepland.');
            createdEvent.value = response.data;
            eventSuccessfullyCreated.value = true;
        })
        .catch(error => {
            if (collisionWarning.caught(error)) return;
            if (error.response && error.response.data && error.response.data.errors) {
                eventForm.setError(error.response.data.errors);
            } else {
                console.error(error);
                showError('Er is een onbekende fout opgetreden.');
            }
        });
};

const closePlanningModal = () => {
    planningModalOpen.value = false;
    eventSuccessfullyCreated.value = false;
    createdEvent.value = null;
    eventForm.reset();
    eventForm.clearErrors();
};

const getNonPlannedTickets = tickets => {
    return tickets.filter(ticket => ticket.service_order_id === null);
};
const getPlannedTickets = tickets => {
    return tickets.filter(ticket => ticket.service_order_id !== null);
};

/**
 * The picks for one customer: their machines in the list and the storingen of those that
 * still wait for a werkbon, at one address or, by default, at every address. A customer in
 * both the expired and the upcoming part of the list is the same customer with the same
 * machines, so each machine counts once.
 */
const picksFor = (customerId, locationId = EVERY_ADDRESS) => {
    const machines = new Map();
    [...upcomingAssets, ...expiredAssets]
        .filter(main => main.customer?.id === customerId)
        .flatMap(main => main.customer.upcoming_assets ?? [])
        .filter(asset => locationId === EVERY_ADDRESS || (asset.resolved_location_id ?? null) === locationId)
        .forEach(asset => machines.set(asset.id, asset));

    return {
        machines: [...machines.values()].map(asset => workPick(asset.id, customerId, asset.resolved_location_id)),
        tickets: [...machines.values()].flatMap(asset => [...(asset.pending_tickets ?? []), ...(asset.open_tickets ?? [])]
            .filter(ticket => ticket.service_order_id === null)
            .map(ticket => workPick(ticket.id, customerId, asset.resolved_location_id))),
    };
};

/** How much of a customer, or of one of their addresses, is ticked: for its select-all box. */
const selectionState = (customerId, locationId = EVERY_ADDRESS) => {
    const { machines, tickets } = picksFor(customerId, locationId);
    const total = machines.length + tickets.length;
    const ticked = countPicked(form.selectedAssets, machines) + countPicked(form.selectedTickets, tickets);

    return { all: total > 0 && ticked === total, some: ticked > 0 && ticked < total };
};

/** Ticks everything of a customer, or of one of their addresses; with all of it ticked already, unticks it. */
const selectAllFor = (customerId, locationId = EVERY_ADDRESS) => {
    const { machines, tickets } = picksFor(customerId, locationId);
    const change = selectionState(customerId, locationId).all ? withoutPicks : withPicks;

    form.selectedAssets = change(form.selectedAssets, machines);
    form.selectedTickets = change(form.selectedTickets, tickets);
};

const scrollToCustomerSection = (id) => {
    const el = document.getElementById(`customer-section-${id}`);
    if (!el) return;
    let container = window;
    let parent = el.parentElement;
    while (parent && parent !== document.body) {
        if (/(auto|scroll)/.test(getComputedStyle(parent).overflowY)) { container = parent; break; }
        parent = parent.parentElement;
    }
    if (container === window) {
        const currentTop = window.scrollY || document.documentElement.scrollTop;
        window.scrollTo({ top: currentTop + el.getBoundingClientRect().top, behavior: 'smooth' });
    } else {
        container.scrollTo({ top: el.offsetTop, behavior: 'smooth' });
    }
};

/**
 * A pin clicked on the map window points at its customer here: the list scrolls to their
 * card, the table narrows to their machines.
 */
const showCustomer = (id) => {
    if (view === 'table') {
        if (table.filters.customers.some(customer => customer.id === id)) {
            visit({ customer: id });
        }
    } else {
        scrollToCustomerSection(id);
    }
    window.focus();
};

const onMapMessage = (event) => {
    if (event.origin === window.location.origin && event.data?.type === 'scrollToCustomer') {
        showCustomer(event.data.id);
    }
};

onMounted(() => {
    window.scrollToCustomer = showCustomer;
    window.addEventListener('message', onMapMessage);
});

onBeforeUnmount(() => {
    delete window.scrollToCustomer;
    window.removeEventListener('message', onMapMessage);
});

/** The werkbon buttons stand above whatever bar lies along the bottom. */
const { corner } = useBottomBars();

/** The map shows what the page shows: the same window, and the contract machines left out or not. */
const mapAddress = () => {
    const query = new URLSearchParams({ days: form.days });
    if (params.value.contracts) {
        query.set('contracts', params.value.contracts);
    }
    return `/upcomingactivities/map?${query}`;
};

const openMap = (address = mapAddress()) => openWindow(address, 'customerMap');

/**
 * The rondleiding of this page ticks the first machine on the screen, in
 * either view, so the buttons that make a werkbon of a selection show.
 */
const firstMachine = () => {
    if (view === 'table') {
        const row = table.rows.data[0];
        return row ? workPick(row.id, row.customer_id, row.location_id) : null;
    }
    const main = [...expiredAssets, ...upcomingAssets].find((candidate) => candidate.customer?.upcoming_assets?.length);
    const asset = main?.customer.upcoming_assets[0];
    return asset ? workPick(asset.id, main.customer.id, asset.resolved_location_id) : null;
};

useTour('activiteiten', {
    showTable: () => {
        if (view === 'table') {
            return null;
        }
        const previous = chosenView.value;
        chosenView.value = 'table';

        return () => { chosenView.value = previous; };
    },
    openMapWithTour: () => {
        openMap(addressStartingTour(mapAddress(), 'kaart'));
    },
    selectFirstMachine: () => {
        const machine = firstMachine();
        if (!machine || form.selectedAssets.some((asset) => asset.id === machine.id)) {
            return null;
        }
        const previous = [...form.selectedAssets];
        form.selectedAssets = [...previous, machine];

        return () => { form.selectedAssets = previous; };
    },
}, {
    spots: {
        'activities.checked': () => document.querySelector('[data-tour="activities.check"]:checked'),
    },
});
</script>
