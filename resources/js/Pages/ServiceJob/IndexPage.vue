<template>
    <IndexHeaderComponent title="Periodieke controles" subtitle="Overzicht van alle keuringen, over alle werkbonnen heen"
        search-url="/servicejobs" search-label="Zoek binnen periodieke controles"
        search-placeholder="Zoek op machine, serienummer, klant, plaats of werkbonnummer"
        :search-other-params="otherParams" :has-active-filters="activeFilters.length > 0">
        <template #filters>
            <ListFilters :filters="filters" :query="query" class="grid grid-cols-1 gap-2 sm:grid-cols-3" />
            <div class="flex flex-col mt-4">
                <div class="flex items-center gap-3">
                    <SwitchComponent :model-value="onlyFaults || null" @update:model-value="value => visit({ onlyFaults: value ? 1 : null })" />
                    <span class="text-sm font-bold text-gray-900 dark:text-slate-200">Alleen buiten de afwijking</span>
                </div>
                <p class="text-xs text-gray-400 dark:text-slate-500 mt-1">
                    Toont keuringen met minstens één meting buiten de maximale afwijking, de meegekeurde onderdelen
                    meegeteld.
                </p>
            </div>
        </template>
    </IndexHeaderComponent>

    <div v-auto-animate class="flex flex-wrap items-center gap-2" :class="activeFilters.length ? 'mb-4' : ''">
        <button v-for="filter in activeFilters" :key="filter.key" type="button" v-tooltip="'Klik om dit filter te wissen'"
            class="inline-flex items-center gap-x-1.5 rounded-md px-3 py-2 text-xs font-medium text-gray-700 ring-1 ring-inset ring-gray-200 bg-white dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-700 cursor-pointer transition-colors hover:ring-gray-300 hover:bg-gray-50 dark:hover:bg-slate-700"
            @click="visit(filter.clear)">
            <span class="text-gray-400 dark:text-slate-400">{{ filter.label }}:</span>
            {{ filter.value }}
        </button>
        <div v-if="activeFilters.length" key="clear-all"
            class="flex p-2 items-center text-lavoro-blue dark:text-blue-400 font-semibold text-sm cursor-pointer"
            @click="clearAllFilters">
            <RotateCcwIcon class="h-5 w-5 mr-1" />Wis filters
        </div>
    </div>

    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="jobs.data.length">
            <div
                class="hidden lg:grid grid-cols-13 gap-x-2 font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm p-4 bg-lavoro-lightgray dark:bg-slate-800/50">
                <SortableColumnHeader class="col-span-3" column="machine">Machine</SortableColumnHeader>
                <SortableColumnHeader class="col-span-2" column="customer">Klant</SortableColumnHeader>
                <SortableColumnHeader class="col-span-2" column="service_order">Werkbon</SortableColumnHeader>
                <SortableColumnHeader class="col-span-2" column="completed_on">Afgerond</SortableColumnHeader>
                <div class="col-span-3">Uitkomst</div>
                <div class="col-span-1 text-right">Acties</div>
            </div>
            <div v-auto-animate>
                <div v-for="job in jobs.data" :key="job.id" role="row" data-row="servicejob"
                    class="grid grid-cols-13 gap-x-2 p-4 text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2 items-center">
                    <div class="col-span-11 lg:col-span-3 flex flex-col min-w-0">
                        <Link :href="`/servicejobs/${job.id}`" class="font-bold mb-1 text-lavoro-darkerblue truncate">
                            {{ job.machine || 'Keuring' }}
                        </Link>
                        <span v-if="machineDetails(job)" class="text-xs text-gray-500 dark:text-slate-400 truncate">
                            {{ machineDetails(job) }}
                        </span>
                        <span v-if="job.parts_count" class="text-xs text-gray-500 dark:text-slate-400">
                            + {{ job.parts_count }} {{ job.parts_count === 1 ? 'onderdeel' : 'onderdelen' }}
                        </span>
                        <span class="text-xs text-gray-500 dark:text-slate-400 lg:hidden">
                            {{ job.customer || '—' }}<template v-if="job.service_order"> · {{ job.service_order.number }}</template>
                        </span>
                        <span class="text-xs text-gray-500 dark:text-slate-400 lg:hidden">{{ completion(job) }}</span>
                        <div class="flex flex-wrap gap-2 mt-2 lg:hidden">
                            <BadgeComponent :color="outcomeColor(job.outcome)" :has-dot="false" size="sm">
                                {{ job.outcome }}
                            </BadgeComponent>
                            <BadgeComponent v-if="job.fault_count" color="red" :has-dot="false" size="sm">
                                {{ job.fault_count }} buiten afwijking
                            </BadgeComponent>
                        </div>
                    </div>
                    <div class="col-span-2 hidden lg:flex items-center text-slate-700 dark:text-slate-300 min-w-0">
                        <span class="truncate">{{ job.customer || '—' }}</span>
                    </div>
                    <div class="col-span-2 hidden lg:flex flex-col text-slate-700 dark:text-slate-300 min-w-0">
                        <template v-if="job.service_order">
                            <Link :href="`/serviceorders/${job.service_order.id}`"
                                class="font-medium text-gray-900 dark:text-slate-100 hover:underline">
                                {{ job.service_order.number }}
                            </Link>
                            <span v-if="job.service_order.order_date" class="text-xs text-gray-500 dark:text-slate-400">
                                {{ nlDate(job.service_order.order_date) }}
                            </span>
                        </template>
                        <span v-else>—</span>
                    </div>
                    <div class="col-span-2 hidden lg:flex flex-col text-slate-700 dark:text-slate-300 min-w-0">
                        <template v-if="job.completed_on">
                            <span class="whitespace-nowrap">{{ nlDate(job.completed_on) }}</span>
                            <span v-if="job.completed_by" class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                {{ job.completed_by }}
                            </span>
                        </template>
                        <span v-else class="text-gray-400 dark:text-slate-500">Nog open</span>
                    </div>
                    <div class="col-span-3 hidden lg:flex flex-wrap items-center gap-2">
                        <BadgeComponent :color="outcomeColor(job.outcome)" :has-dot="false" size="sm">
                            {{ job.outcome }}
                        </BadgeComponent>
                        <BadgeComponent v-if="job.fault_count" color="red" :has-dot="false" size="sm"
                            tooltip="Metingen buiten hun maximale afwijking, de meegekeurde onderdelen meegeteld">
                            {{ job.fault_count }} buiten afwijking
                        </BadgeComponent>
                    </div>
                    <div class="col-span-2 lg:col-span-1 flex items-center justify-end">
                        <div class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2 flex">
                            <Link :href="`/servicejobs/${job.id}`" class="text-sm text-lavoro-darkerblue">
                                <EyeIcon class="h-5 w-5" />
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex justify-between bg-white dark:bg-slate-900 rounded-b-lavoro-sm p-4">
                <PageRecordCountComponent :total="jobs.total" :per-page="perPage" label="keuringen" />
                <PaginationComponent :paginator="jobs" />
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400 dark:text-slate-500">
                <ClipboardCheckIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Geen keuringen gevonden</p>
            </div>
        </div>
    </BoxComponent>
