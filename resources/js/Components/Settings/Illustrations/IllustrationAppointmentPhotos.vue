<template>
    <div class="relative h-[9.5rem] w-[15.5rem]">
        <div class="absolute inset-0 rounded-xl bg-white p-2 shadow-lg ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-600">
            <p class="text-[8px] font-semibold text-gray-900 dark:text-slate-100">Tijden en handtekening</p>
            <div class="mt-1 flex gap-1 text-[7px] text-gray-600 dark:text-slate-300">
                <span class="rounded bg-gray-100 px-1 py-0.5 dark:bg-slate-700">08:00</span>
                <span class="rounded bg-gray-100 px-1 py-0.5 dark:bg-slate-700">12:30</span>
            </div>

            <template v-if="enabled">
                <p class="mt-2 flex items-center gap-1 text-[7px] font-semibold text-gray-700 dark:text-slate-200">
                    <Camera class="size-2.5 text-lavoro-blue" /> Jouw foto's
                    <span class="font-normal text-gray-400">{{ counter }}</span>
                </p>
                <div class="mt-1 flex h-7 gap-1">
                    <span v-for="tile in tiles" :key="tile.key"
                        class="flex size-7 items-center justify-center rounded text-[7px] font-semibold transition-colors duration-300"
                        :class="tile.taken
                            ? 'bg-sky-100 text-sky-700 ring-1 ring-sky-300 dark:bg-sky-900/40 dark:text-sky-300 dark:ring-sky-700'
                            : 'border border-dashed border-gray-300 text-gray-400 dark:border-slate-600'">
                        <template v-if="tile.rest">+{{ tile.rest }}</template>
                        <ImageIcon v-else-if="tile.taken" class="size-3" />
                    </span>
                </div>
            </template>

            <div class="absolute inset-x-2 bottom-2 flex items-center justify-between">
                <svg viewBox="0 0 60 16" class="h-4 w-14 text-gray-700 dark:text-slate-300" fill="none" stroke="currentColor"
                    stroke-width="1.2" stroke-linecap="round">
                    <path d="M2 12 C 8 2, 12 2, 14 10 S 22 14, 26 6 S 34 2, 38 10 S 48 12, 58 4" />
                </svg>
                <span class="rounded px-2 py-0.5 text-[7px] font-semibold transition-colors duration-300"
                    :class="enough ? 'bg-lavoro-green text-gray-900' : 'bg-gray-200 text-gray-400 dark:bg-slate-700 dark:text-slate-500'">
                    Opslaan
                </span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Camera, Image as ImageIcon } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * Het venster waarin een monteur de eigen tijden afrondt. De foto's komen er een
 * voor een bij; pas als het ingestelde aantal er is, kan er opgeslagen worden. Bij
 * 0 kan dat meteen. Meer dan zes vakjes passen er niet: het laatste staat dan voor
 * de rest, met hoeveel dat er zijn. Staan de foto's uit, dan heeft het venster ze
 * niet en kan er meteen opgeslagen worden.
 */
const props = defineProps({
    enabled: { type: Boolean, default: true },
    minimum: { type: [Number, String], default: 0 },
})

const ROOM = 6

const asked = computed(() => (props.enabled ? Math.round(Math.max(0, Number(props.minimum) || 0)) : 0))
const shown = computed(() => Math.min(asked.value, ROOM))
const rest = computed(() => asked.value - shown.value + 1)

const step = useIllustrationLoop(() => shown.value + 3, 900)

const filled = computed(() => Math.min(shown.value, step.value))
const taken = computed(() => (filled.value === shown.value ? asked.value : filled.value))
const enough = computed(() => taken.value >= asked.value)

const tiles = computed(() => Array.from({ length: shown.value }, (_, index) => ({
    key: index,
    taken: index < filled.value,
    rest: asked.value > ROOM && index === shown.value - 1 ? rest.value : null,
})))

const counter = computed(() => (asked.value === 0 ? 'geen minimum' : taken.value + ' van ' + asked.value))
</script>
