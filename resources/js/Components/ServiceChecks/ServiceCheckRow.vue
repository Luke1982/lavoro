<template>
    <div class="grid grid-rows-[1fr]" :data-service-check-id="check.id">
        <div class="min-h-0 overflow-hidden">
            <div
                class="group/row border-b-2 border-b-lavoro-gray-150 dark:border-b-slate-800 transition-colors duration-200 motion-reduce:transition-none hover:bg-lavoro-lightgray/70 dark:hover:bg-slate-800/40">
                <div
                    class="grid grid-cols-[28px_minmax(0,1fr)_40px] md:grid-cols-[36px_minmax(0,3fr)_minmax(0,2.5fr)_minmax(0,4fr)_44px] gap-x-3 gap-y-2 items-center px-4 md:px-5 py-3.5 text-sm">
                    <div class="row-span-3 md:row-span-1 self-start md:self-center pt-1 md:pt-0">
                        <span v-if="canUpdate"
                            class="check-handle flex items-center justify-center size-7 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-700/60 dark:hover:text-slate-200 cursor-grab active:cursor-grabbing transition-colors"
                            v-tooltip="'Sleep om de volgorde of de groep te wijzigen'" aria-hidden="true">
                            <GripVertical class="size-4" />
                        </span>
                    </div>

                    <div class="col-start-2 row-start-1 min-w-0">
                        <EditableTextField type="input" :decoration="false" :model-value="check.name"
                            :readonly="!canUpdate" :error="errors.name || ''"
                            @update="(name) => saveIfChanged('name', name)">
                            <template #display>
                                <span
                                    class="font-bold text-gray-900 dark:text-slate-100 decoration-slate-300 decoration-dotted underline-offset-4 group-hover:underline">{{
                                        check.name }}</span>
                            </template>
                        </EditableTextField>
                        <p v-if="nominalLabel" class="text-xs text-slate-600 dark:text-slate-400 -mt-1.5 mb-1">{{
                            nominalLabel }}</p>
                        <EditableTextField type="combobox" multiple :decoration="false" :options="productTypes"
                            :model-value="check.product_type_ids" :readonly="!canUpdate"
                            :error="errors.product_type_ids || ''" @update="saveProductTypes">
                            <template #display>
                                <span class="block font-normal text-xs text-slate-500 dark:text-slate-400 truncate"
                                    v-tooltip="productTypeNames.join(', ')">{{ productTypeSummary }}</span>
                            </template>
                        </EditableTextField>
                    </div>

                    <div class="col-start-2 row-start-2 md:col-start-3 md:row-start-1 min-w-0">
                        <EditableTextField type="combobox" :decoration="false" :options="typeOptions"
                            :model-value="check.type" :readonly="!canUpdate" :error="errors.type || ''"
                            @update="(type) => saveIfChanged('type', type)">
                            <template #display>
                                <BadgeComponent :color="typeColor" size="sm" :has-dot="false"
                                    class="whitespace-nowrap transition-colors duration-300 motion-reduce:transition-none">
                                    {{ typeLabels[check.type] ?? check.type }}
                                </BadgeComponent>
                            </template>
                        </EditableTextField>
                    </div>

                    <div
                        class="col-start-2 row-start-3 md:col-start-4 md:row-start-1 min-w-0 text-[13px] text-slate-700 dark:text-slate-300">
                        <div v-if="check.type === 'number'" class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="text-slate-500 dark:text-slate-400">Nominaal</span>
                            <div class="w-28">
                                <EditableTextField type="input" input-type="number" :decoration="false"
                                    :model-value="nominalForEditing" :readonly="!canUpdate"
                                    :error="errors.nominal || ''" @update="saveNominal">
                                    <template #display>
                                        <strong v-if="check.nominal !== null && check.nominal !== undefined"
                                            class="font-semibold text-gray-900 dark:text-slate-100 decoration-slate-300 decoration-dotted underline-offset-4 group-hover:underline">{{
                                                formatNumber(check.nominal) }}</strong>
                                        <span v-else
                                            class="font-normal text-slate-400 italic group-hover:text-slate-600 dark:group-hover:text-slate-300">waarde</span>
                                    </template>
                                </EditableTextField>
                            </div>
                            <div class="w-32">
                                <EditableTextField type="combobox" :decoration="false" :options="units"
                                    :model-value="check.measurement_unit_id" :readonly="!canUpdate"
                                    :error="errors.measurement_unit_id || ''" :empty-message="NO_UNITS"
                                    @update="(id) => saveIfChanged('measurement_unit_id', id)">
                                    <template #display>
                                        <span v-if="check.unit"
                                            class="font-semibold text-gray-900 dark:text-slate-100 decoration-slate-300 decoration-dotted underline-offset-4 group-hover:underline">{{
                                                check.unit }}</span>
                                        <span v-else
                                            class="font-normal text-slate-400 italic group-hover:text-slate-600 dark:group-hover:text-slate-300">eenheid</span>
                                    </template>
                                </EditableTextField>
                            </div>
                        </div>

                        <div v-else-if="hasOptions" class="flex flex-wrap items-center gap-1.5">
                            <button v-for="value in check.values" :key="value.id" type="button"
                                class="text-xs px-2.5 py-1 rounded-md bg-slate-100 text-gray-900 dark:bg-slate-800 dark:text-slate-200 cursor-pointer transition-colors hover:bg-lavoro-lightblue dark:hover:bg-slate-700"
                                :class="{ 'bg-lavoro-lightblue dark:bg-slate-700': valuesOpen }"
                                @click="toggleValues">
                                {{ value.value }}
                            </button>
                            <button v-if="canUpdate" type="button" :aria-expanded="valuesOpen"
                                class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-md border border-dashed border-slate-400 bg-white text-slate-700 dark:bg-slate-900 dark:border-slate-600 dark:text-slate-300 cursor-pointer transition-colors hover:border-lavoro-blue hover:text-lavoro-blue"
                                @click="toggleValues">
                                <Check v-if="valuesOpen" class="size-3.5" />
                                <Plus v-else class="size-3.5" />
                                {{ valuesOpen ? 'Klaar' : 'Waarde' }}
                            </button>
                            <span v-if="!canUpdate && !check.values.length" class="text-slate-500">Nog geen
                                waarden</span>
                        </div>

                        <span v-else-if="check.type === 'boolean'" class="text-slate-500 dark:text-slate-400">De
                            monteur kiest Ja of Nee</span>
                        <span v-else-if="check.type === 'text'" class="text-slate-500 dark:text-slate-400">Vrije
                            tekst</span>
                    </div>

                    <div
                        class="col-start-3 row-start-1 row-span-3 md:col-start-5 md:row-span-1 self-start md:self-center flex justify-end">
                        <button v-if="canDelete" type="button" :aria-label="`${check.name} verwijderen`"
                            v-tooltip="'Verwijder dit keurpunt'"
                            class="flex items-center justify-center size-9 rounded-md text-slate-400 cursor-pointer transition-colors hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 dark:hover:text-red-400"
                            @click="$emit('delete')">
                            <Trash2 class="size-[18px]" />
                        </button>
                    </div>
                </div>

                <div v-if="hasOptions && canUpdate"
                    class="grid transition-[grid-template-rows] duration-300 ease-out motion-reduce:transition-none"
                    :class="valuesOpen ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'" :inert="!valuesOpen">
                    <div class="min-h-0 overflow-hidden">
                        <div class="px-4 md:pl-[68px] md:pr-5 pb-4">
                            <div
                                class="rounded-lavoro-sm bg-lavoro-lightgray dark:bg-slate-800/50 ring-1 ring-slate-200/70 dark:ring-slate-700 p-4">
                                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400 mb-3">Waarden voor {{
                                    check.name }}: pas aan, verwijder of sleep in een andere volgorde</p>
                                <ServiceCheckValueListComponent v-if="valuesEverOpened" :model-value="check.values"
                                    :all-service-checks="allServiceChecks" :parent-service-check-id="check.id"
                                    @update:model-value="(values) => $emit('update:values', values)" />
                                <div class="flex items-start gap-2" @keydown.enter.prevent="addValue">
                                    <TextInput ref="newValueInput" v-model="valueForm.value"
                                        placeholder="Nieuwe waarde, bijv. ‘Goed’" class="flex-grow"
                                        :has-error="Boolean(valueForm.errors.value)"
                                        :error-message="valueForm.errors.value" />
                                    <AddButton :disabled="valueForm.processing" @click="addValue"
                                        v-tooltip="'Voeg deze waarde toe'" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { Check, GripVertical, Plus, Trash2 } from '@lucide/vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import AddButton from '@/Components/UI/AddButton.vue'
