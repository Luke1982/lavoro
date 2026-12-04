<template>
    <section :class="PANEL">
        <header class="flex items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-slate-100">
                <component :is="icon" class="size-4 text-lavoro-blue" />
                {{ title }}
            </h2>
            <div class="flex items-center gap-0.5">
                <button v-if="parent" type="button" :class="ACTION" title="De rij of kolom kiezen waar dit in staat" aria-label="Bovenliggende kiezen"
                    @click="editor.select(parent.id)">
                    <ArrowUpLeft class="size-4" />
                </button>
                <button v-if="canUngroup(editor.layout, node.id)" type="button" :class="ACTION" title="Opheffen: wat erin staat blijft staan"
                    aria-label="Opheffen" @click="editor.ungroup(node.id)">
                    <Ungroup class="size-4" />
                </button>
                <button v-if="parent" type="button" :class="ACTION" class="hover:!bg-red-50 hover:!text-red-600" title="Verwijderen"
                    aria-label="Verwijderen" @click="editor.remove(node.id)">
                    <Trash2 class="size-4" />
                </button>
            </div>
        </header>

        <div :class="SECTION">
            <h3 :class="HEADING">Uitlijning</h3>
            <div class="flex items-start gap-3">
                <AlignmentGrid :h="alignment.h" :v="alignment.v" :fixed-v="alignment.fixedV" :spread="alignment.spread"
                    :fill="alignment.fill" @update="alignment.set" />
                <div class="space-y-2 pt-0.5">
                    <p :class="HINT">{{ alignment.hint }}</p>
                    <label v-if="alignment.toggle" class="flex items-center gap-2 text-xs text-gray-700 dark:text-slate-300">
                        <input type="checkbox" :checked="alignment.toggle.on" class="rounded border-gray-300 text-lavoro-blue"
                            @change="event => alignment.toggle.set(event.target.checked)">
                        {{ alignment.toggle.label }}
                    </label>
                </div>
            </div>
        </div>

        <div v-if="isGroup(node)" :class="SECTION">
            <h3 :class="HEADING">Indeling</h3>
            <SegmentedToggle :model-value="node.direction" :options="DIRECTIONS" @update:model-value="setDirection" />
            <NumberStepper :label="node.direction === 'row' ? 'Kolommen' : 'Rijen'" :value="node.children.length"
                :can-less="canRemoveSlot(node)" :can-more="canAddSlot(editor.layout, node)"
                :less-blocked="node.direction === 'row' ? 'Alleen een lege laatste kolom gaat weg' : 'Alleen een lege laatste rij gaat weg'"
                more-blocked="Hier past er niet nog een in" @less="removeSlot(node)" @more="addSlot(editor.layout, node)" />
            <label :class="LABEL">
                <span class="flex justify-between">Tussenruimte <span class="text-gray-400">{{ node.gap }} px</span></span>
                <input type="range" min="0" max="48" :value="node.gap" class="w-full accent-lavoro-blue"
                    @input="event => editor.update(node, { gap: Number(event.target.value) })">
            </label>
            <ColorChoice label="Achtergrondkleur" :value="node.background" @update="background => editor.update(node, { background })" />
        </div>

        <div v-if="!parent" :class="SECTION">
            <h3 :class="HEADING">Tekst</h3>
            <div class="flex items-center gap-3">
                <input type="color" :value="node.color" :class="COLOR_INPUT" aria-label="Tekstkleur"
                    @input="event => editor.update(node, { color: event.target.value })">
                <select :value="node.font_size" :class="INPUT" aria-label="Tekstgrootte"
                    @change="event => editor.update(node, { font_size: Number(event.target.value) })">
                    <option v-for="size in FONT_SIZES" :key="size" :value="size">{{ px(size) }}</option>
                </select>
            </div>
        </div>

        <div v-if="hasContentSettings" :class="SECTION">
            <h3 :class="HEADING">Inhoud</h3>

            <label v-if="written || node.type === 'table'" :class="LABEL">
                Tekstgrootte
                <select :value="node.font_size ?? ''" :class="INPUT"
                    @change="event => editor.update(node, { font_size: event.target.value === '' ? null : Number(event.target.value) })">
                    <option value="">Zoals {{ SECTIONS_IN_A_SENTENCE[section] }}</option>
                    <option v-for="size in TEXT_SIZES" :key="size" :value="size">{{ px(size) }}</option>
                </select>
            </label>
            <ColorChoice v-if="written" label="Eigen tekstkleur" :value="node.color" fallback="#555555" @update="color => editor.update(node, { color })" />
            <label v-if="node.type === 'notice'" class="flex items-center gap-3 text-sm text-gray-700 dark:text-slate-300">
                <input type="color" :value="node.line_color" :class="COLOR_INPUT" @input="event => editor.update(node, { line_color: event.target.value })">
                Kleur van de rand
            </label>
            <template v-if="node.type === 'text'">
                <label :class="LABEL">
                    <span class="flex justify-between">Ruimte tussen de letters <span class="text-gray-400">{{ px(node.letter_spacing ?? 0) }}</span></span>
                    <input type="range" min="0" max="10" step="0.5" :value="node.letter_spacing ?? 0" class="w-full accent-lavoro-blue"
                        @input="event => editor.update(node, { letter_spacing: Number(event.target.value) || null })">
                </label>
            </template>

            <template v-if="node.type === 'table'">
                <NumberStepper label="Rijen" :value="node.rows.length" :can-less="canRemoveTableRow(node)"
                    :can-more="node.rows.length < LIMITS.tableRows.max" less-blocked="Alleen een lege laatste rij gaat weg"
                    @less="removeTableRow(node)" @more="addTableRow(node)" />
                <NumberStepper label="Kolommen" :value="node.widths.length" :can-less="canRemoveTableColumn(node)"
                    :can-more="node.widths.length < LIMITS.tableColumns.max" less-blocked="Alleen een lege laatste kolom gaat weg"
                    @less="removeTableColumn(node)" @more="addTableColumn(node)" />
                <div class="flex items-center gap-3 text-sm text-gray-700 dark:text-slate-300">
                    <input type="checkbox" :checked="node.lines" class="rounded border-gray-300 text-lavoro-blue" aria-label="Lijnen tonen"
                        @change="event => editor.update(node, { lines: event.target.checked })">
                    Lijnen
                    <input v-if="node.lines" type="color" :value="node.line_color" :class="COLOR_INPUT" aria-label="Kleur van de lijnen"
                        @input="event => editor.update(node, { line_color: event.target.value })">
                </div>
                <label :class="LABEL">
                    <span class="flex justify-between">Ruimte in de cellen <span class="text-gray-400">{{ node.cell_padding }} px</span></span>
                    <input type="range" min="0" max="20" :value="node.cell_padding" class="w-full accent-lavoro-blue"
                        @input="event => editor.update(node, { cell_padding: Number(event.target.value) })">
                </label>

                <div v-if="cell" :key="cell.cell.id" class="space-y-2.5 rounded-md bg-gray-50 p-2.5 ring-1 ring-gray-100 dark:bg-slate-800/60 dark:ring-slate-700">
                    <h4 class="text-xs font-semibold text-gray-700 dark:text-slate-200">Rij {{ cell.row + 1 }}, kolom {{ cell.column + 1 }}</h4>
                    <PlaceholderText :target="cell.cell" />
                    <ColorChoice label="Achtergrond van de cel" :value="cell.cell.background" @update="background => editor.update(cell.cell, { background })" />
                    <ColorChoice label="Achtergrond van de rij" :value="cell.rowData.background" @update="background => editor.update(cell.rowData, { background })" />
                    <label class="flex items-start gap-2 text-xs text-gray-700 dark:text-slate-300">
                        <input type="checkbox" :checked="cell.rowData.hide_empty" class="mt-0.5 rounded border-gray-300 text-lavoro-blue"
                            @change="event => editor.update(cell.rowData, { hide_empty: event.target.checked })">
                        Rij weglaten als alle plaatshouders erin leeg zijn
                    </label>
                </div>
                <p v-else :class="HINT">Klik op een cel om de tekst en de kleuren ervan te bewerken. De kolommen maak je breder of smaller door de scheiding te slepen.</p>
            </template>

            <p v-if="written" :class="HINT">
                Klik in de tekst om hem te bewerken. Kies <strong>Plaatshouder invoegen…</strong> of typ <code v-text="'{{'" /> voor
                bijvoorbeeld het telefoonnummer; in de mail of PDF staat dan het nummer zelf, ook als het later verandert.
            </p>

            <label v-if="node.type === 'logo' || node.type === 'image'" :class="LABEL">
                <span class="flex justify-between">Breedte <span class="text-gray-400">{{ node.width }} px</span></span>
                <input type="range" :min="LIMITS.width.min" :max="LIMITS.width.max" :value="node.width" class="w-full accent-lavoro-blue"
                    @input="event => editor.update(node, { width: Number(event.target.value) })">
            </label>

            <p v-if="node.type === 'logo'" :class="HINT">
                {{ editor.logoUrl ? 'Het logo' : 'Zonder logo staat hier de bedrijfsnaam. Een logo' }} stel je in bij
                <Link href="/companies" class="text-lavoro-blue hover:underline">Bedrijf</Link>.
            </p>

            <template v-if="node.type === 'image'">
                <button type="button" :class="SECONDARY" @click="editor.chooseImage(node)">
                    <ImageUp class="size-4" /> {{ node.image_id ? 'Andere afbeelding' : 'Afbeelding kiezen' }}
                </button>
                <label :class="LABEL">
                    Omschrijving
                    <input type="text" :value="node.alt" :class="INPUT" placeholder="Voor wie geen afbeeldingen ziet"
                        @input="event => editor.update(node, { alt: event.target.value })">
                </label>
                <label :class="LABEL">
                    Link
                    <input type="url" :value="node.link" :class="INPUT" placeholder="https://"
                        @input="event => editor.update(node, { link: event.target.value })">
                </label>
            </template>

            <label v-if="node.type === 'divider'" class="flex items-center gap-3 text-sm text-gray-700 dark:text-slate-300">
                <input type="color" :value="node.color" :class="COLOR_INPUT" @input="event => editor.update(node, { color: event.target.value })">
                Kleur van de lijn
            </label>

            <label v-if="node.type === 'spacer'" :class="LABEL">
                <span class="flex justify-between">Hoogte <span class="text-gray-400">{{ node.height }} px</span></span>
                <input type="range" :min="LIMITS.height.min" :max="LIMITS.height.max" :value="node.height" class="w-full accent-lavoro-blue"
                    @input="event => editor.update(node, { height: Number(event.target.value) })">
            </label>
        </div>

        <div :class="SECTION">
            <h3 :class="HEADING">Ruimte</h3>
            <label v-if="parent?.direction === 'row'" :class="LABEL">
                Breedte in de rij (%)
                <input type="number" :value="node.basis" :min="LIMITS.basis.min" :max="LIMITS.basis.max" :class="INPUT" placeholder="Automatisch"
                    @change="event => editor.update(node, { basis: event.target.value === '' ? null : Number(event.target.value) })">
            </label>
            <SpacingInput :padding="node.padding" :margin="parent ? node.margin : null" />
            <p :class="HINT">Of sleep de groene en oranje grepen in het ontwerp. Met Shift verander je alle kanten tegelijk, met Alt beide kanten.</p>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowUpLeft, Building2, Columns3, Image, ImageUp, Minus, MoveVertical, PanelTop, Rows3, Table, Trash2, TriangleAlert, Type, Ungroup } from '@lucide/vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import AlignmentGrid from '@/Components/Letterhead/AlignmentGrid.vue'
