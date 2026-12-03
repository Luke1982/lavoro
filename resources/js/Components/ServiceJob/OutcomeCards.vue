<template>
    <div role="radiogroup" :aria-label="label" class="grid gap-3"
        :class="compact ? 'grid-cols-2 sm:grid-cols-3 xl:grid-cols-5' : 'grid-cols-2 lg:grid-cols-5'">
        <button v-for="option in options" :key="option.id" type="button" role="radio"
            :aria-checked="model === option.id" :aria-disabled="disabled || isBlocked(option)"
            class="relative flex flex-col items-start gap-1 rounded-lavoro-sm border-[1.5px] text-left transition-[background-color,border-color,box-shadow,color] duration-300 motion-reduce:transition-none"
            :class="[compact ? 'min-h-16 p-3' : 'min-h-[5.25rem] p-3.5', cardClass(option)]"
            @click="pick(option)">
            <span class="flex items-center gap-2 text-sm font-bold">
                <LockClosedIcon v-if="isBlocked(option)" class="size-4 shrink-0" />
                <span v-else class="size-2.5 shrink-0 rounded-full transition-transform duration-300"
                    :class="[DOTS[option.id] ?? 'bg-slate-400', model === option.id ? 'scale-125' : '']" />
                {{ option.name }}
            </span>
            <span class="text-xs leading-snug text-slate-500 dark:text-slate-400">
                {{ isBlocked(option) ? blockedReason : (SUBTITLES[option.id] ?? '') }}
            </span>
        </button>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { LockClosedIcon } from '@heroicons/vue/20/solid'

/**
 * The outcome of a keuring as cards, one per outcome. An outcome a reading
 * outside its maximum fault holds back (Instellingen > Periodieke controles) stays in
 * view, dashed and locked, with the reason, so nobody wonders where it went.
 */
const props = defineProps({
    /** ServiceJobOutcomes::comboBoxArray(): [{ id: case name, name: Dutch value }] */
    options: { type: Array, required: true },
    /** The Dutch values a keuring with faults cannot get now. */
    blockedOutcomes: { type: Array, default: () => [] },
    faultCount: { type: Number, default: 0 },
    disabled: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    label: { type: String, default: 'Uitkomst van de keuring' },
})

const model = defineModel({ type: String, default: null })

const SUBTITLES = {
    goedkeur: 'Alles in orde',
    afkeur: 'Niet in orde',
    reparatie: 'In orde na een reparatie',
    tijdelijk_goedkeur: 'Voor een aantal dagen',
    nog_geen_uitkomst: 'Nog niet besloten',
}

const DOTS = {
    goedkeur: 'bg-green-500',
    afkeur: 'bg-red-500',
    reparatie: 'bg-amber-500',
    tijdelijk_goedkeur: 'bg-amber-400',
    nog_geen_uitkomst: 'bg-slate-400',
}

const isBlocked = option => props.faultCount > 0 && props.blockedOutcomes.includes(option.name)

const blockedReason = computed(() => (props.faultCount === 1
    ? 'Kan niet: 1 meting buiten de afwijking'
    : `Kan niet: ${props.faultCount} metingen buiten de afwijking`))

function cardClass(option) {
    if (isBlocked(option)) {
        return 'cursor-not-allowed border-dashed border-slate-300 bg-slate-50 text-slate-400 dark:border-slate-600 dark:bg-slate-800/60 dark:text-slate-500'
    }
    if (model.value === option.id) {
        return 'border-lavoro-blue bg-lavoro-lightblue text-slate-900 shadow-[0_0_0_3px_rgba(37,99,255,0.15)] dark:bg-blue-900/30 dark:text-white'
    }

    return props.disabled
        ? 'cursor-not-allowed border-slate-200 bg-white text-slate-500 dark:border-slate-700 dark:bg-slate-900'
        : 'border-slate-200 bg-white text-slate-900 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-slate-500'
}

function pick(option) {
    if (props.disabled || isBlocked(option)) return
    model.value = option.id
}
</script>
