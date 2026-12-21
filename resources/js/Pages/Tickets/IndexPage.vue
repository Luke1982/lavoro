<template>
    <div
        class="bg-white dark:bg-slate-900 rounded-md border border-gray-200 dark:border-slate-800/60 shadow-sm dark:shadow-none mb-4 overflow-hidden">
        <h2 class="sr-only">Ticket statistieken</h2>
        <div data-tour="tickets.counts"
            class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 divide-y divide-gray-100 md:divide-y-0 md:divide-x md:divide-gray-100 dark:md:divide-slate-800 dark:divide-slate-700/60">
            <div class="p-6">
                <StatCard label="Open" :value="openCount" :baseline="avgCount" :delta="openPctVsAvg" type="open" />
            </div>
            <div class="p-6">
                <StatCard label="In behandeling" :value="pendingCount" :baseline="avgCount"
                    :delta="pendingPctVsAvg" type="pending" />
            </div>
            <div class="p-6">
                <StatCard label="Wacht op klant" :value="waitingCount" :baseline="avgCount"
                    :delta="waitingPctVsAvg" type="waiting" />
            </div>
            <div class="p-6">
                <StatCard label="Gesloten" :value="closedCount" :baseline="avgCount" :delta="closedPctVsAvg"
                    type="closed" />
            </div>
        </div>
    </div>

    <IndexHeaderComponent ref="header" title="Storingen" subtitle="Overzicht van alle storingen" search-url="/tickets"
        search-placeholder="Onderwerp, product, type, serienummer of klant" :paginator="false"
        :search-other-params="computedOtherParams" :has-active-filters="hasActiveFilters">
        <template #actions>
            <TourButton tour="storingen" data-tour="tickets.tour" />
            <button type="button" data-tour="tickets.map" @click="openMap()"
                class="rounded-lavoro-sm bg-lavoro-blue text-white pl-3 pr-2 sm:px-5 py-3 cursor-pointer text-sm flex items-center">
                <MapIcon class="size-5 inline-block mr-2" />
                <span class="hidden sm:inline">Kaart</span>
            </button>
        </template>
        <template #filters>
            <div class="flex flex-col gap-4 w-full">
                <div class="flex flex-col md:flex-row gap-4 w-full">
                    <div class="flex-1">
                        <ComboBox :options="statusOptions" v-model="selectedStatuses" multiple label="Statussen"
                            placeholder="Filter op status" :initial-ids="selectedStatuses" />
                    </div>
                    <div class="flex-1">
                        <ComboBox :options="priorityOptions" v-model="selectedPriorities" multiple
                            label="Prioriteiten" placeholder="Filter op prioriteit"
                            :initial-ids="selectedPriorities" />
                    </div>
                </div>
                <div class="flex flex-col md:flex-row gap-4 w-full">
                    <div class="flex-1">
                        <TextInput v-model="statusCodeSearch" label="Storingscode"
                            placeholder="Filter op storingscode" />
                    </div>
                    <div class="flex-1">
                        <ComboBox :options="closedByOptions" v-model="selectedClosedByIds" multiple
                            label="Gesloten door" placeholder="Filter op gebruiker"
                            :initial-ids="selectedClosedByIds" />
                    </div>
                </div>
            </div>
        </template>
    </IndexHeaderComponent>

    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="tickets.data.length">
            <div
                class="hidden lg:flex items-center font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm bg-lavoro-lightgray dark:bg-slate-800/50">
                <div class="w-10 flex-none flex items-center justify-center">
                    <AnimatedCheckbox :model-value="allOnPageSelected" @update:model-value="togglePage" />
                </div>
                <div class="flex-1 grid grid-cols-[repeat(18,minmax(0,1fr))] p-4">
                    <SortableColumnHeader class="col-span-3" column="subject">Onderwerp</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="product">Product</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="type">Type</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-1" column="serial">Serienr.</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="customer">Klant</SortableColumnHeader>
                    <div class="col-span-3">Adres</div>
                    <SortableColumnHeader class="col-span-2" column="priority">Prioriteit</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="status">Status</SortableColumnHeader>
                    <div class="col-span-1 text-right">Acties</div>
                </div>
            </div>
            <div v-auto-animate>
            <div v-for="ticket in tickets.data" :key="ticket.id" role="row" data-tour="tickets.row"
                class="flex items-center text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2">
                <div class="w-10 flex-none flex items-center justify-center self-stretch">
                    <AnimatedCheckbox data-cell="check" :model-value="isSelected(ticket.id)"
                        @update:model-value="toggle(ticket.id)" />
                </div>
                <div class="flex-1 grid grid-cols-[repeat(18,minmax(0,1fr))] p-4">
                <div class="col-span-[15] lg:col-span-3 flex flex-col">
                    <Link :href="`/tickets/${ticket.id}`" class="font-bold mb-1 text-lavoro-darkerblue">
                        {{ ticket.subject }}
                    </Link>
                    <div v-if="ticket.asset?.active_contracts?.length" class="mt-1" data-tour="tickets.contract">
                        <ContractBadge :contracts="ticket.asset.active_contracts" :asset-id="ticket.asset.id" />
                    </div>
                    <div class="flex flex-wrap gap-1 lg:hidden mt-1">
                        <span
                            :class="['inline-flex items-center rounded px-2 py-0.5 text-xs font-medium ring-1 ring-inset', ticketStatusClasses(ticket.status)]">
                            {{ ticket.status }}
                        </span>
                        <span
                            :class="['inline-flex items-center rounded px-2 py-0.5 text-xs font-medium ring-1 ring-inset', ticketPriorityClasses(ticket.priority)]">
                            {{ ticket.priority }}
                        </span>
                    </div>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2 text-slate-700 dark:text-slate-300">
                    {{ ticket.asset.product.brand.name }} {{ ticket.asset.product.model }}
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2">
                    <Link :href="`/producttypes?search=${ticket.asset.product.product_type.name}`"
                        class="text-lavoro-darkerblue underline">
                        {{ ticket.asset.product.product_type.name }}
                    </Link>
                </div>
                <div class="col-span-1 items-center hidden lg:flex pr-2">
                    <Link :href="`/assets/${ticket.asset.id}`" class="text-lavoro-darkerblue underline truncate"
                        :title="ticket.asset.serial_number">
                        {{ ticket.asset.serial_number }}
                    </Link>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2">
                    <div v-if="ticket.asset.customer" class="flex flex-col min-w-0">
                        <Link :href="`/customers/${ticket.asset.customer.id}`"
                            class="text-lavoro-darkerblue underline truncate">
                            {{ ticket.asset.customer.name }}
                        </Link>
                        <Link v-if="ticket.asset.linked_location" :href="`/locations/${ticket.asset.linked_location.id}`"
                            class="text-xs text-lavoro-blue dark:text-blue-400 truncate"
                            :title="ticket.asset.linked_location.title">
                            {{ ticket.asset.linked_location.title }}
                        </Link>
                    </div>
                    <span v-else class="text-slate-400">&mdash;</span>
                </div>
                <div class="col-span-3 items-center hidden lg:flex pr-2">
                    <a v-if="addressSource(ticket).address" :href="mapsLinkFromCustomer(addressSource(ticket))"
                        target="_blank" rel="noopener"
                        class="text-lavoro-darkerblue underline truncate" :title="formatAddress(addressSource(ticket))">
                        {{ formatAddress(addressSource(ticket)) }}
                    </a>
                    <span v-else class="text-slate-400">&mdash;</span>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2" data-cell="priority">
                    <EditableTextField type="combobox" v-model="ticket.priority" :options="priorityRowOptions"
                        :readonly="!hasPermission('ticket.alter_priority')" :decoration="false" class="w-full"
                        @update:modelValue="value => updatePriority(ticket, value)">
                        <template #display>
                            <BadgeComponent :color="priorityBadgeColor(ticket.priority)" :has-dot="false">
                                {{ ticket.priority }}
                            </BadgeComponent>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2">
                    <span
                        :class="['inline-flex items-center rounded px-2 py-1 text-xs font-medium ring-1 ring-inset', ticketStatusClasses(ticket.status)]">
                        {{ ticket.status }}
                    </span>
                </div>
                <div class="col-span-[3] lg:col-span-1 flex items-center justify-end">
                    <div class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2">
                        <Link :href="`/tickets/${ticket.id}`" class="text-sm text-lavoro-darkerblue">
                            <EyeIcon class="h-5 w-5" />
                        </Link>
                    </div>
                </div>
                </div>
            </div>
            </div>
            <div class="flex justify-between bg-white dark:bg-slate-900 rounded-b-lavoro-sm p-4">
                <PageRecordCountComponent :total="tickets.total" :per-page="tickets.per_page" label="storingen" />
                <PaginationComponent :paginator="tickets" />
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <AlertCircleIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Geen storingen gevonden</p>
            </div>
        </div>
    </BoxComponent>

    <BulkEditBar :selection="selection" title="Storingen bewerken" noun="storingen" ids-key="ticket_ids"
        url="/tickets/bulk-update" :fields="bulkFields" tour="tickets.bulk">
        <TraySelectionButton kind="ticket" :ids="selectedIds" data-tour="tickets.tray" @placed="selection.clear" />
    </BulkEditBar>
