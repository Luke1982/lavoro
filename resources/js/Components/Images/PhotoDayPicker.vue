<template>
    <div class="mt-4 rounded-lavoro-sm bg-amber-50 p-3 ring-1 ring-amber-200 dark:bg-amber-900/15 dark:ring-amber-800/60">
        <div class="flex gap-2 text-sm text-amber-900 dark:text-amber-200">
            <CalendarClock class="mt-0.5 size-4 shrink-0" />
            <div>
                <p class="font-semibold">Voor welke dag zijn deze foto's?</p>
                <p class="text-xs text-amber-800/80 dark:text-amber-300/80">
                    Op deze dagen kwam de werkbon foto's tekort. Kies per foto de dag waar hij bij hoort.
                    {{ todayPlanned ? 'Geen dag gekozen? Dan telt hij voor vandaag.' : 'Geen dag gekozen? Dan telt hij voor geen van deze dagen.' }}
                </p>
            </div>
        </div>

        <TransitionGroup tag="ul" class="mt-3 space-y-2" enter-from-class="opacity-0 -translate-y-1"
            enter-active-class="transition duration-200 ease-out" leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0">
            <li v-for="item in items" :key="item.id"
                class="flex items-start gap-3 rounded-lavoro-sm bg-white p-2 shadow-sm ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-700">
                <img :src="item.previewUrl" :alt="item.name" class="size-16 flex-none rounded-md object-cover" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs text-gray-500 dark:text-slate-400">{{ item.name }}</p>
                    <div role="radiogroup" :aria-label="'Dag voor ' + item.name" class="mt-1.5 flex flex-wrap gap-1.5">
                        <button v-for="day in days" :key="day.date" type="button" role="radio"
                            :aria-checked="item.day === day.date" :disabled="isFull(day, item)"
                            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold transition-all duration-200 cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
                            :class="item.day === day.date
                                ? 'bg-lavoro-blue text-white shadow-sm'
                                : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600'"
                            @click="$emit('choose', item, item.day === day.date ? null : day.date)">
                            <Check v-if="item.day === day.date" class="size-3 stroke-[3]" />
                            {{ dayLabel(day.date) }}
                            <span class="rounded-full px-1.5 text-[10px] tabular-nums"
                                :class="item.day === day.date ? 'bg-white/20' : 'bg-white text-gray-500 dark:bg-slate-800 dark:text-slate-400'">
                                nog {{ left(day) }}
                            </span>
                        </button>
                    </div>
                </div>
                <button type="button" title="Niet uploaden"
                    class="rounded-full p-1 text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-900/20 cursor-pointer"
                    @click="$emit('remove', item.id)">
                    <X class="size-4" />
                </button>
            </li>
        </TransitionGroup>

        <div class="mt-3 flex justify-end">
            <button type="button"
                class="inline-flex items-center gap-1.5 rounded-lavoro-sm bg-lavoro-blue px-4 py-2 text-sm font-semibold text-white transition-opacity hover:opacity-90 cursor-pointer"
                @click="$emit('upload')">
                <Upload class="size-4" />
                {{ items.length === 1 ? 'Foto uploaden' : items.length + " foto's uploaden" }}
            </button>
        </div>
    </div>
</template>

<script setup>
import { CalendarClock, Check, Upload, X } from '@lucide/vue'
import { parseYmd } from '@/Utilities/Utilities.js'

/**
 * Foto's die klaarstaan voor een werkbon die op eerdere plandagen foto's
 * tekortkwam. Per foto kies je één dag, of geen: dan telt hij voor de dag van
 * vandaag. Een dag die met de gekozen foto's vol is, valt af voor de andere
 * foto's; nog eens op de gekozen dag tikken haalt de keuze weg.
 */
const props = defineProps({
    /** The staged items of the upload queue, each with the day chosen for it. */
    items: { type: Array, required: true },
    /** [{ date: 'YYYY-MM-DD', missing }], oldest first, missing less what is already on its way. */
    days: { type: Array, required: true },
    todayPlanned: { type: Boolean, default: false },
})

defineEmits(['choose', 'remove', 'upload'])

const left = (day) => day.missing - props.items.filter((item) => item.day === day.date).length

const isFull = (day, item) => item.day !== day.date && left(day) <= 0

const dayLabel = (date) => parseYmd(date)
    .toLocaleDateString('nl-NL', { weekday: 'short', day: 'numeric', month: 'short' })
    .replace('.', '')
</script>
