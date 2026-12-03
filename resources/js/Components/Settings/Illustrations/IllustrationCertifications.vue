<template>
    <div class="w-[15.5rem] rounded-lg bg-white p-2 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
        <div class="flex items-center justify-between">
            <span class="text-[8px] font-semibold text-gray-900 dark:text-slate-100">Keuring hefbrug</span>
            <span class="flex items-center gap-0.5 rounded-full bg-indigo-50 px-1.5 py-0.5 text-[6.5px] font-semibold text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">
                <Award class="size-2" /> NEN 3140
            </span>
        </div>
        <div class="mt-1.5 space-y-1">
            <div v-for="(check, index) in CHECKS" :key="check"
                class="flex items-center gap-1.5 rounded border px-1.5 py-1 transition-colors duration-500"
                :class="locked ? 'border-gray-100 bg-gray-50 dark:border-slate-800 dark:bg-slate-800/50' : 'border-gray-200 dark:border-slate-700'">
                <span class="flex-1 text-[7.5px]" :class="locked ? 'text-gray-400' : 'text-gray-800 dark:text-slate-200'">{{ check }}</span>
                <Lock v-if="locked" class="size-2.5 text-gray-400" />
                <span v-else class="flex size-3 items-center justify-center rounded-sm transition-colors duration-300"
                    :class="index < filled ? 'bg-green-500 text-white' : 'ring-1 ring-gray-300 dark:ring-slate-600'">
                    <Check v-if="index < filled" class="size-2" />
                </span>
            </div>
        </div>
        <div class="mt-1.5 flex items-center justify-between">
            <span class="text-[7px] text-gray-500 dark:text-slate-400">Tom · niet gecertificeerd</span>
            <Transition name="pop" mode="out-in">
                <span v-if="step > 0" :key="locked ? 'locked' : 'warned'"
                    class="rounded-full px-1.5 py-0.5 text-[6.5px] font-semibold"
                    :class="locked ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'">
                    {{ locked ? 'Alleen bekijken' : 'Waarschuwing' }}
                </span>
            </Transition>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Award, Check, Lock } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * Een monteur zonder de certificering die een keuring vraagt. Houden
 * certificeringen mensen tegen, dan gaat de keuring op slot; anders krijgt hij
 * een waarschuwing en vinkt hij de punten gewoon af.
 */
const props = defineProps({
    restricts: { type: Boolean, default: false },
})

const CHECKS = ['Hefarmen', 'Noodstop', 'Aarding']

const step = useIllustrationLoop(5, 1100, 4)

const locked = computed(() => props.restricts && step.value > 0)
const filled = computed(() => (props.restricts ? 0 : Math.max(0, step.value - 1)))
</script>

<style scoped>
.pop-enter-active,
.pop-leave-active {
    transition: opacity 0.25s ease, transform 0.25s ease;
}

.pop-enter-from,
.pop-leave-to {
    opacity: 0;
    transform: scale(0.9);
}
</style>
