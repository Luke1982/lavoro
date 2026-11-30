<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <p v-if="active" class="mr-auto min-w-0 text-sm text-gray-500 dark:text-slate-400">
            <span class="hidden sm:inline">Klik op {{ noun }} om ze te kiezen, met Shift een hele reeks.</span>
            <span class="sm:hidden">Tik op {{ noun }} om ze te kiezen.</span>
        </p>
        <button v-if="active" type="button" :class="BUTTON" @click="selection.toggleAll">
            {{ allSelected ? 'Niets' : 'Alles' }}
        </button>
        <button type="button" :aria-pressed="active" :class="BUTTON"
            @click="active ? selection.stop() : selection.start()">
            <CheckCircleIcon v-if="!active" class="size-4" aria-hidden="true" />
            {{ active ? 'Klaar' : 'Selecteren' }}
        </button>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { CheckCircleIcon } from '@heroicons/vue/24/outline'

/**
 * The buttons that start and stop choosing items from a list, with the line
 * saying how. What can be done with the chosen ones goes in a SelectionBar.
 */
const props = defineProps({
    /** A useClickSelection. */
    selection: { type: Object, required: true },
    /** What is chosen, in the plural: "foto's". */
    noun: { type: String, required: true },
})

const BUTTON = 'inline-flex items-center gap-1.5 rounded-md border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 cursor-pointer'

const active = computed(() => props.selection.active.value)
const allSelected = computed(() => props.selection.allSelected.value)
</script>
