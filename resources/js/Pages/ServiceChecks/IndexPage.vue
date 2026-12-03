<template>
    <IndexHeaderComponent title="Keurpunten" subtitle="Wat de monteur per machine controleert, per producttype"
        :icon="SquareCheckBig" search-url="/servicechecks" search-label="Zoek binnen keurpunten"
        search-placeholder="bijv. ‘speling binnen de tolerantie’" :search-other-params="{ onlyType: onlyType ?? '' }"
        add-label="Nieuw keurpunt" :can-add="canCreate" @add="createOpen = true" />

    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div role="group" aria-label="Producttype" class="flex flex-wrap gap-2 min-w-0">
            <button type="button" :aria-pressed="selectedType === null" :class="chipClass(selectedType === null)"
                @click="filterOn(null)">
                Alle producttypes
            </button>
            <button v-for="chip in typeChips" :key="chip.id" type="button" :aria-pressed="selectedType === chip.id"
                :class="chipClass(selectedType === chip.id)" v-tooltip="chip.path" @click="filterOn(chip.id)">
                {{ chip.label }}
            </button>
        </div>
        <Transition enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
            enter-from-class="opacity-0 translate-x-2" leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
            leave-to-class="opacity-0 translate-x-2">
            <Link v-if="selectedType !== null && hasNumberChecks" :href="`/producttypes/${selectedType}/faults`"
                class="flex flex-none items-center gap-2 px-3 py-2 rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-[13px] font-semibold text-gray-900 dark:text-slate-100 transition-colors hover:border-lavoro-blue">
                <Workflow class="size-4 text-lavoro-blue" />
                Maximale afwijkingen
            </Link>
        </Transition>
    </div>

    <Transition enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
        enter-from-class="opacity-0 -translate-y-1" leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
        leave-to-class="opacity-0 -translate-y-1">
        <p v-if="reorderError" role="alert"
            class="mb-4 rounded-lavoro-sm bg-red-50 dark:bg-red-900/20 px-4 py-3 text-sm text-red-700 dark:text-red-300">
            {{ reorderError }}
        </p>
    </Transition>

    <div v-auto-animate class="flex flex-col gap-5">
        <BoxComponent v-for="section in visibleSections" :key="section.key" padding="p-0" extra-classes="overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 md:px-5 py-4 border-b border-slate-100 dark:border-slate-800">
                <div class="min-w-0">
                    <h2 class="text-[15px] font-bold text-gray-900 dark:text-slate-100">{{ section.name }}</h2>
                    <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-400">{{ sectionSubtitle(section) }}</p>
                </div>
            </div>

            <div v-if="section.items.length"
                class="hidden md:grid grid-cols-[36px_minmax(0,3fr)_minmax(0,2.5fr)_minmax(0,4fr)_44px] gap-x-3 items-center px-5 py-3 bg-lavoro-lightgray dark:bg-slate-800/50 text-[13px] font-bold text-gray-900 dark:text-slate-200">
                <span></span><span>Naam</span><span>Type</span><span>Details</span><span></span>
            </div>

            <div class="relative">
                <p v-if="!section.items.length"
                    class="absolute inset-3 flex items-center justify-center rounded-lavoro-sm border-2 border-dashed border-slate-200 dark:border-slate-700 text-[13px] text-slate-500 dark:text-slate-400 pointer-events-none">
                    {{ section.id === null ? 'Sleep een keurpunt hierheen om het uit zijn groep te halen' :
                        'Nog geen keurpunten. Sleep er een hierheen.' }}
                </p>
                <draggable v-model="section.items" :group="{ name: 'service-checks' }" handle=".check-handle"
                    :animation="dragAnimation" :force-fallback="true" :fallback-tolerance="3"
                    :move="allowMove" :disabled="!canUpdate"
                    :data-group-id="section.id ?? ''" :class="section.items.length ? '' : 'min-h-20'"
                    @change="(event) => onDrop(section, event)">
                    <TransitionGroup name="check-row">
                        <ServiceCheckRow v-for="check in section.items" :key="check.id" :check="check"
                            :product-types="productTypes" :units="units" :type-options="typeOptions" :type-labels="serviceCheckTypes"
                            :types-with-options="typesWithOptions" :all-service-checks="rows"
                            :errors="rowErrors[check.id]" :can-update="canUpdate" :can-delete="canDelete"
                            @save="(changes) => saveCheck(check, changes)" @delete="deleteCheck(check)"
                            @update:values="(values) => (check.values = values)" />
                    </TransitionGroup>
                </draggable>
            </div>
        </BoxComponent>

        <BoxComponent v-if="!rows.length" key="empty" padding="p-10">
            <div class="text-center text-slate-500 dark:text-slate-400">
                <SquareCheckBig class="size-10 mx-auto mb-3 text-slate-300 dark:text-slate-600" />
                <p class="text-sm">{{ search ? `Geen keurpunten gevonden voor ‘${search}’.` : 'Nog geen keurpunten.' }}</p>
            </div>
        </BoxComponent>
    </div>

    <p v-if="rows.length && canUpdate" class="mt-5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
        Klik op een naam, type, producttype of waarde om die direct aan te passen. Sleep een rij aan het
        handvat naar een andere plek of een andere groep om hem te verplaatsen.
    </p>

    <ServiceCheckCreateDrawer v-model="createOpen" :product-types="productTypes" :units="units" :groups="groups"
        :type-options="typeOptions" :product-type-id="selectedType" />
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { SquareCheckBig, Workflow } from '@lucide/vue'
import { VueDraggableNext as draggable } from 'vue-draggable-next'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ServiceCheckRow from '@/Components/ServiceChecks/ServiceCheckRow.vue'
import ServiceCheckCreateDrawer from '@/Components/ServiceChecks/ServiceCheckCreateDrawer.vue'
import { groupFits } from '@/Components/ServiceChecks/groupFits.js'
import { productTypeLeaf } from '@/Utilities/Utilities'

