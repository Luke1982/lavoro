<template>
    <div class="w-[15.5rem] rounded-lg bg-white p-2 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
        <div class="flex items-center justify-between">
            <span class="text-[8px] font-semibold text-gray-900 dark:text-slate-100">Aankomende keuringen</span>
            <div class="flex rounded-md bg-gray-100 p-0.5 text-[6.5px] font-semibold dark:bg-slate-800"
                :class="{ 'opacity-50': hidden }">
                <span v-for="mode in MODES" :key="mode" class="rounded px-1 py-0.5 transition-colors duration-300"
                    :class="mode === current ? 'bg-white text-gray-900 shadow-sm dark:bg-slate-700 dark:text-slate-100' : 'text-gray-400'">
                    {{ mode }}
                </span>
            </div>
        </div>
        <div class="mt-1.5">
            <div v-for="row in ROWS" :key="row.name"
                class="grid transition-all duration-500 ease-in-out"
                :class="visible(row) ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'">
                <div class="overflow-hidden">
                    <div class="flex items-center gap-1.5 border-t border-gray-100 py-1 dark:border-slate-800">
                        <span class="size-1.5 shrink-0 rounded-full" :class="row.dot" />
                        <span class="flex-1 truncate text-[8px] text-gray-800 dark:text-slate-200">{{ row.name }}</span>
                        <span v-if="row.contract"
                            class="rounded-full bg-purple-100 px-1 text-[6.5px] font-semibold text-purple-700 dark:bg-purple-900/40 dark:text-purple-300">Onderhoudscontract</span>
                        <span class="text-[7px] text-gray-400">{{ row.due }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * De lijst met aankomende keuringen. Staan contractmachines voor iedereen
 * verborgen, dan klappen ze weg en zijn de knoppen niet te bedienen; anders
 * kiest ieder zelf en wisselt de lijst mee met de knop.
 */
const props = defineProps({
    hidden: { type: Boolean, default: false },
})

const MODES = ['Alleen', 'Gemengd', 'Verbergen']

const ROWS = [
    { name: 'Daikin Perfera', due: '12 dec', contract: false, dot: 'bg-red-500' },
    { name: 'Itho Mono-plus', due: '20 dec', contract: true, dot: 'bg-orange-400' },
    { name: 'Vaillant ecoTEC', due: '8 jan', contract: false, dot: 'bg-orange-400' },
    { name: 'Remeha Tzerra', due: '2 feb', contract: true, dot: 'bg-green-500' },
]

const step = useIllustrationLoop(6, 1300, 3)

/** Hidden for everyone: shown first, then folded away. Otherwise the buttons take turns. */
const current = computed(() => {
    if (props.hidden) return 'Verbergen'
    return ['Gemengd', 'Gemengd', 'Verbergen', 'Verbergen', 'Alleen', 'Alleen'][step.value]
})

const visible = (row) => {
    if (props.hidden) return !row.contract || step.value < 2
    if (current.value === 'Verbergen') return !row.contract
    if (current.value === 'Alleen') return row.contract
    return true
}
</script>
