<template>
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-gray-600 dark:text-slate-400">
        <span class="flex items-center gap-2">
            Toon
            <ComboBox v-model="perPage" :options="options" class="w-24" />
        </span>
        <span class="tabular-nums"><span class="hidden text-gray-300 sm:inline dark:text-slate-600" aria-hidden="true">· </span>{{ shown }}</span>
    </div>
</template>

<script>
export const PAGE_SIZES = [10, 20, 30, 40, 50, 60, 70, 80, 90, 100]
</script>

<script setup>
import { computed } from 'vue'
import ComboBox from '@/Components/UI/ComboBox.vue'

/** How many a page holds, and which of them this page shows: "Toon 25 · 26–50 van 299 werkbonnen". */
const props = defineProps({
    total: { type: Number, required: true },
    label: { type: String, required: true },
    page: { type: Number, default: 1 },
})

const perPage = defineModel({ type: Number })

/** The size the page shows is always a choice, also one between the steps (a list that opens on 25). */
const options = computed(() => [...new Set([...PAGE_SIZES, perPage.value].filter(Boolean))]
    .sort((a, b) => a - b)
    .map(n => ({ id: n, name: String(n) })))

const shown = computed(() => {
    const size = perPage.value || PAGE_SIZES[0]
    const first = (props.page - 1) * size + 1
    const last = Math.min(props.page * size, props.total)

    return first > last ? `0 van ${props.total} ${props.label}` : `${first}–${last} van ${props.total} ${props.label}`
})
</script>
