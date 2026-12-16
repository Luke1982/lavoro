<template>
    <IndexHeaderComponent ref="header" title="Onderhoudscontracten" subtitle="Overzicht van alle onderhoudscontracten"
        search-url="/maintenancecontracts" search-placeholder="Zoek..." :search-other-params="filterParams"
        add-label="Voeg contract toe" @add="showCreateDrawer = true"
        :can-add="canCreateMaintenanceContract()"
        :has-active-filters="Boolean(customerFilter) || Boolean(statusFilter)">
        <template #actions>
            <TourButton tour="contracten" />
        </template>
        <template #filters>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Klant</label>
                <div class="sm:col-span-2">
                    <ComboBox :options="customerOptions" v-model="customerFilter" placeholder="Alle klanten"
                        :has-external-searching="customersUseAjax" :searching="customersSearching"
                        @change="searchCustomers" />
                </div>
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Status</label>
                <div class="sm:col-span-2">
                    <ComboBox :options="statusFilterOptions" v-model="statusFilter" placeholder="Alle statussen" />
                </div>
            </div>
        </template>
    </IndexHeaderComponent>

    <PaginationComponent v-if="(maintenanceContracts.links || []).length" :paginator="maintenanceContracts"
        :params="{ search: searchParam, ...filterParams }" class="border-b border-gray-200 dark:border-slate-700/60" />

    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="maintenanceContracts.data?.length">
            <div
                class="hidden md:grid md:grid-cols-12 font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm p-4 bg-lavoro-lightgray dark:bg-slate-800/50">
                <SortableColumnHeader class="col-span-3" column="customer">Klant</SortableColumnHeader>
                <SortableColumnHeader class="col-span-2" column="title">Contract</SortableColumnHeader>
                <SortableColumnHeader class="col-span-2" column="period">Periode</SortableColumnHeader>
                <SortableColumnHeader v-if="hasPermission('maintenancecontract.see_financials')" class="col-span-2"
                    column="price">Prijs</SortableColumnHeader>
                <div v-else class="col-span-2">Prijs</div>
                <div class="col-span-2">Status</div>
                <div class="col-span-1 text-right">Acties</div>
            </div>
            <div v-for="contract in maintenanceContracts.data" :key="contract.id" data-tour="contracts.row"
                class="relative md:grid md:grid-cols-12 p-4 pr-14 md:pr-4 text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2 md:items-center">
                <div class="flex flex-col py-1 md:py-0 md:col-span-3">
                    <span class="block md:hidden font-semibold text-xs text-gray-500 dark:text-slate-400">Klant</span>
                    <Link :href="`/maintenancecontracts/${contract.id}`" class="text-gray-900 dark:text-slate-100 hover:underline">
                        {{ contract.customer?.name }}
                    </Link>
                </div>
                <div class="flex flex-col py-1 md:py-0 md:col-span-2">
                    <span class="block md:hidden font-semibold text-xs text-gray-500 dark:text-slate-400">Contract</span>
                    <Link :href="`/maintenancecontracts/${contract.id}`" class="font-medium text-gray-900 dark:text-slate-100 hover:underline">
                        {{ contract.display_title }}
                    </Link>
                </div>
                <div class="flex flex-col py-1 md:py-0 md:col-span-2">
                    <span class="block md:hidden font-semibold text-xs text-gray-500 dark:text-slate-400">Periode</span>
                    <span class="text-gray-500 dark:text-slate-400">
                        {{ nlDate(contract.start_date) }} – {{ contract.end_date ? nlDate(contract.end_date) : 'heden' }}
                    </span>
                </div>
                <div class="flex flex-col py-1 md:py-0 md:col-span-2">
                    <span class="block md:hidden font-semibold text-xs text-gray-500 dark:text-slate-400">Prijs</span>
                    <span class="text-gray-500 dark:text-slate-400">
                        <div v-if="hasPermission('maintenancecontract.see_financials')">
{{ nlCurrency(contract.price) }} / {{ contract.price_interval }}
                        </div>
                    </span>
                </div>
                <div class="flex flex-col py-1 md:py-0 md:col-span-2" data-cell="status">
                    <span class="block md:hidden font-semibold text-xs text-gray-500 dark:text-slate-400">Status</span>
                    <EditableTextField type="combobox" :model-value="contract.status" :options="statusEditOptions"
                        :readonly="!hasPermission('maintenancecontract.update')" :decoration="false"
                        @update="val => updateContractStatus(contract, val)">
                        <template #display>
                            <span :class="['inline-flex items-center rounded px-2 py-0.5 text-xs font-medium border whitespace-nowrap', maintenanceContractStatusClasses(contract.status)]">
                                {{ maintenanceContractStatusText(contract.status) }}
                            </span>
                        </template>
                    </EditableTextField>
                </div>
                <div class="absolute right-4 top-4 md:static md:col-span-1 md:flex md:justify-end" data-cell="actions">
                    <div v-if="hasPermission('maintenancecontract.delete')" class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2">
                        <TrashIcon class="h-5 w-5 cursor-pointer text-red-500" @click="deleteContract(contract.id)" />
                    </div>
                </div>
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <ClipboardDocumentCheckIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Geen onderhoudscontracten gevonden</p>
            </div>
        </div>
    </BoxComponent>

    <PaginationComponent v-if="(maintenanceContracts.links || []).length" :paginator="maintenanceContracts"
        :params="{ search: searchParam, ...filterParams }" class="border-t border-gray-200 dark:border-slate-700/60" />

    <MaintenanceContractCreateDrawer v-model="showCreateDrawer" :customers="allCustomers"
        :customers-use-ajax="customersUseAjax" :templates="contractTemplates"
        :contract-interval-options="contractIntervalOptions" />
