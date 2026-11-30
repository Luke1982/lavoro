<template>
    <div class="relative h-[9.5rem] w-[15.5rem]">
        <Transition name="drop">
            <div v-if="step >= 2"
                class="absolute inset-x-0 top-0 rounded-xl bg-white p-1.5 shadow-lg ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-600">
                <p class="flex items-center gap-1 text-[7px] text-gray-400">
                    <Bell class="size-2.5 text-lavoro-blue" /> Lavoro · {{ reminderTime }}
                </p>
                <p class="mt-0.5 text-[8px] leading-tight text-gray-900 dark:text-slate-100">
                    Let op, je moet om {{ APPOINTMENT }} bij Bakkerij Jansen zijn
                </p>
                <div class="mt-1 flex gap-1 text-[7px] font-semibold text-lavoro-blue">
                    <span class="flex items-center gap-0.5 rounded bg-lavoro-blue/10 px-1.5 py-0.5"><Navigation class="size-2" /> Route</span>
                    <span class="flex items-center gap-0.5 rounded bg-lavoro-blue/10 px-1.5 py-0.5"><Phone class="size-2" /> Bellen</span>
                </div>
            </div>
        </Transition>

        <div class="absolute inset-x-0 bottom-3">
            <div class="relative h-12">
                <div class="absolute inset-x-0 top-6 h-1 rounded-full bg-gray-200 dark:bg-slate-700" />
                <div class="absolute top-[1.15rem] flex h-5 items-center rounded bg-sky-100 px-1 text-[7px] font-semibold text-gray-900 ring-1 ring-sky-300 dark:bg-sky-900/40 dark:text-slate-100"
                    :style="{ left: APPOINTMENT_AT + '%' }">{{ APPOINTMENT }}</div>
                <div class="absolute top-4 flex -translate-x-1/2 flex-col items-center" :style="{ left: markAt + '%' }">
                    <Bell class="size-3 text-lavoro-blue" :class="{ 'ring-pulse': step === 2 }" />
                    <span class="mt-1.5 whitespace-nowrap text-[7px] font-semibold text-lavoro-blue">{{ minutesLabel }}</span>
                </div>
                <div class="absolute top-[1.3rem] size-2.5 -translate-x-1/2 rounded-full border-2 border-white bg-gray-700 shadow dark:border-slate-800 dark:bg-slate-200"
                    :class="step === 0 ? '' : 'transition-[left] duration-1000 ease-linear'" :style="{ left: cursorAt + '%' }" />
                <span class="absolute left-0 top-9 text-[6px] text-gray-400">{{ startTime }}</span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Bell, Navigation, Phone } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * De klok loopt naar een afspraak om half tien; zoveel minuten van tevoren als
 * ingesteld komt de herinnering binnen, met de knoppen Route en Bellen.
 */
const props = defineProps({
    minutes: { type: [Number, String], default: 60 },
})

const APPOINTMENT = '09:30'
const APPOINTMENT_MINUTES = 9 * 60 + 30
const APPOINTMENT_AT = 80

const lead = computed(() => Math.round(Math.min(240, Math.max(0, Number(props.minutes) || 0))))

/** The bar shows a little more than the lead time, so the reminder never sits on its edge. */
const span = computed(() => Math.max(60, Math.ceil((lead.value * 1.4) / 30) * 30))
const markAt = computed(() => APPOINTMENT_AT - (lead.value / span.value) * APPOINTMENT_AT)

const clock = (total) => {
    const minutes = ((total % 1440) + 1440) % 1440
    return String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0')
}

const reminderTime = computed(() => clock(APPOINTMENT_MINUTES - lead.value))
const startTime = computed(() => clock(APPOINTMENT_MINUTES - span.value))
const minutesLabel = computed(() => lead.value + ' min eerder')

const step = useIllustrationLoop(5, 1300, 2)

const cursorAt = computed(() => [0, markAt.value, markAt.value, APPOINTMENT_AT, APPOINTMENT_AT][step.value])
</script>

<style scoped>
.drop-enter-active,
.drop-leave-active {
    transition: opacity 0.3s ease, transform 0.3s ease;
}

.drop-enter-from,
.drop-leave-to {
    opacity: 0;
    transform: translateY(-0.75rem);
}

.ring-pulse {
    animation: ring 0.6s ease-in-out 2;
}

@keyframes ring {
    25% { transform: rotate(-18deg); }
    75% { transform: rotate(18deg); }
}
</style>
