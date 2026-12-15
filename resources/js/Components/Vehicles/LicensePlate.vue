<template>
    <span v-if="plate"
        class="inline-flex items-center rounded-sm border border-black/20 border-l-[6px] border-l-blue-700 bg-yellow-400 px-2 py-0.5 font-mono text-sm font-bold tracking-wider text-black">
        {{ plate }}
    </span>
    <span v-else class="text-xs italic text-gray-400 dark:text-slate-500">Geen kenteken</span>
</template>

<script setup>
/** Een kenteken zoals het op de auto staat: geel, met de blauwe rand. */
defineProps({
    plate: { type: String, default: null },
})
</script>
