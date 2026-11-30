<template>
    <div class="relative h-[9.5rem] w-[15.5rem]">
        <div class="overflow-hidden rounded-lg bg-white ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
            <div class="flex border-b border-gray-100 pl-12 text-[7px] text-gray-400 dark:border-slate-700">
                <span v-for="hour in HOURS" :key="hour" class="flex-1 py-0.5">{{ hour }}</span>
            </div>
            <div v-for="name in TECHNICIANS" :key="name"
                class="relative flex h-9 items-center border-b border-gray-100 last:border-b-0 dark:border-slate-700">
                <span class="w-12 shrink-0 truncate px-1.5 text-[8px] font-semibold text-gray-900 dark:text-slate-100">{{ name }}</span>
                <span class="h-full flex-1 border-l border-gray-100 dark:border-slate-700" />
            </div>
            <div class="striped absolute left-[5.4rem] top-[1.15rem] flex h-8 w-[5.5rem] items-center justify-center rounded text-[7px] font-semibold text-gray-500 dark:text-slate-400">
                Vakantie
            </div>
        </div>

        <div class="absolute left-0 top-0 h-7 w-[4.2rem] rounded border-l-[3px] bg-sky-100 px-1 py-0.5 text-[7px] leading-tight text-gray-900 shadow-sm transition-all duration-700 ease-in-out dark:bg-sky-900/40 dark:text-slate-100"
            :class="[cardPlace, refused ? 'shake border-red-500' : 'border-sky-500']">
            <p class="font-semibold">Ketel lekt</p>
            <p class="text-gray-600 dark:text-slate-400">09:00 – 10:30</p>
        </div>

        <Transition name="pop">
            <div v-if="allowed && step === 2"
                class="absolute bottom-1 right-1 w-[8.5rem] rounded-lg bg-white p-1.5 shadow-lg ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-600">
                <p class="flex items-center gap-1 text-[8px] font-semibold text-gray-900 dark:text-slate-100">
                    <AlertTriangle class="size-2.5 text-amber-600" /> Niet beschikbaar
                </p>
                <div class="mt-1 flex justify-end gap-1 text-[7px] font-semibold">
                    <span class="rounded px-1.5 py-0.5 text-gray-600 ring-1 ring-gray-300 dark:text-slate-300 dark:ring-slate-600">Annuleren</span>
                    <span class="rounded bg-amber-600 px-1.5 py-0.5 text-white shadow-[0_0_0_3px_rgb(217_119_6/0.25)]">Toch inplannen</span>
                </div>
            </div>
        </Transition>
        <Transition name="pop">
            <div v-if="refused"
                class="absolute bottom-1 right-1 flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-[8px] font-semibold text-red-700 dark:bg-red-900/40 dark:text-red-300">
                <Ban class="size-2.5" /> Geblokkeerd
            </div>
        </Transition>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { AlertTriangle, Ban } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * Een afspraak die op een vrije dag van een monteur wordt gesleept. Mag dat, dan
 * vraagt de planner het eerst en landt hij; mag het niet, dan stuit hij terug.
 */
const props = defineProps({
    allowed: { type: Boolean, default: false },
})

const HOURS = ['08', '09', '10', '11']
const TECHNICIANS = ['Jan', 'Sanne', 'Tom']
const WAITING = 'translate-x-[11rem] translate-y-[6.4rem] opacity-60'
const ON_BLOCK = 'translate-x-[5.9rem] translate-y-[1.3rem]'

const step = useIllustrationLoop(5, 1100, 3)

const refused = computed(() => !props.allowed && step.value === 2)

/** Waiting at the bottom right, dragged onto the day off, and then landed or sent back. */
const cardPlace = computed(() => {
    const onBlock = props.allowed ? step.value >= 1 && step.value <= 3 : step.value === 1 || step.value === 2
    if (!onBlock) return WAITING
    return step.value === 1 ? ON_BLOCK + ' scale-105 shadow-lg' : ON_BLOCK
})
</script>

<style scoped>
.striped {
    background: repeating-linear-gradient(135deg, rgb(148 163 184 / 0.25) 0 4px, transparent 4px 8px);
}

.pop-enter-active,
.pop-leave-active {
    transition: opacity 0.25s ease, transform 0.25s ease;
}

.pop-enter-from,
.pop-leave-to {
    opacity: 0;
    transform: scale(0.9);
}

.shake {
    animation: shake 0.4s;
}

@keyframes shake {
    25% { margin-left: -3px; }
    75% { margin-left: 3px; }
}
</style>