</template>

<script setup>
import { withListSort } from '@/Composables/useListSort'
import SortableColumnHeader from '@/Components/UI/SortableColumnHeader.vue'
import TraySelectionButton from '@/Components/Tray/TraySelectionButton.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref, watch, onMounted } from 'vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import BulkEditBar from '@/Components/UI/BulkEditBar.vue'
import { usePageSelection } from '@/Composables/usePageSelection'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import PageRecordCountComponent from '@/Components/UI/PageRecordCountComponent.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import StatCard from '@/Components/UI/StatCard.vue'
import AnimatedCheckbox from '@/Components/UI/AnimatedCheckbox.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import ContractBadge from '@/Components/MaintenanceContracts/ContractBadge.vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { useTour, addressStartingTour } from '@/Composables/useTour'
import { EyeIcon, AlertCircleIcon, MapIcon } from '@lucide/vue'
import { formatAddress, hasPermission, mapsLinkFromCustomer, ticketStatusClasses, ticketPriorityClasses } from '@/Utilities/Utilities'
import { opensWithAssistantFilter } from '@/Utilities/assistantFilter'
import { openWindow } from '@/Utilities/windows'

const props = defineProps({
    tickets: { type: Object, required: true },
    search: { type: String, default: '' },
    openCount: { type: Number, required: true },
    pendingCount: { type: Number, required: true },
    waitingCount: { type: Number, required: true },
    closedCount: { type: Number, required: true },
    avgCount: { type: Number, required: true },
    openPctVsAvg: { type: Number, required: true },
    pendingPctVsAvg: { type: Number, required: true },
    waitingPctVsAvg: { type: Number, required: true },
    closedPctVsAvg: { type: Number, required: true },
    activeStatuses: { type: Array, default: () => [] },
    activePriorities: { type: Array, default: () => [] },
    statusOptions: { type: Array, default: () => [] },
    priorityOptions: { type: Array, default: () => [] },
    activeStatusCodeSearch: { type: String, default: '' },
    activeClosedByIds: { type: Array, default: () => [] },
    closedByOptions: { type: Array, default: () => [] },
})

