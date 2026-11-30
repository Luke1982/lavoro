<template>
    <div class="flex items-center justify-between gap-3 text-sm text-gray-700 dark:text-slate-300">
        <span>{{ label }}</span>
        <div class="inline-flex items-center rounded-md ring-1 ring-gray-200 dark:ring-slate-700">
            <button type="button" :disabled="!canLess" :title="canLess ? 'Eén minder' : lessBlocked" :aria-label="label + ': één minder'"
                class="flex size-7 items-center justify-center rounded-l-md text-gray-600 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-300 dark:hover:bg-slate-800"
                @click="emit('less')">
                <Minus class="size-3.5" />
            </button>
            <span class="w-8 text-center text-sm font-semibold tabular-nums text-gray-900 dark:text-slate-100">{{ value }}</span>
            <button type="button" :disabled="!canMore" :title="canMore ? 'Eén meer' : moreBlocked" :aria-label="label + ': één meer'"
                class="flex size-7 items-center justify-center rounded-r-md text-gray-600 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-slate-300 dark:hover:bg-slate-800"
                @click="emit('more')">
                <Plus class="size-3.5" />
            </button>
        </div>
    </div>
</template>

<script setup>
import { Minus, Plus } from '@lucide/vue'

/** A count with a button for one less and one more, each saying why when it cannot. */
defineProps({
    label: { type: String, required: true },
    value: { type: Number, required: true },
    canLess: { type: Boolean, default: true },
    canMore: { type: Boolean, default: true },
    lessBlocked: { type: String, default: 'Kan niet minder' },
    moreBlocked: { type: String, default: 'Kan niet meer' },
})
const emit = defineEmits(['less', 'more'])
</script>
