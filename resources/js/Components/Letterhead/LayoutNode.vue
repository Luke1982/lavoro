<template>
    <div ref="slotEl" data-layout-node class="relative" :style="slotStyle">
        <template v-if="editor.dragged && parent && !isGroup(node)">
            <div v-for="side in ['left', 'right']" :key="side" class="absolute inset-y-0 z-10 w-1/2"
                :class="side === 'left' ? 'left-0' : 'right-0'"
                @dragover="editor.over($event, halfTarget(side))" @dragleave="editor.leave(halfTarget(side))"
                @drop="editor.land($event, halfTarget(side))" />
        </template>

        <div class="relative" :style="marginStyle">
            <SpacingHandles v-if="handles && parent" kind="margin" :box="node.margin" />
            <div class="relative rounded-sm outline-offset-0" :class="outline" :style="boxStyle" @click.stop="editor.toggle(node.id)">
                <LayoutGroup v-if="isGroup(node)" :group="node" :path="path" />
                <LayoutBlock v-else :block="node" :selected="selected" />
                <SpacingHandles v-if="handles" kind="padding" :box="node.padding" />

                <span v-if="selected && parent" class="pointer-events-none absolute -top-3.5 left-0 z-30 rounded bg-lavoro-blue px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white shadow">
                    {{ name }}
                </span>
                <div v-if="selected && parent" class="absolute -top-3.5 right-0 z-30 flex items-center gap-0.5 rounded-md bg-white p-0.5 shadow ring-1 ring-black/10">
                    <button type="button" draggable="true" title="Verplaatsen" aria-label="Verplaatsen" :class="TOOL"
                        class="cursor-grab" @click.stop @dragstart="editor.startDrag($event, { kind: 'node', id: node.id })" @dragend="editor.endDrag()">
                        <GripVertical class="size-3.5" />
                    </button>
                    <button type="button" title="Bovenliggende kiezen" aria-label="Bovenliggende kiezen" :class="TOOL"
                        @click.stop="editor.select(parent.id)">
                        <ArrowUpLeft class="size-3.5" />
                    </button>
                    <button type="button" title="Verwijderen" aria-label="Verwijderen" :class="TOOL"
                        class="hover:!bg-red-50 hover:!text-red-600" @click.stop="editor.remove(node.id)">
                        <Trash2 class="size-3.5" />
                    </button>
                </div>
            </div>
        </div>

        <template v-if="editor.dragged && parent">
            <div v-for="zone in edgeZones" :key="zone.key" class="absolute z-20" :class="zone.area"
                @dragover="editor.over($event, zone.target)" @dragleave="editor.leave(zone.target)" @drop="editor.land($event, zone.target)" />
        </template>
        <div v-if="indicator" class="pointer-events-none absolute z-30 rounded-full bg-lavoro-blue" :class="indicator" />

        <div v-if="parent?.direction === 'row' && index < parent.children.length - 1" title="Sleep om de breedtes te verdelen"
            class="group/gutter absolute inset-y-0 -right-2 z-20 flex w-4 cursor-col-resize justify-center" @pointerdown="resize">
            <div class="w-0.5 rounded-full bg-transparent group-hover/gutter:bg-lavoro-blue" />
        </div>

        <p v-for="message in editor.errorsAt(path)" :key="message" class="mt-1 text-left text-xs text-red-600">{{ message }}</p>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { ArrowUpLeft, GripVertical, Trash2 } from '@lucide/vue'
