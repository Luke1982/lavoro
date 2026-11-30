<template>
    <section>
        <h3 class="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-slate-400">
            {{ title }}
            <span v-if="count"
                class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium normal-case tracking-normal text-gray-600 dark:bg-slate-800 dark:text-slate-300">
                {{ count }}
            </span>
        </h3>
        <slot />
    </section>
</template>

<script setup>
defineProps({
    title: { type: String, required: true },
    count: { type: Number, default: 0 },
});
</script>
