<template>
    <BoxComponent extra-classes="flex flex-col h-full" padding="flex-1 min-h-0 overflow-y-auto" data-tour="planner.unplanned">
        <div class="flex flex-col gap-2">
            <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 px-3 pt-2">
                <div class="text-xs text-lavoro-dark dark:text-slate-200 truncate">Niet ingeplande werkbonnen</div>
                <div class="flex items-center gap-2 ml-auto">
                    <span class="text-xs text-gray-500 dark:text-slate-400 cursor-pointer select-none"
                        @click="showContractOrders = !showContractOrders">
                        Contractwerkbonnen<template v-if="contractOrderCount"> ({{ contractOrderCount }})</template>
                    </span>
                    <SwitchComponent v-model="showContractOrders" :title="contractSwitchTitle" data-tour="planner.unplanned.contract" />
                </div>
            </div>

            <div v-if="listedServiceOrders.length" class="px-3">
                <label data-tour="planner.unplanned.search" class="flex items-center gap-1.5 border border-gray-300 dark:border-slate-700 rounded px-2 py-1 focus-within:border-lavoro-blue">
                    <MagnifyingGlassIcon class="size-3.5 text-gray-400 shrink-0" />
                    <input v-model="searchQuery" type="text" placeholder="Zoeken op nummer, klant, plaats of omschrijving..."
                        class="flex-1 min-w-0 text-xs bg-transparent focus:outline-none" />
                </label>
            </div>

            <div ref="listEl" class="flex flex-col divide-y divide-lavoro-gray-150 dark:divide-slate-800" v-auto-animate>
                <div v-for="so in visibleServiceOrders" :key="so.id" draggable="true" @dragstart="onDragStart($event, so)"
                    @contextmenu="onContextMenu($event, so)" :data-so-id="so.id" data-tour="planner.unplanned.card"
                    class="group cursor-grab active:cursor-grabbing select-none p-3 transition"
                    :class="so.id === highlightId ? 'rounded-md ring-2 ring-inset ring-emerald-500 bg-emerald-50/60 dark:bg-emerald-900/15' : ''"
                    :title="`Sleep naar de planning om in te plannen — werkbon #${so.id}`">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold text-gray-900 dark:text-slate-100 flex items-center gap-1">
                            #{{ so.id }}
                            <ExclamationTriangleIcon v-if="so.events_count > 0" class="size-4 text-amber-500"
                                v-tooltip="`Let op: deze werkbon heeft al ${so.events_count} eerdere afspra(a)k(en) gekoppeld`" />
                            <FolderIcon v-if="so.project" class="size-4 text-gray-500 dark:text-slate-400"
                                v-tooltip="`Hoort bij project ${so.project.title}`" />
                            <span v-if="so.maintenance_contract_id"
                                v-tooltip="`Komt uit onderhoudscontract #${so.maintenance_contract_id}`"
                                class="rounded-full bg-purple-50 px-1.5 py-0.5 text-[10px] font-medium text-purple-700 ring-1 ring-inset ring-purple-600/20 dark:bg-purple-900/20 dark:text-purple-300 dark:ring-purple-500/30">
                                Contract
                            </span>
                        </span>
                        <span v-if="so.order_date" class="text-xs text-gray-400 dark:text-slate-500 shrink-0">{{
                            nlDate(so.order_date) }}</span>
                    </div>
                    <ServiceOrderCardDetails :service-order="so" :max-tasks="maxVisibleTasks" />
                </div>

                <div v-if="serviceOrders.length === 0"
                    class="flex flex-col items-center justify-center gap-2 py-10 text-center text-sm text-gray-500 dark:text-slate-400">
                    <CheckCircleIcon class="size-8 text-emerald-500" />
                    Alle werkbonnen zijn ingepland.
                </div>

                <div v-else-if="listedServiceOrders.length === 0"
                    class="flex flex-col items-center justify-center gap-2 px-3 py-10 text-center text-sm text-gray-500 dark:text-slate-400">
                    <DocumentCheckIcon class="size-8 text-gray-300 dark:text-slate-600" />
                    Alleen contractwerkbonnen open — zet de schakelaar aan om ze te tonen.
                </div>

                <div v-else-if="filteredServiceOrders.length === 0"
                    class="flex flex-col items-center justify-center gap-2 py-10 text-center text-sm text-gray-500 dark:text-slate-400">
                    <MagnifyingGlassIcon class="size-8 text-gray-300 dark:text-slate-600" />
                    Geen werkbonnen gevonden voor "{{ searchQuery }}".
                </div>
            </div>

            <button v-if="filteredServiceOrders.length > maxVisible" type="button"
                class="flex items-center justify-center gap-1 px-3 py-2 text-xs font-medium text-lavoro-blue dark:text-blue-400 hover:underline"
                @click="isExpanded = !isExpanded">
                <template v-if="isExpanded">
                    <ChevronUpIcon class="size-3.5" />
                    Toon minder
                </template>
                <template v-else>
                    <ChevronDownIcon class="size-3.5" />
                    Toon alle ({{ filteredServiceOrders.length }})
                </template>
            </button>
        </div>
    </BoxComponent>
