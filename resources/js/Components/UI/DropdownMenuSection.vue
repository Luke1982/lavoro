<template>
    <div class="border-t border-gray-100 py-1 first:border-t-0 first:pt-0 empty:hidden dark:border-slate-700">
        <p v-if="title" class="px-3 py-1 text-xs font-medium text-gray-500 dark:text-slate-400">{{ title }}</p>
        <slot />
    </div>
</template>

<script setup>
/** A group of lines in a DropdownMenu, under a line from the group above it. Without lines it is not drawn. */
defineProps({
    title: { type: String, default: null },
})
</script>
