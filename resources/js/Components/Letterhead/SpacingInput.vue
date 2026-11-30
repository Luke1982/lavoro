<template>
    <div class="relative select-none text-[0.65rem] font-medium" :class="margin ? MARGIN_BOX : ''">
        <template v-if="margin">
            <span class="absolute left-1.5 top-1 uppercase tracking-wide text-amber-700 dark:text-amber-300">Marge</span>
            <input v-for="side in SIDES" :key="side" type="number" min="0" max="80" :value="margin[side]"
                :aria-label="'Marge ' + NAMES[side]" :class="[FIELD, PLACE[side]]" @change="event => set(margin, side, event)">
        </template>
        <div class="relative rounded border border-dashed border-emerald-400 bg-emerald-50 px-9 py-6 dark:bg-emerald-900/20">
            <span class="absolute left-1.5 top-1 uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Binnenruimte</span>
            <input v-for="side in SIDES" :key="side" type="number" min="0" max="80" :value="padding[side]"
                :aria-label="'Binnenruimte ' + NAMES[side]" :class="[FIELD, PLACE[side]]" @change="event => set(padding, side, event)">
            <div class="rounded bg-white py-2 text-center text-gray-400 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">inhoud</div>
        </div>
    </div>
</template>

<script setup>
import { useLetterheadEditor } from '@/Composables/useLetterheadEditor'

/**
 * Margin and padding as the browser's inspector shows them: the margin around,
 * the padding inside it, the content in the middle, each side's pixels typed
 * where that side is. The same values the grips on the design drag.
 */
defineProps({
    padding: { type: Object, required: true },
    margin: { type: Object, default: null },
})

const SIDES = ['top', 'right', 'bottom', 'left']
const NAMES = { top: 'boven', right: 'rechts', bottom: 'onder', left: 'links' }
const PLACE = {
    top: 'absolute left-1/2 top-1 -translate-x-1/2',
    bottom: 'absolute bottom-1 left-1/2 -translate-x-1/2',
    left: 'absolute left-1 top-1/2 -translate-y-1/2',
    right: 'absolute right-1 top-1/2 -translate-y-1/2',
}
const FIELD = 'w-8 rounded border-0 bg-transparent p-0 text-center text-xs text-gray-800 hover:bg-white/80 focus:bg-white focus:ring-1 focus:ring-lavoro-blue dark:text-slate-100 dark:focus:bg-slate-900 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none'
const MARGIN_BOX = 'rounded-md border border-dashed border-amber-400 bg-amber-50 px-9 py-6 dark:bg-amber-900/20'

const editor = useLetterheadEditor()

function set(box, side, event) {
    editor.update(box, { [side]: Number(event.target.value) })
}
</script>
