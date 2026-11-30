<template>
    <div class="grid size-[5.75rem] gap-0.5 rounded-md bg-gray-100 p-1 dark:bg-slate-800" :class="LAYOUT[shape]" role="radiogroup" :aria-label="label">
        <div v-if="shape === 'fill'" class="flex flex-col justify-center gap-1.5 rounded bg-white px-1.5 shadow-sm ring-1 ring-lavoro-blue/40 dark:bg-slate-700"
            title="Over de volle breedte">
            <span v-for="line in 3" :key="line" class="h-1 rounded-full bg-lavoro-blue" />
        </div>

        <template v-else>
            <button v-for="cell in cells" :key="cell.h + cell.v" type="button" role="radio" :aria-checked="cell.active"
                :aria-label="cell.title" :title="cell.title"
                class="group flex items-center rounded transition-colors"
                :class="[cell.active ? ACTIVE : IDLE, PLACE[shape]]" @click="emit('update', { h: cell.h, v: cell.v })">
                <span v-for="dot in shape === 'spread' ? 3 : 1" :key="dot" class="rounded-full transition-all"
                    :class="cell.active ? 'size-2.5 bg-lavoro-blue' : 'size-1 bg-gray-400 group-hover:size-1.5 group-hover:bg-gray-500'" />
            </button>
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue'

/**
 * Nine places in a square: left, middle or right, at the top, the middle or
 * the bottom. When one axis does not apply, its squares merge: three columns
 * when only left to right counts, three rows with the dots spread when a row is
 * spread over its width, one filled block when everything fills the width.
 */
const props = defineProps({
    h: { type: String, default: null },
    v: { type: String, default: null },
    /** Only left to right counts: the vertical squares merge into columns. */
    fixedV: { type: Boolean, default: false },
    /** Spread over the width: the horizontal squares merge into rows. */
    spread: { type: Boolean, default: false },
    /** Filling the width: nothing to pick. */
    fill: { type: Boolean, default: false },
    label: { type: String, default: 'Uitlijning' },
})
const emit = defineEmits(['update'])

const AXIS = ['start', 'center', 'end']
const NAMES = {
    h: { start: 'links', center: 'midden', end: 'rechts' },
    v: { start: 'boven', center: 'midden', end: 'onder' },
}
const LAYOUT = { fill: 'grid-cols-1', columns: 'grid-cols-3', spread: 'grid-rows-3', free: 'grid-cols-3 grid-rows-3' }
const PLACE = { columns: 'flex-col justify-center', spread: 'justify-between px-1.5', free: 'justify-center' }
const ACTIVE = 'bg-white shadow-sm ring-1 ring-lavoro-blue/40 dark:bg-slate-700'
const IDLE = 'hover:bg-white/70 dark:hover:bg-slate-700/60'

const shape = computed(() => {
    if (props.fill) return 'fill'
    if (props.fixedV) return 'columns'
    if (props.spread) return 'spread'
    return 'free'
})

const cells = computed(() => {
    if (shape.value === 'columns') {
        return AXIS.map(h => ({ h, v: props.v, active: props.h === h, title: 'Horizontaal ' + NAMES.h[h] }))
    }
    if (shape.value === 'spread') {
        return AXIS.map(v => ({ h: props.h, v, active: props.v === v, title: 'Verdeeld, ' + NAMES.v[v] }))
    }
    return AXIS.flatMap(v => AXIS.map(h => ({ h, v, active: props.h === h && props.v === v, title: NAMES.v[v] + ' ' + NAMES.h[h] })))
})
</script>
