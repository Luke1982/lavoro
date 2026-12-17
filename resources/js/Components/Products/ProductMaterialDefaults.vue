<template>
    <BoxComponent>
        <SectionHeader :icon="copy.icon" :title="copy.title" :chapter="copy.chapter" :subtitle="copy.subtitle">
            <template v-if="!readOnly" #actions>
                <button type="button" @click="adding = !adding" :data-tour="isQuote ? null : 'product.installation.add'"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-white bg-lavoro-blue hover:bg-lavoro-blue/90 rounded-md transition-colors">
                    <PlusIcon class="size-4" />
                    <span class="hidden sm:inline">Materiaal toevoegen</span>
                </button>
            </template>
        </SectionHeader>

        <div v-if="isQuote && sources.length" data-tour="product.quotes.source"
            class="mb-4 flex flex-col sm:flex-row sm:items-center gap-x-4 gap-y-2 p-3 rounded-lavoro-sm border border-gray-200/70 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40">
            <span class="text-sm font-semibold text-gray-700 dark:text-slate-300 shrink-0">Materialen op offertes</span>
            <ComboBox v-model="chosenSource" :options="sources" class="w-full sm:w-72 shrink-0" />
            <p class="text-sm text-gray-500 dark:text-slate-400">{{ SOURCE_HINTS[source] }}</p>
        </div>

        <div v-auto-animate>
            <div v-if="adding && !readOnly"
                class="flex flex-col md:flex-row md:items-start gap-3 mb-4 p-0 sm:p-4 sm:border rounded-lavoro-sm border-gray-200/70 dark:border-slate-700 dark:bg-slate-800/50">
                <div class="flex flex-col flex-grow w-full min-w-0">
                    <span :class="label">Materiaal</span>
                    <ComboBox v-model="form.material_id" :options="materialOptions" :has-external-searching="materialsUseAjax"
                        :searching="searching" placeholder="Zoek een materiaal" @change="search"
                        :has-error="Boolean(form.errors.material_id)" :error-message="form.errors.material_id" />
                </div>
                <MaterialUnitChoice v-if="picked" v-model="unitId" :material="picked" :error="form.errors.material_unit_id"
                    class="w-full md:w-auto" />
                <div class="flex flex-col w-full md:w-36 shrink-0">
                    <span :class="label">Aantal per product</span>
                    <TextInput v-model="form.quantity" type="number" :step="picked && !picked.divisable ? 1 : 'any'" :min="0"
                        :has-error="Boolean(form.errors.quantity)" :error-message="form.errors.quantity" />
                    <span v-if="pickedUnitName" class="mt-1 text-xs text-gray-500 dark:text-slate-400">
                        {{ pickedUnitName }}{{ picked.divisable ? '' : ', hele stuks' }}
                    </span>
                </div>
                <div v-if="isQuote" class="flex flex-col w-full md:w-56 shrink-0">
                    <span :class="label">Meenemen</span>
                    <ComboBox v-model="form.prompt" :options="addPrompts" :has-error="Boolean(form.errors.prompt)"
                        :error-message="form.errors.prompt" />
                </div>
                <div v-else-if="unlessOptions.length" class="flex flex-col w-full md:w-56 shrink-0">
                    <span :class="label">Niet nodig met</span>
                    <ComboBox v-model="form.unless_productable_ids" :options="unlessOptions" multiple
                        placeholder="Altijd nodig" :has-error="Boolean(unlessError)" :error-message="unlessError" />
                </div>
                <button type="button" @click="add" :disabled="!canAdd" :class="[
                    'w-full md:w-auto md:mt-4.5 px-4 py-2 rounded-md text-sm font-medium transition-colors shrink-0',
                    canAdd
                        ? 'bg-lavoro-blue text-white hover:bg-lavoro-blue/90 cursor-pointer'
                        : 'bg-gray-300 dark:bg-slate-700 text-gray-500 dark:text-slate-400 cursor-not-allowed',
                ]">
                    Toevoegen
                </button>
            </div>
        </div>

        <div v-if="defaults.length" class="border-1 rounded-lavoro-sm border-gray-200/70 dark:border-slate-700/70">
            <div :class="columns"
                class="hidden md:grid text-xs font-bold uppercase tracking-wide text-slate-400 dark:text-slate-400 border-b border-gray-200/70 bg-gray-50/60 dark:bg-slate-800/40 pt-3 pb-4 dark:border-slate-700 mb-1">
                <div class="pl-17">Materiaal</div>
                <div>Aantal per product</div>
                <div>Eenheid</div>
                <div v-if="isQuote">Meenemen</div>
                <div v-else-if="unlessOptions.length" data-tour="product.installation.unless">Niet nodig met</div>
                <div v-if="!readOnly" class="text-right pr-2">Acties</div>
            </div>

            <div v-auto-animate>
                <div v-for="row in defaults" :key="row.id" :class="columns"
                    class="relative grid grid-cols-12 pt-8 pb-3 md:py-3 items-center border-b border-gray-100 dark:border-slate-800 last:border-b-0 px-3 sm:px-1">
                    <div class="col-span-12 md:col-span-1 min-w-0 flex items-center gap-3 sm:pl-3 md:pr-4">
                        <div
                            class="w-10 h-10 flex items-center justify-center rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex-none">
                            <component :is="getIconByName(row.icon ?? null)" class="size-5 text-indigo-500 dark:text-indigo-400" />
                        </div>
                        <div class="flex flex-col min-w-0">
                            <span :class="['font-semibold text-sm truncate', row.prompt === 'never'
                                ? 'line-through text-gray-400 dark:text-slate-500'
                                : 'text-gray-900 dark:text-slate-100']">{{ row.name }}</span>
                            <span v-if="row.code" class="text-xs text-gray-400 dark:text-slate-500">Artikelnummer: {{ row.code }}</span>
                            <span v-if="tagOf(row)" :class="tagOf(row).class"
                                class="mt-0.5 inline-flex w-fit items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold">
                                {{ tagOf(row).text }}
                            </span>
                        </div>
                    </div>

                    <div class="col-span-6 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Aantal per product</span>
                        <EditableTextField v-if="!readOnly" input-type="number" :model-value="row.quantity" :bordered="false"
                            :error="rowError(row, 'quantity')" class="pt-2"
                            @update="value => update(row, { quantity: value })" @revert="clearErrors(row)">
                            <template #display><span class="text-sm">{{ formatQuantity(row.quantity) }}</span></template>
                        </EditableTextField>
                        <span v-else class="text-sm text-gray-700 dark:text-slate-300">{{ formatQuantity(row.quantity) }}</span>
                    </div>

                    <div class="col-span-6 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Eenheid</span>
                        <EditableTextField v-if="!readOnly && row.units?.length" type="combobox" indicator="select"
                            :model-value="row.material_unit_id ?? OWN_UNIT" :options="unitOptions(row)" :bordered="false"
                            :error="rowError(row, 'material_unit_id')" class="pt-2"
                            @update="value => choose(row, 'material_unit_id', value)" @revert="clearErrors(row)">
                            <template #display><span class="text-sm">{{ row.unit }}</span></template>
                        </EditableTextField>
                        <span v-else class="text-sm text-gray-700 dark:text-slate-300">{{ row.unit }}</span>
                    </div>

                    <div v-if="isQuote" class="col-span-12 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Meenemen</span>
                        <EditableTextField v-if="!readOnly" type="combobox" indicator="select" :model-value="row.prompt"
                            :options="promptsFor(row)" :bordered="false" :error="rowError(row, 'prompt')" class="pt-2"
                            @update="value => choose(row, 'prompt', value)" @revert="clearErrors(row)">
                            <template #display><span class="text-sm">{{ nameOf(prompts, row.prompt) }}</span></template>
                        </EditableTextField>
                        <span v-else class="text-sm text-gray-700 dark:text-slate-300">{{ nameOf(prompts, row.prompt) }}</span>
                    </div>
                    <div v-else-if="unlessOptions.length" class="col-span-12 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Niet nodig met</span>
                        <EditableTextField type="combobox" multiple indicator="select" :model-value="row.unless_productable_ids"
                            :options="unlessOptions" :bordered="false" :error="rowError(row, 'unless_productable_ids')"
                            class="pt-2" @update="value => update(row, { unless_productable_ids: value ?? [] })"
                            @revert="clearErrors(row)">
                            <template #display>
                                <span v-if="row.unless_productable_ids.length" class="text-sm">{{ partNames(row) }}</span>
                                <span v-else class="text-sm font-normal text-gray-400 dark:text-slate-500">Altijd nodig</span>
                            </template>
                        </EditableTextField>
                    </div>

                    <div v-if="!readOnly" class="absolute top-2 right-2 md:static md:col-span-1 flex justify-end pr-0 sm:pr-2">
                        <Undo2Icon v-if="row.source === 'override'" @click="remove(row)"
                            class="size-5 text-gray-400 hover:text-gray-600 dark:hover:text-slate-300 cursor-pointer transition-colors"
                            v-tooltip="'Terug naar de montagematerialen'" />
                        <TrashIcon v-else-if="row.source !== 'installation' || row.prompt !== 'never'" @click="remove(row)"
                            class="size-5 text-red-400 hover:text-red-600 dark:hover:text-red-400 cursor-pointer transition-colors"
                            v-tooltip="copy.removeTooltip" />
                    </div>
                </div>
            </div>
        </div>
        <p v-else-if="!adding" class="py-3 text-sm text-gray-400 dark:text-slate-500">{{ copy.empty }}</p>
    </BoxComponent>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import { PackagePlusIcon, PlusIcon, TrashIcon, Undo2Icon, WrenchIcon } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import MaterialUnitChoice from '@/Components/Materials/MaterialUnitChoice.vue'
