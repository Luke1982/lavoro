<template>
    <div class="flex justify-end gap-2">
        <button type="button" @click="$emit('cancel')"
            class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
            Annuleren
        </button>
        <button type="button" @click="$emit('submit')" :disabled="processing"
            class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-60 disabled:cursor-not-allowed">
            {{ label }}
        </button>
    </div>
</template>
<script setup>
/** Annuleren en de knop die het formulier in een lade verstuurt, rechts onderin. */
defineProps({
    label: { type: String, required: true },
    processing: { type: Boolean, default: false },
})

defineEmits(['cancel', 'submit'])
</script>