import ServiceCheckValueListComponent from '@/Components/ServiceCheckValueListComponent.vue'

/**
 * One keurpunt on the overview: everything on it is changed where it stands.
 * The page decides what a change sends; this row only says which field changed.
 */
const props = defineProps({
    check: { type: Object, required: true },
    productTypes: { type: Array, required: true },
    /** The units of Keurpunten → Eenheden: [{ id, name: symbol }] */
    units: { type: Array, default: () => [] },
    typeOptions: { type: Array, required: true },
    typeLabels: { type: Object, required: true },
    typesWithOptions: { type: Array, required: true },
    allServiceChecks: { type: Array, required: true },
    errors: { type: Object, default: () => ({}) },
    canUpdate: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
})

const emit = defineEmits(['save', 'delete', 'update:values'])

const NO_UNITS = 'Nog geen eenheden. Maak ze aan onder Keurpunten → Eenheden.'

const numberFormat = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 4 })
const formatNumber = (value) => numberFormat.format(Number(value))

const hasOptions = computed(() => props.typesWithOptions.includes(props.check.type))

const typeColor = computed(() => {
    if (props.check.type === 'number') return 'blue'
    if (hasOptions.value) return 'purple'
    return 'gray'
})

const nominalLabel = computed(() => {
    if (props.check.type !== 'number' || props.check.nominal === null || props.check.nominal === undefined) return ''
    return [formatNumber(props.check.nominal), props.check.unit].filter(Boolean).join(' ')
})