const selectedStatuses = ref(props.activeStatuses.slice())
const selectedPriorities = ref(props.activePriorities.slice())
const statusCodeSearch = ref(props.activeStatusCodeSearch)
const selectedClosedByIds = ref(props.activeClosedByIds.slice())

watch(selectedStatuses, val => localStorage.setItem('ticketFilter_statuses', val.join(',')))
watch(selectedPriorities, val => localStorage.setItem('ticketFilter_priorities', val.join(',')))
watch(statusCodeSearch, val => localStorage.setItem('ticketFilter_statusCode', val))
watch(selectedClosedByIds, val => localStorage.setItem('ticketFilter_closedByIds', val.join(',')))

const computedOtherParams = computed(() => ({
    statuses: selectedStatuses.value.join(','),
    priorities: selectedPriorities.value.join(','),
    status_code_search: statusCodeSearch.value,
    closed_by_ids: selectedClosedByIds.value.join(','),
}))

const hasActiveFilters = computed(() =>
    selectedStatuses.value.length > 0 || selectedPriorities.value.length > 0
    || !!statusCodeSearch.value || selectedClosedByIds.value.length > 0
)

onMounted(() => {
    if (opensWithAssistantFilter()) return
    if (props.activeStatuses.length || props.activePriorities.length || props.activeStatusCodeSearch || props.activeClosedByIds.length) return
    const lsStatuses = (localStorage.getItem('ticketFilter_statuses') || '').split(',').filter(Boolean)
    const lsPriorities = (localStorage.getItem('ticketFilter_priorities') || '').split(',').filter(Boolean)
    const lsStatusCode = localStorage.getItem('ticketFilter_statusCode') || ''
    const lsClosedByIds = (localStorage.getItem('ticketFilter_closedByIds') || '').split(',').filter(Boolean)
    if (!lsStatuses.length && !lsPriorities.length && !lsStatusCode && !lsClosedByIds.length) return
    selectedStatuses.value = lsStatuses
    selectedPriorities.value = lsPriorities
    statusCodeSearch.value = lsStatusCode
    selectedClosedByIds.value = lsClosedByIds
    router.get('/tickets', withListSort({
        statuses: lsStatuses.join(','),
        priorities: lsPriorities.join(','),
        status_code_search: lsStatusCode,
        closed_by_ids: lsClosedByIds.join(','),
    }), { replace: true, preserveState: true, preserveScroll: true })
})