const props = defineProps({
    serviceChecks: { type: Array, required: true },
    productTypes: { type: Array, default: () => [] },
    units: { type: Array, default: () => [] },
    usedProductTypeIds: { type: Array, default: () => [] },
    groups: { type: Array, default: () => [] },
    serviceCheckTypes: { type: Object, default: () => ({}) },
    serviceCheckTypesWithOptions: { type: Object, default: () => ({}) },
    search: { type: String, default: '' },
    onlyType: { type: Number, default: null },
    canCreate: { type: Boolean, default: false },
    canUpdate: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
})

const createOpen = ref(false)

const typeOptions = computed(() =>
    Object.entries(props.serviceCheckTypes).map(([id, name]) => ({ id, name }))
)
const typesWithOptions = computed(() => Object.keys(props.serviceCheckTypesWithOptions))

const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
const dragAnimation = reducedMotion ? 0 : 200

/**
 * The chips name a product type by its own name; only where two share one does
 * the parent come along to tell them apart. The full path is in the tooltip.
 */
const typeChips = computed(() => {
    const used = props.productTypes.filter((type) => props.usedProductTypeIds.includes(type.id))
    const counts = used.reduce((all, type) => ({ ...all, [productTypeLeaf(type.name)]: (all[productTypeLeaf(type.name)] || 0) + 1 }), {})
    return used
        .map((type) => ({
            id: type.id,
            path: type.name,
            label: counts[productTypeLeaf(type.name)] > 1 ? type.name.split(' → ').slice(-2).join(' → ') : productTypeLeaf(type.name),
        }))
        .sort((a, b) => a.label.localeCompare(b.label, 'nl'))
})

const chipClass = (active) => [
    'h-9 px-3.5 rounded-full border text-[13px] cursor-pointer transition-colors duration-200 motion-reduce:transition-none',
    active
        ? 'border-lavoro-blue bg-lavoro-lightblue text-blue-700 font-semibold dark:bg-blue-900/30 dark:text-blue-300'
        : 'border-slate-200 bg-white text-slate-700 font-medium hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300',
]

const selectedType = ref(props.onlyType)
watch(() => props.onlyType, (id) => (selectedType.value = id))

const filterOn = (id) => {
    const next = id === null || id === selectedType.value ? null : id
    selectedType.value = next
    const params = {}
    if (next !== null) params.onlyType = next
    if (props.search) params.search = props.search
    router.get('/servicechecks', params, { preserveState: true, preserveScroll: true, replace: true })
}

const rows = ref([])
const sections = ref([])

const buildSections = () => {
    const byGroup = new Map()
    for (const check of rows.value) {
        const key = check.service_check_group_id ?? null
        if (!byGroup.has(key)) byGroup.set(key, [])
        byGroup.get(key).push(check)
    }
    const knownGroupIds = new Set(props.groups.map((group) => group.id))
    const withoutGroup = [...(byGroup.get(null) || [])]
    for (const [key, checks] of byGroup) {
        if (key !== null && !knownGroupIds.has(key)) withoutGroup.push(...checks)
    }
    sections.value = [
        ...props.groups.map((group) => ({
            key: 'group-' + group.id,
            id: group.id,
            name: group.name,
            group,
            items: [...(byGroup.get(group.id) || [])],
        })),
        { key: 'no-group', id: null, name: 'Zonder groep', group: null, items: withoutGroup },
    ]
}

