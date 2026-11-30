<template>
    <div class="w-[15rem] rounded-lg bg-white p-2.5 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
        <div v-for="row in rows" :key="row.label" class="flex items-center gap-1.5 py-[3px]">
            <component :is="row.icon" class="size-3 shrink-0" :class="row.internal ? 'text-amber-600' : 'text-lavoro-blue'" />
            <span class="w-[5.2rem] shrink-0 truncate text-[8px] text-gray-700 dark:text-slate-300">{{ row.label }}</span>
            <span v-if="row.needed === 0" class="flex-1 text-[7px] text-gray-400 dark:text-slate-500">geen minimum</span>
            <span v-else class="flex flex-1 items-center gap-0.5">
                <span v-for="n in row.shown" :key="n" class="size-2.5 rounded-sm transition-all duration-300"
                    :class="n <= row.filled
                        ? (row.internal ? 'bg-amber-400' : 'bg-sky-400')
                        : 'scale-90 border border-dashed border-gray-300 dark:border-slate-600'" />
                <span v-if="row.needed > row.shown" class="text-[7px] text-gray-400">+{{ row.needed - row.shown }}</span>
            </span>
            <Check class="size-3 shrink-0 text-green-600 transition-opacity duration-300"
                :class="row.filled >= row.shown ? 'opacity-100' : 'opacity-0'" />
        </div>
        <div class="mt-2 flex items-center justify-center gap-1 rounded-md py-1 text-[8px] font-semibold transition-colors duration-500"
            :class="done ? 'bg-green-600 text-white' : 'bg-gray-100 text-gray-400 dark:bg-slate-800'">
            <component :is="done ? Check : Lock" class="size-2.5" />
            Werkbon sluiten
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Camera, Check, Lock, MessageSquare } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * Een werkbon die vollopen moet: per soort foto en opmerking de vakjes die er
 * minimaal moeten zijn, een voor een gevuld, en pas als alles vol is gaat de
 * knop om te sluiten open.
 */
const props = defineProps({
    minimums: { type: Object, required: true },
})

const MAX_SHOWN = 6
const HOLD = 3

const ROWS = [
    { key: 'images', label: "Foto's klant", icon: Camera, internal: false },
    { key: 'internal_images', label: "Interne foto's", icon: Camera, internal: true },
    { key: 'remarks', label: 'Opmerkingen klant', icon: MessageSquare, internal: false },
    { key: 'internal_remarks', label: 'Interne opm.', icon: MessageSquare, internal: true },
]

const needed = (key) => Math.max(0, Math.floor(Number(props.minimums[key])) || 0)
const shownOf = (key) => Math.min(needed(key), MAX_SHOWN)
const total = computed(() => ROWS.reduce((sum, row) => sum + shownOf(row.key), 0))

const step = useIllustrationLoop(() => total.value + HOLD + 1, 450, () => total.value)

/** The squares fill in reading order: one row after the other. */
const rows = computed(() => {
    let left = Math.min(step.value, total.value)

    return ROWS.map((row) => {
        const shown = shownOf(row.key)
        const filled = Math.min(left, shown)
        left -= filled

        return { ...row, needed: needed(row.key), shown, filled }
    })
})

const done = computed(() => step.value >= total.value)
</script>