import { useComboSearch } from '@/Composables/useComboSearch'
import { useRowEdits } from '@/Composables/useRowEdits'
import { getIconByName } from '@/Utilities/lucideIconMap.js'
import { formatQuantity, unitContents, unitName } from '@/Utilities/materialUnits.js'

/**
 * One of a product's two material lists. On quotes: which materials come along
 * when it is offered, and how (always, asked and ticked on, or only suggested);
 * part of the quotes module. They are a list of their own, equal to the
 * installation materials, or those adjusted: changing an installation row there
 * lays a row of its own over it, and removing one sets it to "Niet meenemen".
 * To install it: which materials a werkbon taak that delivers it books, each of
 * which may be left out when any of the optional parts named beside it comes
 * along. The material is picked as on a werkbon: a short catalogue whole, a long
 * one searched as you type.
 */
const props = defineProps({
    productId: { type: Number, required: true },
    defaults: { type: Array, required: true },
    purpose: { type: String, default: 'quote' },
    prompts: { type: Array, default: () => [] },
    optionalParts: { type: Array, default: () => [] },
    source: { type: String, default: 'own' },
    sources: { type: Array, default: () => [] },
    allMaterials: { type: Array, default: () => [] },
    materialsUseAjax: { type: Boolean, default: false },
})