import { followPointer, useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import { BLOCK_LABELS, GROUP_LABELS, isGroup, resizeShares, spacing } from '@/Utilities/letterhead'
import LayoutBlock from '@/Components/Letterhead/LayoutBlock.vue'
import LayoutGroup from '@/Components/Letterhead/LayoutGroup.vue'
import SpacingHandles from '@/Components/Letterhead/SpacingHandles.vue'

/**
 * One element in the place its group gives it, drawn as the mail or PDF draws it: the
 * space between it and the one before, its margin, its padding and background,
 * then the block or group itself. Clicking it selects it, clicking it again
 * lets go. While something is dragged, its edges take what is dropped there.
 */
const props = defineProps({
    node: { type: Object, required: true },
    path: { type: String, required: true },
    parent: { type: Object, default: null },
    index: { type: Number, default: 0 },
})

const editor = useLetterheadEditor()
const slotEl = ref(null)
const selected = computed(() => editor.selectedId === props.node.id)
const handles = computed(() => selected.value && !editor.dragged)
const name = computed(() => isGroup(props.node) ? GROUP_LABELS[props.node.direction] : BLOCK_LABELS[props.node.type])

const MAIN_AXIS = { start: 'flex-start', center: 'center', end: 'flex-end', stretch: 'stretch' }
const FROM_HORIZONTAL = { left: 'start', center: 'center', right: 'end' }
const FROM_VERTICAL = { top: 'start', middle: 'center', bottom: 'end' }
const TOOL = 'rounded p-0.5 text-gray-500 hover:bg-gray-100 hover:text-gray-800'

const inRow = computed(() => props.parent?.direction === 'row')

/**
 * Where the group puts this element, as the mail or PDF does: in a row at its share of
 * the width and at the row's height, in a column across the full width or at
 * the side the column says. A block aligned on its own overrides both.
 */
const slotStyle = computed(() => {
    const parent = props.parent
    if (!parent) return {}
    const gap = props.index ? parent.gap : 0
    const own = !isGroup(props.node)
    if (inRow.value) {
        const vertical = own && props.node.valign ? FROM_VERTICAL[props.node.valign] : parent.align_items
        return { paddingLeft: gap + 'px', flex: props.node.basis ? `0 0 ${props.node.basis}%` : '1 1 0%', minWidth: 0, display: 'flex', flexDirection: 'column', justifyContent: MAIN_AXIS[vertical] }
    }
    const horizontal = parent.align_items === 'stretch' || !own ? parent.align_items : FROM_HORIZONTAL[props.node.align ?? 'left']
    return { paddingTop: gap + 'px', display: 'flex', flexDirection: 'column', alignItems: MAIN_AXIS[horizontal] }
})

const marginStyle = computed(() => ({
    padding: spacing(props.node.margin),
    maxWidth: '100%',
    width: !props.parent || inRow.value || props.parent.align_items === 'stretch' ? '100%' : 'auto',
}))

const boxStyle = computed(() => ({
    padding: spacing(props.node.padding),
    backgroundColor: props.node.background ?? undefined,
    textAlign: props.node.align ?? undefined,
}))

const outline = computed(() => {
    if (selected.value) return 'outline outline-2 outline-lavoro-blue'
    return isGroup(props.node) ? 'outline outline-1 outline-dashed outline-gray-300' : 'hover:outline hover:outline-1 hover:outline-blue-300'
})

const nextId = computed(() => props.parent?.children[props.index + 1]?.id ?? null)
const into = beforeId => ({ kind: 'into', parentId: props.parent.id, beforeId })

/** A block's halves: in a row they put what is dropped before or after it, in a column beside it in a new row. */
function halfTarget(side) {
    if (inRow.value) return into(side === 'left' ? props.node.id : nextId.value)
    return { kind: 'beside', id: props.node.id, side }
}

/** Narrow strips on the edges, above whatever a group holds, so a group itself can be dropped before or beside. */
const edgeZones = computed(() => {
    const zones = []
    if (!inRow.value) zones.push({ key: 'before', area: 'inset-x-0 -top-1.5 h-3', target: into(props.node.id) })
    if (isGroup(props.node)) {
        zones.push(
            { key: 'left', area: 'inset-y-0 -left-1.5 w-3', target: inRow.value ? into(props.node.id) : { kind: 'beside', id: props.node.id, side: 'left' } },
            { key: 'right', area: 'inset-y-0 -right-1.5 w-3', target: inRow.value ? into(nextId.value) : { kind: 'beside', id: props.node.id, side: 'right' } },
        )
    }
    return zones
})

/** Where the blue line shows what a drop here would do. */
const indicator = computed(() => {
    const target = editor.target
    if (!target || !props.parent) return null
    if (target.kind === 'beside' && target.id === props.node.id) return target.side === 'left' ? 'inset-y-0 -left-0.5 w-1' : 'inset-y-0 -right-0.5 w-1'
    if (target.kind !== 'into' || target.parentId !== props.parent.id) return null
    if (target.beforeId === props.node.id) return inRow.value ? 'inset-y-0 -left-0.5 w-1' : 'inset-x-0 -top-0.5 h-1'
    return null
})

function resize(event) {
    const slots = [...slotEl.value.parentElement.querySelectorAll(':scope > [data-layout-node]')]
    const rowWidth = slotEl.value.parentElement.clientWidth
    const startShares = slots.map(slot => slot.offsetWidth / rowWidth * 100)
    followPointer(event, dx => resizeShares(props.parent, props.index, startShares, dx / rowWidth * 100))
}
</script>
