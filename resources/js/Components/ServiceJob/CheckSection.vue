<template>
    <section class="overflow-hidden rounded-lavoro-sm border-lavoro-box bg-white shadow-lavoro-box dark:bg-slate-900">
        <button type="button" :aria-expanded="open"
            class="flex w-full items-center gap-3 px-5 py-4 text-left text-slate-900 transition-colors hover:bg-slate-50/60 dark:text-slate-100 dark:hover:bg-slate-800/40"
            @click="open = !open">
            <ChevronRightIcon class="size-5 shrink-0 text-slate-400 transition-transform duration-300 motion-reduce:transition-none"
                :class="open ? 'rotate-90' : ''" />
            <span class="min-w-0 flex-1">
                <span class="block text-base font-bold">{{ name }}</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ filled }} van {{ total }} ingevuld</span>
            </span>
            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold transition-colors duration-300" :class="pill.classes">
                {{ pill.text }}
            </span>
        </button>
        <div class="grid transition-[grid-template-rows] duration-[400ms] ease-[cubic-bezier(0.2,0.8,0.2,1)] motion-reduce:transition-none"
            :class="open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
            <div class="min-h-0 overflow-hidden">
                <div class="border-t border-slate-100 p-3 sm:p-4 dark:border-slate-800">
                    <slot />
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { ChevronRightIcon } from '@heroicons/vue/20/solid'

/**
 * One keurpuntgroep of a keuring, folding open and shut, with how far it is
 * filled in and whether a reading in it lies outside its maximum fault.
 */
const props = defineProps({
    name: { type: String, required: true },
    filled: { type: Number, required: true },
    total: { type: Number, required: true },
    faults: { type: Number, default: 0 },
})

const open = ref(true)

const pill = computed(() => {
    if (props.faults > 0) {
        return {
            text: props.faults === 1 ? '1 buiten afwijking' : `${props.faults} buiten afwijking`,
            classes: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        }
    }
    if (props.filled >= props.total) {
        return { text: 'Compleet', classes: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300' }
    }

    return {
        text: `${props.total - props.filled} open`,
        classes: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    }
})
</script>