const selection = usePageSelection(() => props.tickets.data)
const { selectedIds, isSelected, toggle, allOnPageSelected, togglePage } = selection


/** The server takes a status and priority by their Dutch value, so that is what the options carry. */
const byValue = options => options.map(option => ({ id: option.name, name: option.name }))

const bulkFields = computed(() => [
    hasPermission('ticket.change_status')
        && { key: 'status', label: 'Status', kind: 'choice', options: byValue(props.statusOptions), placeholder: 'Selecteer status' },
    hasPermission('ticket.alter_priority')
        && { key: 'priority', label: 'Prioriteit', kind: 'choice', options: byValue(props.priorityOptions), placeholder: 'Selecteer prioriteit' },
].filter(Boolean))

// Combobox options for the inline priority editor: id kept equal to the display
// value so it can bind directly to ticket.priority without an id<->name lookup.
const priorityRowOptions = computed(() => byValue(props.priorityOptions))

function priorityBadgeColor(priority) {
    const p = (priority || '').toLowerCase()
    if (p === 'hoog') return 'red'
    if (p === 'normaal') return 'yellow'
    if (p === 'laag') return 'green'
    return 'gray'
}

function updatePriority(ticket, value) {
    router.patch(`/tickets/${ticket.id}`, { priority: value }, { preserveScroll: true, preserveState: true })
}

/**
 * A ticket's work happens at the asset's location when it has one, otherwise at
 * the customer's own address. Both shapes carry address/postal_code/city.
 */
function addressSource(ticket) {
    return ticket.asset.linked_location ?? ticket.asset.customer ?? {}
}


const mapAddress = () => `/tickets/map?${new URLSearchParams(computedOtherParams.value)}`

function openMap(address = mapAddress()) {
    openWindow(address, 'ticketsMap')
}

const header = ref(null)
const firstRow = () => document.querySelector('[data-tour="tickets.row"]')

/**
 * The faults rondleiding opens the filters, points at the first storing and its
 * cells, and ticks it so the bar along the bottom shows what can be done with a
 * selection.
 */
useTour('storingen', {
    openMapWithTour: () => {
        openMap(addressStartingTour(mapAddress(), 'kaart'))
    },
    openFilters: () => header.value?.openFilters() ?? null,
    selectFirstTicket: () => {
        const first = props.tickets.data[0]
        if (!first || selectedIds.value.includes(first.id)) return null
        const previous = [...selectedIds.value]
        selectedIds.value = [...previous, first.id]

        return () => { selectedIds.value = previous }
    },
}, {
    spots: {
        'tickets.check': () => firstRow()?.querySelector('[data-cell=check]') ?? null,
        'tickets.priority': () => firstRow()?.querySelector('[data-cell=priority]') ?? null,
    },
})
</script>