const isQuote = computed(() => props.purpose === 'quote')

/** Equal to the installation materials: nothing to change here, that happens under Montage. */
const readOnly = computed(() => isQuote.value && props.source === 'installation')

const SOURCE_HINTS = {
    own: 'Een eigen lijst, los van de montagematerialen.',
    installation: 'Elk montagemateriaal komt mee, altijd, met hetzelfde aantal. Pas ze aan onder Montage.',
    adjusted: 'De montagematerialen, waarvan je er hier aanpast, weglaat of bijzet. Een aangepast materiaal zet je met de pijl terug.',
}

const COPY = {
    quote: {
        icon: PackagePlusIcon,
        title: 'Standaardmaterialen op offertes',
        chapter: 'materials',
        subtitle: 'Wat er meekomt als dit product wordt aangeboden. Het aantal is per stuk van het product.',
        empty: 'Nog geen standaardmaterialen. Een airco-unit kan bijvoorbeeld altijd leidingwerk en een muurbeugel meenemen, en een condenspomp voorstellen.',
        removeTooltip: 'Niet meer meenemen',
        confirm: name => `${name} niet meer meenemen met dit product? Offertes die het al hebben houden het.`,
        base: 'material-defaults',
    },
    installation: {
        icon: WrenchIcon,
        title: 'Montagematerialen',
        chapter: 'materials',
        subtitle: 'Wat er nodig is om dit product te monteren. Een taak die het levert boekt dit op de werkbon, per stuk van het product.',
        empty: 'Nog geen montagematerialen. Een airco-unit heeft bijvoorbeeld leidingwerk, een muurbeugel en kabelgoot nodig.',
        removeTooltip: 'Niet meer nodig',
        confirm: name => `${name} niet meer nodig voor de montage van dit product? Werkbonnen die het al geboekt hebben houden het.`,
        base: 'installation-materials',
    },
}

/** A component shows one list for good, so its words are settled once. */
const copy = COPY[props.purpose]

const label = 'text-xs font-bold text-slate-400 dark:text-slate-300 mb-0.5 block'
const cellLabel = 'text-xs text-slate-500 dark:text-slate-400 font-medium block md:hidden'

const unlessOptions = computed(() => props.optionalParts.map(part => ({ id: part.productable_id, name: part.name, short: part.short_name ?? part.name })))

/**
 * The table's columns from md up, the header and every row alike: the material
 * takes what is left, the rest a width their fields and dropdowns can be read
 * at. A third column for how it comes along on a quote, or for the parts that
 * make an installation material unneeded; none for actions where nothing changes.
 */
const columns = computed(() => {
    if (readOnly.value) return 'md:grid-cols-[minmax(0,1fr)_11rem_13rem_15rem]'
    if (!isQuote.value && !unlessOptions.value.length) return 'md:grid-cols-[minmax(0,1fr)_11rem_13rem_4rem]'

    return 'md:grid-cols-[minmax(0,1fr)_11rem_13rem_15rem_4rem]'
})

function nameOf(options, id) {
    return options.find(option => option.id === id)?.name ?? ''
}

