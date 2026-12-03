<template>
    <div v-if="items.length">
        <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Vergelijkingen</p>
        <div class="space-y-1.5">
            <button v-for="item in items" :key="item.id" type="button"
                class="flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-sm ring-1 ring-inset ring-slate-200 transition-colors hover:bg-slate-50 dark:ring-slate-600 dark:hover:bg-slate-700"
                @click="emit('select', item.id)">
                <span class="truncate text-slate-800 dark:text-slate-200">met {{ item.other }}</span>
                <span class="shrink-0 text-xs font-medium text-slate-500 dark:text-slate-400">{{ item.text }}</span>
            </button>
        </div>
    </div>
</template>

<script setup>
/** The comparisons of what is selected on the fault canvas; picking one selects its line. */
defineProps({
    /** [{ id: edge id, other: the name at the other end, text: its rules in a few words }] */
    items: { type: Array, required: true },
})

const emit = defineEmits(['select'])
</script>
