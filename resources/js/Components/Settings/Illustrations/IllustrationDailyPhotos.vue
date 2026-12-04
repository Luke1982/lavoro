<template>
    <div class="relative h-[9.5rem] w-[15.5rem]">
        <div class="absolute inset-0 rounded-xl bg-white p-2 shadow-lg ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-600">
            <p class="text-[8px] font-semibold text-gray-900 dark:text-slate-100">Werkbon WB-0042</p>
            <p class="mt-1 flex items-center gap-1 text-[7px] font-semibold text-gray-700 dark:text-slate-200">
                <Camera class="size-2.5 text-lavoro-blue" /> Foto's van vandaag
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

            <div class="absolute inset-x-2 bottom-2 space-y-1">
                <div v-for="member in members" :key="member.initials" class="flex items-center gap-1.5">
                    <span class="flex size-4 items-center justify-center rounded-full bg-gray-100 text-[6px] font-semibold text-gray-600 dark:bg-slate-700 dark:text-slate-300">
                        {{ member.initials }}
                    </span>
                    <span class="flex flex-1 items-center gap-0.5 text-[7px] text-gray-600 dark:text-slate-300">
                        {{ member.name }}
                        <Crown v-if="member.lead" class="size-2 text-amber-500" />
                    </span>
                    <span class="flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[7px] font-semibold transition-colors duration-300"
                        :class="member.held
                            ? 'bg-gray-200 text-gray-400 dark:bg-slate-700 dark:text-slate-500'
                            : 'bg-lavoro-green text-gray-900'">
                        <Lock v-if="member.held" class="size-2" />
                        Afronden
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Camera, Crown, Lock, Image as ImageIcon } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * Een werkbon op een dag dat hij gepland is, met twee monteurs. De foto's komen er
 * een voor een bij; tot het ingestelde aantal er is, kan wie eraan gehouden wordt
 * zijn tijden niet afronden: iedereen, of alleen de hoofdverantwoordelijke met het
 * kroontje. Bij 0 kan iedereen meteen. Meer dan zes vakjes passen er niet: het
 * laatste staat dan voor de rest, met hoeveel dat er zijn.
 */
const props = defineProps({
    minimum: { type: [Number, String], default: 0 },
    enforcement: { type: String, default: 'everyone' },
})

const ROOM = 6

const asked = computed(() => Math.round(Math.max(0, Number(props.minimum) || 0)))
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

const MEMBERS = [
    { initials: 'JB', name: 'Jan', lead: true },
    { initials: 'AK', name: 'Anouk', lead: false },
]

const members = computed(() => MEMBERS.map(member => ({
    ...member,
    held: !enough.value && (props.enforcement === 'everyone' || member.lead),
})))
</script>
