<template>
    <span v-if="date" class="rounded-full px-2 py-0.5 text-xs whitespace-nowrap" :class="state.classes" v-tooltip="state.label">
        {{ nlDate(date) }}
    </span>
    <span v-else class="text-xs italic text-gray-400 dark:text-slate-500">{{ copy.none }}</span>
</template>

<script setup>
import { computed } from 'vue'
import dayjs from '@/Utilities/dayjs'
import { nlDate } from '@/Utilities/Utilities'

/**
 * Een datum waarop iets moet gebeuren, met een kleur: rood als hij voorbij is,
 * oranje binnen een maand, zodat er nog tijd is om het in te plannen. De
 * soort bepaalt de woorden: de service van gereedschap of de APK van een voertuig.
 */
const props = defineProps({
    date: { type: String, default: null },
    kind: { type: String, default: 'service', validator: (kind) => ['service', 'apk'].includes(kind) },
})

const COPY = {
    service: { none: 'Geen servicedatum', overdue: 'Service is verlopen', soon: 'Service binnen een maand', later: 'Volgende service' },
    apk: { none: 'Geen APK-datum', overdue: 'APK is verlopen', soon: 'APK verloopt binnen een maand', later: 'APK geldig tot' },
}

const copy = computed(() => COPY[props.kind])

const state = computed(() => {
    const day = dayjs(props.date).endOf('day')

    if (day.isBefore(dayjs())) {
        return { label: copy.value.overdue, classes: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' }
    }
    if (day.isBefore(dayjs().add(1, 'month'))) {
        return { label: copy.value.soon, classes: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }
    }

    return { label: copy.value.later, classes: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' }
})
</script>