function partNames(row) {
    return unlessOptions.value.filter(part => row.unless_productable_ids.includes(part.id)).map(part => part.short).join(', ')
}

function tagOf(row) {
    if (row.source === 'installation' && props.source === 'adjusted') {
        return { text: 'Montage', class: 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-300' }
    }
    if (row.source === 'override') {
        return { text: 'Aangepast', class: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-900/30 dark:text-indigo-300' }
    }

    return null
}

/** The combobox id of a material's own usage unit, which the server knows as no unit. */
const OWN_UNIT = 'own'

function unitOptions(row) {
    return [
        { id: OWN_UNIT, name: row.usage_unit?.name ?? 'Eigen eenheid' },
        ...row.units.map(unit => ({ id: unit.id, name: `${unit.name} (${unitContents(unit, row.usage_unit?.name)})` })),
    ]
}

/** "Niet meenemen" only leaves an installation material off a quote, so it is offered only where there is one. */
function promptsFor(row) {
    return props.prompts.filter(prompt => prompt.id !== 'never' || props.source === 'adjusted' || row.prompt === 'never')
}

const addPrompts = computed(() => props.prompts.filter(prompt => prompt.id !== 'never'))

/**
 * Where the quote list comes from. A choice that is always made: picking the
 * chosen one again keeps it, put back a tick later so the box shows it again.
 */
const chosenSource = ref(props.source)
watch(() => props.source, value => { chosenSource.value = value })
watch(chosenSource, value => {
    if (value === props.source) return
    if (!value) {
        nextTick(() => { chosenSource.value = props.source })

        return
    }
    router.patch(`/products/${props.productId}/quote-materials`, { quote_materials: value }, {
        preserveScroll: true,
        onError: () => { chosenSource.value = props.source },
    })
})

const adding = ref(false)

const { options, searching, search } = useComboSearch('materials', props.allMaterials, props.materialsUseAjax)

const materialOptions = computed(() => options.value
    .filter(material => !props.defaults.some(row => row.material_id === material.id))
    .sort((a, b) => a.name.localeCompare(b.name))
    .map(material => ({ id: material.id, name: material.name + (material.code ? `, code ${material.code}` : '') })))

const form = useForm(isQuote.value
    ? { material_id: null, material_unit_id: null, quantity: 1, prompt: 'ask' }
    : { material_id: null, material_unit_id: null, quantity: 1, unless_productable_ids: [] })

/** The material picked to add, for its units and whether it may be split. */
const picked = computed(() => options.value.find(material => material.id === form.material_id) ?? null)

/** The unit the material picked to add counts in: undefined until chosen, for a material with more than its own. */
const unitId = ref(undefined)
const needsUnit = computed(() => (picked.value?.units?.length ?? 0) > 0 && unitId.value === undefined)
const pickedUnitName = computed(() => unitName(picked.value, unitId.value))
watch(() => form.material_id, () => { unitId.value = undefined })

const canAdd = computed(() => Boolean(form.material_id) && !form.processing && !needsUnit.value)

/**
 * What the server said about a field, also when it names a place in a list
 * ("unless_productable_ids.0"): one message, shown at the field.
 */
function firstError(bag, field) {
    return Object.entries(bag ?? {}).find(([key]) => key === field || key.startsWith(`${field}.`))?.[1] ?? ''
}

const unlessError = computed(() => firstError(form.errors, 'unless_productable_ids'))

const base = `/products/${props.productId}/${copy.base}`

function add() {
    form.material_unit_id = unitId.value ?? null
    form.post(base, { preserveScroll: true, onSuccess: () => form.reset() })
}

const { errors, save, destroy, clearErrors } = useRowEdits(base, null, row => row.source === 'override'
    ? `${row.name} terugzetten naar wat de montagematerialen zeggen?`
    : copy.confirm(row.name))

const rowError = (row, field) => firstError(errors[row.id], field)

/** An installation row is not changed itself: a row of the quote list's own is laid over it. */
function update(row, changes) {
    if (row.source !== 'installation') {
        save(row, changes)

        return
    }

    router.post(base, { material_id: row.material_id, material_unit_id: row.material_unit_id, quantity: row.quantity, prompt: row.prompt, ...changes }, {
        preserveScroll: true,
        preserveState: true,
        onError: (bag) => { errors[row.id] = bag },
    })
}

/** A required choice: picking the chosen one again sends nothing, and keeps it. */
function choose(row, field, value) {
    if (value === null || value === undefined) return
    update(row, { [field]: value === OWN_UNIT ? null : value })
}

/** An installation row on the quote list is not removed but set to "Niet meenemen". */
function remove(row) {
    if (row.source === 'installation') {
        update(row, { prompt: 'never' })

        return
    }

    destroy(row)
}
</script>
