<template>
    <div class="flex h-[9.5rem] w-[16rem] gap-2">
        <div class="relative flex-1 overflow-hidden rounded-lg bg-emerald-50 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
            <svg viewBox="0 0 160 150" class="absolute inset-0 size-full" preserveAspectRatio="none">
                <path d="M0 40 Q60 55 90 30 T160 45" class="fill-none stroke-white dark:stroke-slate-700" stroke-width="5" />
                <path d="M30 150 Q45 90 80 80 T150 0" class="fill-none stroke-white dark:stroke-slate-700" stroke-width="4" />
                <path d="M0 110 L160 95" class="fill-none stroke-white dark:stroke-slate-700" stroke-width="3" />
                <ellipse cx="125" cy="125" rx="30" ry="16" class="fill-sky-200 dark:fill-sky-900/60" />
            </svg>
            <div v-for="(pin, index) in pins" :key="index"
                class="absolute -translate-x-1/2 -translate-y-full transition-all duration-300 ease-out"
                :class="index < step ? 'opacity-100' : '-mt-2 opacity-0'"
                :style="{ left: pin.x + '%', top: pin.y + '%' }">
                <svg viewBox="0 0 24 24" class="size-4 drop-shadow">
                    <path d="M12 2C8 2 5 5 5 9c0 5 7 13 7 13s7-8 7-13c0-4-3-7-7-7z" :fill="pin.color" stroke="white" stroke-width="1.5" />
                    <circle cx="12" cy="9" r="2.5" fill="white" />
                </svg>
            </div>
        </div>
        <div class="flex w-[5.5rem] flex-col justify-center gap-1 rounded-lg bg-white p-1.5 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
            <div v-for="(item, index) in legend" :key="index" class="flex items-center gap-1 text-[7px] text-gray-700 dark:text-slate-300">
                <span class="size-2 shrink-0 rounded-full" :style="{ background: item.color }" />
                <span class="truncate">{{ item.label }}</span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * De kaart van de aankomende keuringen met de kleuren die nu zijn ingevuld: per
 * groep vallen er spelden op de kaart, en de legenda zegt wat ze betekenen.
 */
const props = defineProps({
    expired: { type: String, required: true },
    bands: { type: Array, default: () => [] },
    later: { type: String, required: true },
})

const SPOTS = [
    { x: 22, y: 30 }, { x: 70, y: 22 }, { x: 45, y: 55 }, { x: 15, y: 78 },
    { x: 82, y: 48 }, { x: 58, y: 85 }, { x: 35, y: 18 }, { x: 88, y: 75 },
]

const legend = computed(() => [
    { color: props.expired, label: 'Verlopen' },
    ...props.bands.map((band) => ({ color: band.color, label: 'Binnen ' + band.days + ' ' + (Number(band.days) === 1 ? 'dag' : 'dagen') })),
    { color: props.later, label: 'Later' },
])

const pins = computed(() => SPOTS.map((spot, index) => ({ ...spot, color: legend.value[index % legend.value.length].color })))

const step = useIllustrationLoop(() => SPOTS.length + 4, 400, () => SPOTS.length)
</script>
