<template>
    <div class="flex items-center gap-1.5 h-4 text-xs font-semibold text-gray-700 dark:text-slate-300">
        <component :is="group.icon" class="size-4" :class="group.iconClass" />
        {{ group.label }}
        <span v-if="count !== null"
            class="inline-flex items-center justify-center text-[10px] font-semibold bg-gray-100 dark:bg-slate-800 text-gray-500 dark:text-slate-400 rounded-full px-1.5 py-px">
            {{ count }}
        </span>
    </div>
</template>

<script setup>
defineProps({
    group: { type: Object, required: true },
    count: { type: Number, default: null },
})
</script>