</template>

<script setup>
import { ref, computed, watch, onMounted, nextTick } from 'vue'
import { showContextMenu } from '@/Utilities/contextMenu'
import BoxComponent from '@/Components/BoxComponent.vue'
import {
    CheckCircleIcon, DocumentCheckIcon, ExclamationTriangleIcon,
    FolderIcon, MagnifyingGlassIcon, ChevronDownIcon, ChevronUpIcon,
} from '@heroicons/vue/24/outline'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import ServiceOrderCardDetails from '@/Components/Planner/ServiceOrderCardDetails.vue'
import { formatWbNumber, nlDate } from '@/Utilities/Utilities'
import { setServiceOrderDragData } from '@/Utilities/plannerDnd'
import { startFlyingDragImage } from '@/Utilities/flyingDragImage'
import { plannerServiceOrderMenu } from '@/Utilities/serviceOrders'
import { useExpandableFilter } from '@/Composables/useExpandableFilter'

const props = defineProps({
    serviceOrders: { type: Array, default: () => [] },
    highlightId: { type: Number, default: null },
})

const emit = defineEmits(['delete-service-order'])

const maxVisible = 4
const maxVisibleTasks = 5
const listEl = ref(null)

/**
 * Werkbonnen uit een onderhoudscontract komen er vanzelf bij en overstemmen
 * anders het werk dat echt om een plek in de agenda vraagt. Ze blijven daarom
 * verborgen tot de planner er zelf om vraagt, en die keuze blijft staan.
 */
const CONTRACT_ORDERS_KEY = 'plannerShowContractServiceOrders'
const showContractOrders = ref(localStorage.getItem(CONTRACT_ORDERS_KEY) === '1')
watch(showContractOrders, value => localStorage.setItem(CONTRACT_ORDERS_KEY, value ? '1' : '0'))

const contractOrderCount = computed(() =>
    props.serviceOrders.filter(so => so.maintenance_contract_id).length
)

const contractSwitchTitle = computed(() =>
    (showContractOrders.value ? 'Contractwerkbonnen verbergen' : 'Contractwerkbonnen tonen')
    + (contractOrderCount.value ? ` (${contractOrderCount.value})` : '')
)

const listedServiceOrders = computed(() =>
    showContractOrders.value
        ? props.serviceOrders
        : props.serviceOrders.filter(so => !so.maintenance_contract_id)
)

const {
    searchQuery,
    isExpanded,
    filteredItems: filteredServiceOrders,
    visibleItems: visibleServiceOrders,
} = useExpandableFilter(listedServiceOrders, (so, query) =>
    `#${so.id} ${formatWbNumber(so.id)}`.toLowerCase().includes(query) ||
    so.customer?.name?.toLowerCase().includes(query) ||
    so.resolved_city?.toLowerCase().includes(query) ||
    so.description?.toLowerCase().includes(query),
    maxVisible)

/**
 * De werkbon waar de knop "Inplannen" vandaan komt moet zichtbaar zijn, ook als
 * hij uit een contract komt en de schakelaar uitstaat.
 */
onMounted(() => {
    if (!props.highlightId) return
    const highlighted = props.serviceOrders.find(so => so.id === props.highlightId)
    if (!highlighted) return
    if (highlighted.maintenance_contract_id) showContractOrders.value = true

    const index = listedServiceOrders.value.findIndex(so => so.id === props.highlightId)
    if (index >= maxVisible) isExpanded.value = true

    nextTick(() => {
        listEl.value?.querySelector(`[data-so-id="${props.highlightId}"]`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    })
})

function onContextMenu(e, so) {
    const items = plannerServiceOrderMenu(so, (order) => emit('delete-service-order', order))
    if (!items.length) return

    e.preventDefault()
    showContextMenu({ x: e.clientX, y: e.clientY, items })
}

function onDragStart(e, so) {
    setServiceOrderDragData(e, so)
    startFlyingDragImage(e)
}
</script>