watch(
    () => props.serviceChecks,
    (checks) => {
        rows.value = checks.map((check) => ({
            ...check,
            product_type_ids: (check.product_types || []).map((type) => type.id),
        }))
        buildSections()
    },
    { immediate: true }
)

/**
 * Filled groups always show. An empty one only shows while a product type is
 * chosen and nothing is searched, as a place to drag that type's keurpunten to;
 * "Zonder groep" shows empty beside any group, to drag a keurpunt out of it.
 */
const visibleSections = computed(() => {
    const showEmptyGroups = props.canUpdate && selectedType.value !== null && !props.search
    const filled = sections.value.filter((section) => section.id !== null && section.items.length)
    return sections.value.filter((section) => {
        if (section.items.length) return true
        if (!props.canUpdate) return false
        if (section.id === null) return filled.length > 0 || showEmptyGroups
        return showEmptyGroups && groupFits(section.group, [selectedType.value])
    })
})

const hasNumberChecks = computed(() => rows.value.some((check) => check.type === 'number'))

const sectionSubtitle = (section) => {
    const count = section.items.length
    const parts = [section.id === null ? 'Niet in een groep' : 'Groep']
    const groupTypes = (section.group?.product_types || []).map((type) => type.name)
    if (groupTypes.length && selectedType.value === null) parts.push(groupTypes.join(', '))
    parts.push(count === 1 ? '1 keurpunt' : count + ' keurpunten')
    if (props.canUpdate && count > 1) parts.push('sleep om de volgorde te wijzigen')
    return parts.join(' · ')
}

const rowErrors = reactive({})

/** The update takes the whole keurpunt, so every change sends all of it. */
const saveCheck = (check, changes) => {
    const next = { ...check, ...changes }
    const group = props.groups.find((candidate) => candidate.id === next.service_check_group_id)
    const isNumber = next.type === 'number'
    router.put(`/servicechecks/${check.id}`, {
        name: next.name,
        product_type_ids: next.product_type_ids,
        type: next.type,
        service_check_group_id: group && groupFits(group, next.product_type_ids) ? group.id : null,
        nominal: isNumber ? next.nominal : null,
        measurement_unit_id: isNumber ? next.measurement_unit_id : null,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => delete rowErrors[check.id],
        onError: (errors) => (rowErrors[check.id] = errors),
    })
}

const deleteCheck = (check) => {
    if (!confirm(`Weet je zeker dat je ‘${check.name}’ wilt verwijderen?`)) return
    router.delete(`/servicechecks/${check.id}`, { preserveScroll: true, preserveState: true })
}

/** A group tied to product types only takes keurpunten of one of them. */
const allowMove = (event) => {
    if (event.from === event.to) return true
    const target_id = event.to.dataset.groupId
    if (!target_id) return true
    const group = props.groups.find((candidate) => String(candidate.id) === target_id)
    return groupFits(group, event.draggedContext.element.product_type_ids)
}

const reorderError = ref('')

const onDrop = (section, event) => {
    if (!event.added && !event.moved) return
    reorderError.value = ''
    router.post('/servicechecks/reorder', {
        ids: section.items.map((check) => check.id),
        service_check_group_id: section.id,
    }, {
        preserveScroll: true,
        preserveState: true,
        onError: (errors) => {
            reorderError.value = Object.values(errors)[0] || 'De nieuwe volgorde is niet bewaard.'
            buildSections()
        },
    })
}
</script>

<style scoped>
.check-row-enter-active,
.check-row-leave-active {
    transition: grid-template-rows 320ms cubic-bezier(0.22, 1, 0.36, 1), opacity 240ms ease;
}

.check-row-enter-from,
.check-row-leave-to {
    grid-template-rows: 0fr;
    opacity: 0;
}

.sortable-ghost {
    opacity: 0.45;
    background-color: var(--color-lavoro-lightblue);
}

.sortable-drag {
    opacity: 0.95;
    background-color: white;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
    border-radius: var(--radius-lavoro-sm);
}

@media (prefers-reduced-motion: reduce) {
    .check-row-enter-active,
    .check-row-leave-active {
        transition: none;
    }
}
</style>
