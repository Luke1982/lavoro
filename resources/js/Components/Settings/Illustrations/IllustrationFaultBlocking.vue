<template>
    <div class="h-[9.5rem] w-[15.5rem] rounded-lg bg-white p-2.5 shadow-[0_2px_8px_rgba(15,23,42,0.08)] dark:bg-slate-900">
        <div class="flex items-center justify-between text-[9px]">
            <span class="font-semibold text-gray-900 dark:text-slate-100">Sensor A · 7.000 N</span>
            <span class="rounded-full bg-red-100 px-1.5 py-0.5 font-semibold text-red-800 dark:bg-red-900/40 dark:text-red-300">7.150</span>
        </div>
        <div class="my-1.5 h-px bg-slate-100 dark:bg-slate-700" />
        <div class="space-y-1">
            <div v-for="outcome in OUTCOMES" :key="outcome.id"
                class="flex items-center gap-1.5 rounded border px-1.5 py-[3px] text-[9px] transition-[background-color,border-color,color] duration-300 motion-reduce:transition-none"
                :class="isBlocked(outcome.id)
                    ? 'border-dashed border-slate-300 bg-slate-50 text-slate-400 dark:border-slate-600 dark:bg-slate-800'
                    : 'border-solid border-slate-200 bg-white text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200'">
                <Lock v-if="isBlocked(outcome.id)" class="size-2.5 shrink-0" />
                <Check v-else class="size-2.5 shrink-0" :class="outcome.id === 'afkeur' ? 'text-red-600' : 'text-green-600'" />
                <span :class="isBlocked(outcome.id) ? 'line-through' : ''">{{ outcome.label }}</span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { Check, Lock } from '@lucide/vue'

/**
 * A keuring with a reading outside its fault, and its outcomes: the ones the
 * setting holds back locked and struck through, Afkeur always open.
 */
const props = defineProps({
    enabled: { type: Boolean, default: false },
    outcomes: { type: Array, default: () => [] },
})

const OUTCOMES = [
    { id: 'goedkeur', label: 'Goedkeur' },
    { id: 'reparatie', label: 'Goedkeur na reparatie' },
    { id: 'tijdelijk_goedkeur', label: 'Tijdelijke goedkeur' },
    { id: 'afkeur', label: 'Afkeur' },
]

const isBlocked = id => props.enabled && props.outcomes.includes(id)
</script>
