<template>
    <div role="alert" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm dark:border-amber-500/30 dark:bg-amber-950/40">
        <p class="flex items-center gap-2 font-semibold text-amber-800 dark:text-amber-200">
            <ExclamationTriangleIcon class="size-4 shrink-0" aria-hidden="true" />
            Dit botst met {{ appointments.length === 1 ? 'een andere afspraak' : appointments.length + ' andere afspraken' }}
        </p>
        <ul class="mt-2 flex flex-col gap-1 text-amber-900 dark:text-amber-100">
            <li v-for="appointment in appointments" :key="appointment">{{ appointment }}</li>
        </ul>
        <div v-if="collision.alternative"
            class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-amber-200 pt-3 dark:border-amber-500/30">
            <span class="text-amber-900 dark:text-amber-100">Die dag is nog vrij: {{ collision.alternative.label }}</span>
            <button type="button" @click="$emit('alternative', collision.alternative)"
                class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-amber-900 shadow-sm ring-1 ring-amber-300 transition hover:bg-amber-100 active:scale-95 dark:bg-amber-900/40 dark:text-amber-100 dark:ring-amber-500/40 dark:hover:bg-amber-900/60">
                <ClockIcon class="size-4" aria-hidden="true" />
                Op die tijd
            </button>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { ClockIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline'

/**
 * What an appointment would land on, as the server named it, and the free time
 * that day when there is one. Taking that time is the parent's to do: it knows
 * which fields hold the times.
 */
const props = defineProps({
    collision: { type: Object, required: true },
})

defineEmits(['alternative'])

const appointments = computed(() => props.collision.appointments)
</script>
