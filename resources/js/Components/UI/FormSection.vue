<template>
    <section class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-800 shadow-sm">
        <div class="flex items-start justify-between gap-4 px-6 py-5 border-b border-gray-200 dark:border-slate-800">
            <div class="min-w-0">
                <h2 class="text-sm font-medium text-gray-900 dark:text-slate-100">{{ title }}</h2>
                <p v-if="subtitle" class="mt-1 text-xs text-gray-500 dark:text-slate-400">{{ subtitle }}</p>
            </div>
            <div v-if="$slots.actions" class="flex-none flex items-center gap-3">
                <slot name="actions" />
            </div>
        </div>
        <div :class="bodyClass">
            <slot />
        </div>
    </section>
</template>

<script setup>
/** A titled card on a settings or edit page: a header with an optional subtitle and actions, then the fields. */
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    bodyClass: { type: String, default: 'p-6 space-y-6' },
})
</script>