</template>

<script setup>
import { withListSort } from '@/Composables/useListSort'
import SortableColumnHeader from '@/Components/UI/SortableColumnHeader.vue'
import { ref, computed, watch } from 'vue'
import { Link, useForm, router } from '@inertiajs/vue3'
import { ClipboardDocumentCheckIcon, TrashIcon } from '@heroicons/vue/24/outline'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import MaintenanceContractCreateDrawer from '@/Components/MaintenanceContracts/MaintenanceContractCreateDrawer.vue'
import { useComboSearch } from '@/Composables/useComboSearch'
import TourButton from '@/Components/Tour/TourButton.vue'
import { useTour } from '@/Composables/useTour'
import { canCreateMaintenanceContract, hasPermission, nlDate, nlCurrency, maintenanceContractStatusText, maintenanceContractStatusClasses } from '@/Utilities/Utilities'
import { withAssistantFilter } from '@/Utilities/assistantFilter'

const props = defineProps({
    maintenanceContracts: { type: Object, required: true },
    allCustomers: { type: Array, default: () => [] },
    customersUseAjax: { type: Boolean, default: false },
    contractIntervalOptions: { type: Array, default: () => [] },
    contractTemplates: { type: Array, default: () => [] },
    search: { type: String, default: '' },
    onlyStatus: { type: String, default: '' },
})

const searchParam = props.search

const showCreateDrawer = ref(false)
const header = ref(null)

const { options: customerOptions, searching: customersSearching, search: searchCustomers } =
    useComboSearch('customers', props.allCustomers, props.customersUseAjax)

const statusFilterOptions = [
    { id: 'actief', name: 'Actief' },
    { id: 'toekomstig', name: 'Toekomstig' },
    { id: 'verlopen', name: 'Verlopen' },
    { id: 'geannuleerd', name: 'Geannuleerd' },
]
// Only the two states someone can actually set from the UI -- toekomstig/verlopen
// are always date-derived, never a real user choice.
const statusEditOptions = [
    { id: 'actief', name: 'Actief' },
    { id: 'geannuleerd', name: 'Geannuleerd' },
]

const urlParams = new URLSearchParams(window.location.search)
const customerFilter = ref(urlParams.get('customer_id') ? Number(urlParams.get('customer_id')) : null)
const statusFilter = ref(props.onlyStatus || null)

const filterParams = computed(() => ({
    customer_id: customerFilter.value || undefined,
    onlyStatus: statusFilter.value || undefined,
}))

function applyFilters() {
    router.get('/maintenancecontracts', withAssistantFilter(withListSort({ ...filterParams.value, search: searchParam || undefined })), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

watch(customerFilter, applyFilters)
watch(statusFilter, applyFilters)

/**
 * Picking the status a contract already has deselects it. That is no choice, so
 * nothing is sent: an empty status would otherwise read as "not cancelled".
 */
function updateContractStatus(contract, value) {
    if (!value) return
    router.patch(`/maintenancecontracts/${contract.id}`, { cancelled: value === 'geannuleerd' }, {
        preserveScroll: true,
        preserveState: true,
    })
}

function deleteContract(id) {
    if (!confirm('Weet je zeker dat je dit onderhoudscontract wilt verwijderen?')) return
    useForm({}).delete(`/maintenancecontracts/${id}`, { preserveScroll: true, preserveState: true })
}

const firstRow = () => document.querySelector('[data-tour="contracts.row"]')

/** The contracten rondleiding opens the filters and the drawer for a new contract, and closes them again. */
useTour('contracten', {
    openFilters: () => header.value?.openFilters() ?? null,
    openCreate: () => {
        if (showCreateDrawer.value) return null
        showCreateDrawer.value = true

        return () => { showCreateDrawer.value = false }
    },
}, {
    spots: {
        'contracts.status': () => firstRow()?.querySelector('[data-cell=status]') ?? null,
        'contracts.delete': () => firstRow()?.querySelector('[data-cell=actions] div') ?? null,
    },
})
</script>
