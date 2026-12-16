<template>
    <BlockText v-if="block.type === 'text'" :block="block" :selected="selected" :style="textStyle" />

    <table v-else-if="block.type === 'notice'" class="w-full table-fixed border-collapse" :style="textStyle">
        <tbody>
            <tr>
                <td class="w-[12%] p-1.5 text-center align-middle text-[30px] leading-none" :style="noticeLine">&#9888;&#xFE0E;</td>
                <td class="px-1.5 py-1 align-middle" :style="noticeLine">
                    <BlockText :block="block" :selected="selected" />
                </td>
            </tr>
        </tbody>
    </table>

    <div v-else-if="block.type === 'table'" class="relative">
        <table class="w-full table-fixed border-collapse"
            :style="{ textAlign: block.align ?? 'left', fontSize: block.font_size ? block.font_size + 'px' : undefined }">
            <colgroup>
                <col v-for="(width, index) in block.widths" :key="index" :style="{ width: width + '%' }">
            </colgroup>
            <tbody>
                <tr v-for="(row, r) in block.rows" :key="row.id" :style="{ backgroundColor: row.background ?? undefined }"
                    :class="dropsOut(row) ? 'opacity-40' : ''" :title="dropsOut(row) ? 'Deze rij valt nu weg: alle plaatshouders erin zijn leeg' : undefined">
                    <td v-for="(cell, c) in row.cells" :key="cell.id" class="align-top" :style="cellStyle(cell)"
                        :class="isActive(r, c) ? 'outline outline-2 -outline-offset-2 outline-lavoro-blue' : 'hover:bg-blue-50/40'"
                        @click.stop="editor.activateCell(block.id, r, c)">
                        <div class="letterhead-text min-h-[1.2em]" v-html="fillPlaceholders(cell.html, editor.values)" />
                    </td>
                </tr>
            </tbody>
        </table>
        <template v-if="selected">
            <span v-for="(edge, index) in columnEdges" :key="index" title="Sleep om de kolommen breder of smaller te maken"
                class="group/col absolute inset-y-0 z-20 flex w-4 -translate-x-1/2 cursor-col-resize justify-center"
                :style="{ left: edge + '%' }" @click.stop @pointerdown.stop="resizeColumn($event, index)">
                <span class="w-0.5 rounded-full bg-lavoro-blue/30 group-hover/col:bg-lavoro-blue" />
            </span>
        </template>
    </div>

    <div v-else-if="block.type === 'logo' && !editor.logoUrl" class="text-xl font-bold">
        {{ editor.values.company_name }}
    </div>

    <div v-else-if="block.type === 'image' && !source" class="py-2">
        <button type="button" class="inline-flex items-center gap-1.5 rounded-md border border-dashed border-gray-300 px-3 py-2 text-sm text-gray-500 hover:border-lavoro-blue hover:text-lavoro-blue"
            @click.stop="editor.chooseImage(block)">
            <ImageUp class="size-4" /> Afbeelding kiezen
        </button>
    </div>

    <div v-else-if="block.type === 'logo' || block.type === 'image'" class="relative inline-block max-w-full align-top"
        :style="{ width: block.width + 'px' }">
        <img :src="source" :alt="block.alt ?? ''" draggable="false" class="block h-auto w-full">
        <span v-if="selected" title="Sleep om groter of kleiner te maken"
            class="absolute -bottom-1.5 size-3 rounded-sm border-2 border-white bg-lavoro-blue shadow"
            :class="block.align === 'right' ? '-left-1.5 cursor-nesw-resize' : '-right-1.5 cursor-nwse-resize'"
            @click.stop @pointerdown.stop="resizeWidth" />
    </div>

    <div v-else-if="block.type === 'divider'">
        <div class="border-t" :style="{ borderColor: block.color }" />
    </div>

    <div v-else-if="block.type === 'spacer'" class="relative" :style="{ height: block.height + 'px' }"
        :class="selected ? 'bg-blue-50/60' : ''">
        <span v-if="selected" title="Sleep om hoger of lager te maken"
            class="absolute -bottom-1.5 left-1/2 h-3 w-6 -translate-x-1/2 cursor-ns-resize rounded-sm border-2 border-white bg-lavoro-blue shadow"
            @click.stop @pointerdown.stop="resizeHeight" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { ImageUp } from '@lucide/vue'
import BlockText from '@/Components/Letterhead/BlockText.vue'
import { followPointer, useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import { LIMITS, clamp, resizeTableColumns } from '@/Utilities/letterhead'
import { fillPlaceholders, placeholdersIn } from '@/Utilities/emailPlaceholders'

/** A block as the mail or PDF will show it, with a handle to size it while it is selected. */
const props = defineProps({
    block: { type: Object, required: true },
    selected: { type: Boolean, default: false },
})

const editor = useLetterheadEditor()

const source = computed(() => props.block.type === 'logo'
    ? editor.logoUrl
    : editor.images[props.block.image_id]?.url)

/** A centred picture grows on both sides, one aligned right grows to the left. */
const GROWTH = { left: 1, center: 2, right: -1 }

function resizeWidth(event) {
    const start = props.block.width
    const growth = GROWTH[props.block.align ?? 'left']
    followPointer(event, dx => editor.update(props.block, { width: clamp(start + dx * growth, LIMITS.width) }))
}

function resizeHeight(event) {
    const start = props.block.height
    followPointer(event, (dx, dy) => editor.update(props.block, { height: clamp(start + dy, LIMITS.height) }))
}

/** The text's own size, colour and spacing, as the mail and the PDF draw them. */
const textStyle = computed(() => ({
    fontSize: props.block.font_size ? props.block.font_size + 'px' : undefined,
    color: props.block.color ?? undefined,
    letterSpacing: props.block.letter_spacing ? props.block.letter_spacing + 'px' : undefined,
}))

/** The frame around the sign and around the text, as the PDF draws it. */
const noticeLine = computed(() => ({ border: `1px solid ${props.block.line_color ?? '#b9c2cc'}` }))

const isActive = (row, column) => editor.activeCell?.tableId === props.block.id
    && editor.activeCell.row === row && editor.activeCell.column === column

/** A row set to drop out when empty, as it would with the data shown: the mail or PDF leaves it out. */
function dropsOut(row) {
    if (!row.hide_empty) return false
    const names = row.cells.flatMap(cell => placeholdersIn(cell.html))
    return names.length > 0 && names.every(name => !editor.values[name])
}

/** As the mail draws a cell: its padding, its own colour, lines or none. */
function cellStyle(cell) {
    return {
        padding: props.block.cell_padding + 'px',
        border: props.block.lines ? `1px solid ${props.block.line_color}` : '0',
        backgroundColor: cell.background ?? undefined,
    }
}

/** Where the borders between the columns are, in percent of the table's width. */
const columnEdges = computed(() => props.block.widths.slice(0, -1)
    .map((_, index) => props.block.widths.slice(0, index + 1).reduce((sum, width) => sum + width, 0)))

function resizeColumn(event, leftIndex) {
    const table = event.currentTarget.parentElement
    const startWidths = [...props.block.widths]
    followPointer(event, dx => resizeTableColumns(props.block, leftIndex, startWidths, dx / table.clientWidth * 100))
}
</script>

<style scoped>
.letterhead-text :deep(p) { margin: 0 0 4px 0; }
.letterhead-text :deep(ul) { list-style: disc; padding-left: 1.25em; }
.letterhead-text :deep(ol) { list-style: decimal; padding-left: 1.25em; }
.letterhead-text :deep(a) { color: inherit; text-decoration: underline; }
</style>
