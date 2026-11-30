<template>
    <div class="flex items-center gap-3 text-sm text-gray-700 dark:text-slate-300">
        <input type="checkbox" :checked="!!value" class="rounded border-gray-300 text-lavoro-blue" :aria-label="label"
            @change="event => emit('update', event.target.checked ? fallback : null)">
        {{ label }}
        <input v-if="value" type="color" :value="value" :class="COLOR_INPUT" :aria-label="'Kleur: ' + label"
            @input="event => emit('update', event.target.value)">
    </div>
</template>

<script setup>
import { COLOR_INPUT } from '@/Components/Letterhead/styles'

/** A colour that is either off or set: a tick to have one, then the colour itself. */
defineProps({
    label: { type: String, required: true },
    value: { type: String, default: null },
    fallback: { type: String, default: '#f3f4f6' },
})
const emit = defineEmits(['update'])
</script>
