<template>
    <div class="w-[15.5rem] space-y-2">
        <div class="flex justify-between">
            <span v-for="day in WEEKDAYS" :key="day.value"
                class="flex size-7 items-center justify-center rounded-md text-[8px] font-semibold transition-all duration-300"
                :class="[
                    days.includes(day.value) ? 'bg-lavoro-blue text-white' : 'bg-white text-gray-400 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700',
                    day.value === today ? 'scale-110 shadow-md' : 'opacity-80',
                ]">
                {{ day.label }}
            </span>
        </div>

        <div class="rounded-lg bg-white p-2 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
            <div class="relative h-3 rounded-full bg-gray-100 dark:bg-slate-800">
                <div class="absolute inset-y-0 rounded-full"
                    :class="days.includes(today) ? 'bg-lavoro-blue/30' : 'bg-gray-200 dark:bg-slate-700'"
                    :style="{ left: startAt + '%', width: Math.max(0, endAt - startAt) + '%' }" />
                <div class="absolute -top-0.5 h-4 w-0.5 rounded-full bg-gray-800 dark:bg-slate-100"
                    :class="step % STEPS_PER_DAY === 0 ? '' : 'transition-[left] duration-300 ease-linear'"
                    :style="{ left: (hour / 24) * 100 + '%' }" />
            </div>
            <div class="mt-1 flex justify-between text-[7px] text-gray-400">
                <span>00:00</span>
                <span class="font-semibold text-lavoro-blue">{{ start }} – {{ end }}</span>
                <span>24:00</span>
            </div>
        </div>

        <div class="flex items-center gap-1.5 rounded-lg bg-white px-2 py-1.5 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
            <span class="relative flex size-2.5">
                <span v-if="active" class="absolute inline-flex size-full animate-ping rounded-full bg-green-400 opacity-75" />
                <span class="relative inline-flex size-2.5 rounded-full" :class="active ? 'bg-green-500' : 'bg-gray-300 dark:bg-slate-600'" />
            </span>
            <span class="text-[8px] font-semibold text-gray-900 dark:text-slate-100">
                {{ active ? 'Locatie actief' : 'Locatie gepauzeerd buiten werktijd' }}
            </span>
            <span class="ml-auto text-[7px] tabular-nums text-gray-400">{{ clock }}</span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'
import { WEEKDAYS } from '@/Utilities/Utilities'

/**
 * Een week die voorbij loopt, per dag de klok van middernacht tot middernacht.
 * Alleen op de gekozen dagen en binnen de gekozen tijd staat de locatie van de
 * monteur aan, zoals de melding op zijn telefoon zegt.
 */
const props = defineProps({
    start: { type: String, default: '07:00' },
    end: { type: String, default: '18:00' },
    days: { type: Array, default: () => [] },
})


const STEPS_PER_DAY = 8
const HOURS_PER_STEP = 24 / STEPS_PER_DAY

const toHours = (time) => {
    const [hours, minutes] = String(time ?? '').split(':').map(Number)
    return (hours || 0) + (minutes || 0) / 60
}

const startAt = computed(() => (toHours(props.start) / 24) * 100)
const endAt = computed(() => (toHours(props.end) / 24) * 100)

const step = useIllustrationLoop(STEPS_PER_DAY * 7, 260, 4)

const today = computed(() => Math.floor(step.value / STEPS_PER_DAY) + 1)
const hour = computed(() => (step.value % STEPS_PER_DAY) * HOURS_PER_STEP + HOURS_PER_STEP / 2)
const clock = computed(() => String(Math.floor(hour.value)).padStart(2, '0') + ':' + (hour.value % 1 ? '30' : '00'))

const active = computed(() => props.days.includes(today.value)
    && hour.value >= toHours(props.start) && hour.value < toHours(props.end))
</script>
