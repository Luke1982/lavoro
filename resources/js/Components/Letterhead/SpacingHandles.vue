<template>
    <div class="pointer-events-none absolute inset-0 z-20">
        <div v-for="side in SIDES" :key="'band-' + side" class="absolute" :class="LOOK[kind].band" :style="bandStyle(side)" />
        <button v-for="side in SIDES" :key="side" type="button" :title="title(side)" :aria-label="title(side)"
            class="pointer-events-auto absolute rounded-full border border-white shadow transition-transform hover:scale-125"
            :class="[LOOK[kind].pill, VERTICAL_SIDES.includes(side) ? 'h-1.5 w-5 cursor-ns-resize' : 'h-5 w-1.5 cursor-ew-resize']"
            :style="pillStyle(side)" @click.stop @pointerdown.stop="grab($event, side)" />
        <span v-if="held" class="absolute z-30 whitespace-nowrap rounded px-1.5 py-0.5 text-[10px] font-semibold text-white shadow"
            :class="LOOK[kind].label" :style="labelStyle(held.side)">
            {{ LOOK[kind].name }} {{ NAMES[held.side] }}: {{ box[held.side] }} px
        </span>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { followPointer, useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import { clamp } from '@/Utilities/letterhead'

/**
 * Grips on the edges of the selected element to drag its padding (green, on
 * the inside) or its margin (orange, on the outside), with the space they
 * span tinted. Shift moves all four sides at once, Alt the opposite side too.
 */
const props = defineProps({
    box: { type: Object, required: true },
    kind: { type: String, required: true, validator: kind => ['padding', 'margin'].includes(kind) },
})

const SIDES = ['top', 'right', 'bottom', 'left']
const VERTICAL_SIDES = ['top', 'bottom']
const OPPOSITE = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' }
const NAMES = { top: 'boven', right: 'rechts', bottom: 'onder', left: 'links' }
const LIMIT = { min: 0, max: 80 }
const LOOK = {
    padding: { name: 'Binnenruimte', band: 'bg-emerald-400/15', pill: 'bg-emerald-500', label: 'bg-emerald-600', along: '70%' },
    margin: { name: 'Marge', band: 'bg-amber-400/20', pill: 'bg-amber-500', label: 'bg-amber-600', along: '30%' },
}

/** Which way a drag makes a side larger: padding grows inwards, margin outwards. */
const GROWS = {
    padding: { top: [0, 1], bottom: [0, -1], left: [1, 0], right: [-1, 0] },
    margin: { top: [0, -1], bottom: [0, 1], left: [-1, 0], right: [1, 0] },
}

const editor = useLetterheadEditor()
const held = ref(null)

function bandStyle(side) {
    const size = props.box[side] + 'px'
    return {
        top: { top: 0, left: 0, right: 0, height: size },
        bottom: { bottom: 0, left: 0, right: 0, height: size },
        left: { top: 0, bottom: 0, left: 0, width: size },
        right: { top: 0, bottom: 0, right: 0, width: size },
    }[side]
}

/** Padding grips sit on the inner edge, margin grips on the outer one, a little apart along the side. */
function pillStyle(side) {
    const inner = props.kind === 'padding' ? props.box[side] + 'px' : '0px'
    const along = LOOK[props.kind].along
    return VERTICAL_SIDES.includes(side)
        ? { [side]: inner, left: along, transform: `translate(-50%, ${side === 'top' ? '-50%' : '50%'})` }
        : { [side]: inner, top: along, transform: `translate(${side === 'left' ? '-50%' : '50%'}, -50%)` }
}

/** The value beside the grip while it is held, towards the middle of the element, clear of its toolbar. */
const LABEL_SHIFT = { top: 'translate(-50%, 70%)', bottom: 'translate(-50%, -170%)', left: 'translate(12px, -50%)', right: 'translate(calc(-100% - 12px), -50%)' }

function labelStyle(side) {
    return { ...pillStyle(side), transform: LABEL_SHIFT[side] }
}

function title(side) {
    return `${LOOK[props.kind].name} ${NAMES[side]}: sleep, of houd Shift ingedrukt voor alle kanten en Alt voor beide kanten`
}

function grab(event, side) {
    const start = props.box[side]
    const [x, y] = GROWS[props.kind][side]
    held.value = { side }
    followPointer(event, (dx, dy, move) => {
        const value = clamp(start + dx * x + dy * y, LIMIT)
        const sides = move.shiftKey ? SIDES : move.altKey ? [side, OPPOSITE[side]] : [side]
        editor.update(props.box, Object.fromEntries(sides.map(each => [each, value])))
    }, () => { held.value = null })
}
</script>
