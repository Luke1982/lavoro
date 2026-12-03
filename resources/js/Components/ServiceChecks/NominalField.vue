<template>
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <span class="text-slate-500 dark:text-slate-400">Nominaal</span>
        <div class="has-[input]:w-28">
            <EditableTextField type="input" input-type="number" :decoration="false" :model-value="typed"
                :readonly="readonly" :error="errors.nominal || ''" @update="saveNominal">
                <template #display>
                    <strong v-if="nominal !== null && nominal !== undefined"
                        class="font-semibold text-gray-900 dark:text-slate-100 decoration-slate-300 decoration-dotted underline-offset-4 group-hover:underline">{{
                            nlNumber(nominal) }}</strong>
                    <span v-else
                        class="font-normal text-slate-400 italic group-hover:text-slate-600 dark:group-hover:text-slate-300">waarde</span>
                </template>
            </EditableTextField>
        </div>
        <div class="has-[input]:w-32">
            <EditableTextField type="combobox" :decoration="false" :options="units" :model-value="unitId"
                :readonly="readonly" :error="errors.measurement_unit_id || ''" :empty-message="NO_UNITS"
                @update="saveUnit">
                <template #display>
                    <span v-if="unit"
                        class="font-semibold text-gray-900 dark:text-slate-100 decoration-slate-300 decoration-dotted underline-offset-4 group-hover:underline">{{
                            unit }}</span>
                    <span v-else
                        class="font-normal text-slate-400 italic group-hover:text-slate-600 dark:group-hover:text-slate-300">eenheid</span>
                </template>
            </EditableTextField>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import { nlNumber } from '@/Components/Faults/faultEditor'

/**
 * A numeric keurpunt's nominal value and unit, changed where they stand: under
 * Keurpunten and in the panel of the fault canvas. Says only what changed; the
 * page decides what a change sends.
 */
const props = defineProps({
    nominal: { type: Number, default: null },
    unitId: { type: Number, default: null },
    /** The symbol of the unit, "bar" */
    unit: { type: String, default: null },
    /** The units of Keurpunten → Eenheden: [{ id, name: symbol }] */
    units: { type: Array, default: () => [] },
    readonly: { type: Boolean, default: false },
    errors: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['save'])

const NO_UNITS = 'Nog geen eenheden. Maak ze aan onder Keurpunten → Eenheden.'

const typed = computed(() => (props.nominal === null || props.nominal === undefined ? '' : String(props.nominal).replace('.', ',')))

function saveNominal(value) {
    if (String(value ?? '') === String(props.nominal ?? '')) return
    emit('save', { nominal: value })
}

function saveUnit(id) {
    if ((id ?? '') === (props.unitId ?? '')) return
    emit('save', { measurement_unit_id: id })
}
</script>