import SpacingInput from '@/Components/Letterhead/SpacingInput.vue'
import NumberStepper from '@/Components/Letterhead/NumberStepper.vue'
import PlaceholderText from '@/Components/Letterhead/PlaceholderText.vue'
import ColorChoice from '@/Components/Letterhead/ColorChoice.vue'
import { useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import {
    BLOCK_LABELS, GROUP_LABELS, LIMITS, SECTIONS, SECTIONS_IN_A_SENTENCE, addSlot, addTableColumn, addTableRow, canAddSlot, canRemoveSlot,
    canRemoveTableColumn, canRemoveTableRow, canUngroup, isGroup, removeSlot, removeTableColumn, removeTableRow,
} from '@/Utilities/letterhead'
import { COLOR_INPUT, HINT, INPUT, LABEL, PANEL, SECONDARY } from '@/Components/Letterhead/styles'

/** The settings of the selected element, beside the design. */
const props = defineProps({
    node: { type: Object, required: true },
    parent: { type: Object, default: null },
    section: { type: String, required: true },
})

const editor = useLetterheadEditor()

const FONT_SIZES = [8, 8.5, 9, 9.5, 10, 10.5, 11, 12, 13, 14, 15, 16, 18, 20]
const TEXT_SIZES = [8, 8.5, 9, 9.5, 10, 10.5, 11, 12, 13, 14, 16, 18, 20, 24, 28, 32]

/** Pixels the Dutch way: 9,5 px. */
const px = value => String(value).replace('.', ',') + ' px'
const DIRECTIONS = [{ value: 'row', label: 'Naast elkaar', icon: Columns3 }, { value: 'column', label: 'Onder elkaar', icon: Rows3 }]
const ICONS = { text: Type, logo: Building2, image: Image, divider: Minus, spacer: MoveVertical, table: Table, notice: TriangleAlert, row: Columns3, column: Rows3 }
const SECTION = 'space-y-2.5 border-t border-gray-100 pt-3 dark:border-slate-800'
const HEADING = 'text-xs font-semibold uppercase tracking-wide text-gray-400'
const ACTION = 'rounded-md p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-800 dark:hover:bg-slate-800 dark:hover:text-slate-100'

const TO_HORIZONTAL = { start: 'left', center: 'center', end: 'right' }
const TO_VERTICAL = { start: 'top', center: 'middle', end: 'bottom' }
const FROM_HORIZONTAL = { left: 'start', center: 'center', right: 'end' }
const FROM_VERTICAL = { top: 'start', middle: 'center', bottom: 'end' }

const title = computed(() => {
    if (!props.parent) return SECTIONS[props.section]
    return isGroup(props.node) ? GROUP_LABELS[props.node.direction] : BLOCK_LABELS[props.node.type]
})
const icon = computed(() => props.parent ? ICONS[isGroup(props.node) ? props.node.direction : props.node.type] : PanelTop)
const hasContentSettings = computed(() => !isGroup(props.node))
const written = computed(() => props.node.type === 'text' || props.node.type === 'notice')

/** The table cell picked on the design, with its row, while this table is the one selected. */
const cell = computed(() => {
    const active = editor.activeCell
    if (props.node.type !== 'table' || active?.tableId !== props.node.id) return null
    const rowData = props.node.rows[active.row]
    const found = rowData?.cells[active.column]
    return found ? { cell: found, rowData, row: active.row, column: active.column } : null
})

/**
 * The nine squares mean what the element can be aligned by. A block places
 * itself: left to right in its space, and top to bottom when it stands in a
 * row. A row places what it holds side by side, and can spread it out over its
 * width; a column places what it holds left to right, or fills its width.
 */
const alignment = computed(() => {
    const node = props.node
    if (!isGroup(node)) {
        const inRow = props.parent?.direction === 'row'
        return {
            h: FROM_HORIZONTAL[node.align ?? 'left'],
            v: node.valign ? FROM_VERTICAL[node.valign] : (props.parent?.align_items ?? 'start'),
            fixedV: !inRow,
            hint: inRow ? 'Waar het blok staat, ook in de hoogte van de rij.' : 'Waar het blok staat. In een rij kies je ook de hoogte.',
            set: ({ h, v }) => editor.update(node, { align: TO_HORIZONTAL[h], ...(inRow ? { valign: TO_VERTICAL[v] } : {}) }),
        }
    }
    if (node.direction === 'row') {
        const spread = node.justify === 'between'
        return {
            h: spread ? null : node.justify,
            v: node.align_items === 'stretch' ? 'start' : node.align_items,
            spread,
            hint: 'Waar wat erin staat naast elkaar komt.',
            set: ({ h, v }) => editor.update(node, { ...(spread ? {} : { justify: h }), align_items: v }),
            toggle: { label: 'Verdelen over de breedte', on: spread, set: on => editor.update(node, { justify: on ? 'between' : 'start' }) },
        }
    }
    const full = node.align_items === 'stretch'
    return {
        h: full ? null : node.align_items,
        v: null,
        fill: full,
        fixedV: true,
        hint: 'Waar wat erin staat onder elkaar komt.',
        set: ({ h }) => !full && editor.update(node, { align_items: h }),
        toggle: { label: 'Over de volle breedte', on: full, set: on => editor.update(node, { align_items: on ? 'stretch' : 'start' }) },
    }
})

/** Filling the width only exists in a column; a row turned from one starts at the top. */
function setDirection(direction) {
    const align_items = direction === 'row' && props.node.align_items === 'stretch' ? 'start' : props.node.align_items
    editor.update(props.node, { direction, align_items })
}
</script>
