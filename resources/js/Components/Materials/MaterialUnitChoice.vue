<template>
    <div v-if="material?.units?.length" data-tour="material.unit.choice">
        <span class="text-xs font-bold text-slate-400 dark:text-slate-300 mb-0.5 block">In welke eenheid?</span>
        <div class="flex flex-wrap gap-1.5">
            <button v-for="option in options" :key="option.key" type="button" :aria-pressed="modelValue === option.id"
                @click="emit('update:modelValue', modelValue === option.id ? undefined : option.id)" :class="[
                    'px-2.5 py-1 rounded-md text-sm font-medium border transition-colors whitespace-nowrap',
                    modelValue === option.id
                        ? 'bg-lavoro-blue border-lavoro-blue text-white'
                        : 'bg-white dark:bg-slate-900 border-gray-300 dark:border-slate-600 text-gray-700 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-800/50',
                ]">
                {{ option.name }}<span v-if="option.hint" class="opacity-70"> · {{ option.hint }}</span>
                <TriangleAlertIcon v-if="option.stockWarning" class="inline size-3.5 -mt-0.5 ml-1"
                    v-tooltip="option.stockWarning" />
            </button>
        </div>
        <p v-if="error" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ error }}</p>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { TriangleAlertIcon } from '@lucide/vue'
import { countsStock, unitContents } from '@/Utilities/materialUnits.js'

/**
 * Asks in which unit a material is booked, when it has more than its own: its own
 * usage unit (null) or one of its other units (their id). Nothing is chosen until
 * someone clicks one; clicking the chosen one again takes the choice back. A
 * unit that does not say what it holds is marked: it leaves the stock as it is.
 * A material with only its own unit asks nothing.
 */
const props = defineProps({
    material: { type: Object, default: null },
    modelValue: { type: [Number, null], default: undefined },
    error: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue'])

const options = computed(() => {
    const own = props.material?.usage_unit?.name ?? 'eigen eenheid'

    return [
        { key: 'own', id: null, name: own, hint: '', stockWarning: '' },
        ...(props.material?.units ?? []).map(unit => ({
            key: unit.id,
            id: unit.id,
            name: unit.name,
            hint: unitContents(unit, own),
            stockWarning: stockWarning(unit, own),
        })),
    ]
})

/** The tooltip on a unit without contents: booking in it leaves the stock alone. Empty for any other unit. */
function stockWarning(unit, own) {
    if (countsStock(unit)) return ''

    const name = unit.name.toLowerCase()
    return `Er is niet ingevuld hoeveel ${own.toLowerCase()} er in een ${name} gaat. Boek je per ${name}, dan blijft de voorraad gelijk.`
}
</script>