const nominalForEditing = computed(() =>
    props.check.nominal === null || props.check.nominal === undefined ? '' : String(props.check.nominal).replace('.', ',')
)

const productTypeNames = computed(() => (props.check.product_types || []).map((type) => type.name))

const productTypeSummary = computed(() => {
    const names = productTypeNames.value
    if (!names.length) return 'Geen producttype'
    if (names.length <= 2) return names.join(', ')
    return names.slice(0, 2).join(', ') + ' +' + (names.length - 2)
})

const saveIfChanged = (field, value) => {
    if ((value ?? '') === (props.check[field] ?? '')) return
    emit('save', { [field]: value })
}

const saveNominal = (value) => {
    if (String(value ?? '') === String(props.check.nominal ?? '')) return
    emit('save', { nominal: value })
}

const saveProductTypes = (ids) => {
    const sorted = (list) => [...(list || [])].sort((a, b) => a - b).join(',')
    if (sorted(ids) === sorted(props.check.product_type_ids)) return
    emit('save', { product_type_ids: ids || [] })
}

const valuesOpen = ref(false)
const valuesEverOpened = ref(false)
const newValueInput = ref(null)

const toggleValues = () => {
    if (!props.canUpdate) return
    valuesOpen.value = !valuesOpen.value
    if (valuesOpen.value) {
        valuesEverOpened.value = true
        nextTick(() => newValueInput.value?.focus())
    }
}

const valueForm = useForm({ value: '', service_check_id: props.check.id })

const addValue = () => {
    valueForm.service_check_id = props.check.id
    valueForm.post('/servicecheckvalues', {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            valueForm.reset('value')
            nextTick(() => newValueInput.value?.focus())
        },
    })
}
</script>
