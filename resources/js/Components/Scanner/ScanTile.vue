<template>
    <button type="button" :disabled="disabled"
        class="flex flex-col items-center gap-2 rounded-lavoro-sm border-2 px-3 py-4 text-center transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-40"
        :class="chosen
            ? 'scale-[1.02] border-lavoro-blue bg-lavoro-blue/10 shadow-md'
            : 'border-gray-200 hover:border-lavoro-blue/60 dark:border-slate-600'">
        <span class="flex items-center gap-1.5 text-lavoro-blue">
            <slot />
        </span>
        <span class="text-sm font-semibold text-gray-900 dark:text-slate-100">{{ label }}</span>
        <span v-if="detail" class="text-xs text-gray-500 dark:text-slate-400">{{ detail }}</span>
    </button>
</template>

<script setup>
/** One choice the scanner offers as a large tile: its icons, what it does and a line about it. */
defineProps({
    label: { type: String, required: true },
    detail: { type: String, default: '' },
    chosen: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
})
</script>