</template>

<script setup>
import SortableColumnHeader from '@/Components/UI/SortableColumnHeader.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ListFilters from '@/Components/UI/ListFilters.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import PageRecordCountComponent from '@/Components/UI/PageRecordCountComponent.vue'
import { ClipboardCheckIcon, EyeIcon, RotateCcwIcon } from '@lucide/vue'
import { nlDate } from '@/Utilities/Utilities'
import { useQueryParams } from '@/Composables/useQueryParams'

const props = defineProps({
    jobs: { type: Object, required: true },
    search: { type: String, default: '' },
    state: { type: String, default: null },
    outcome: { type: String, default: null },
    productType: { type: Number, default: null },
    onlyFaults: { type: Boolean, default: false },
    perPage: { type: Number, default: 20 },
    outcomes: { type: Array, default: () => [] },
    productTypes: { type: Array, default: () => [] },
})

const { params, visit } = useQueryParams()

const STATES = [
    { id: 'open', name: 'Open' },
    { id: 'done', name: 'Afgerond' },
]

const OUTCOME_COLORS = {
    'Goedkeur': 'green',
    'Afkeur': 'red',
    'Goedkeur na reparatie': 'yellow',
    'Tijdelijke goedkeur': 'yellow',
}

const filters = computed(() => [
    { param: 'state', placeholder: 'Open en afgerond', everything: 'Open en afgerond', options: STATES },
    { param: 'outcome', placeholder: 'Alle uitkomsten', everything: 'Alle uitkomsten', options: props.outcomes },
    { param: 'productType', placeholder: 'Alle producttypes', everything: 'Alle producttypes', options: props.productTypes },
])

const query = computed(() => ({
    state: props.state,
    outcome: props.outcome,
    productType: props.productType,
}))

/** What the search keeps from the address as it is, so typing never throws a filter or the page size away. */
const otherParams = computed(() => Object.fromEntries(
    Object.entries(params.value).filter(([key]) => key !== 'search' && key !== 'page')
))

const nameOf = (options, id) => options.find(option => option.id === id)?.name

/** Each filter in effect as a pill; clicking it takes that filter away again. */
const activeFilters = computed(() => [
    props.state && { key: 'state', label: 'Status', value: nameOf(STATES, props.state), clear: { state: null } },
    props.outcome && { key: 'outcome', label: 'Uitkomst', value: nameOf(props.outcomes, props.outcome), clear: { outcome: null } },
    props.productType && { key: 'productType', label: 'Producttype', value: nameOf(props.productTypes, props.productType), clear: { productType: null } },
    props.onlyFaults && { key: 'onlyFaults', label: 'Meting', value: 'Buiten de afwijking', clear: { onlyFaults: null } },
].filter(Boolean))

function clearAllFilters() {
    visit({ state: null, outcome: null, productType: null, onlyFaults: null })
}

function outcomeColor(outcome) {
    return OUTCOME_COLORS[outcome] ?? 'gray'
}

function machineDetails(job) {
    return [job.serial_number, job.product_type].filter(Boolean).join(' · ')
}

function completion(job) {
    if (!job.completed_on) return 'Nog open'

    return 'Afgerond ' + nlDate(job.completed_on) + (job.completed_by ? ' door ' + job.completed_by : '')
}
</script>
