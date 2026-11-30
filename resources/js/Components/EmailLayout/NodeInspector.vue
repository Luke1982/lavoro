<template>
    <section :class="PANEL">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-slate-100">{{ title }}</h2>
            <div class="flex items-center gap-3 text-sm">
                <button v-if="parent" type="button" class="text-lavoro-blue hover:underline" @click="editor.select(parent.id)">Bovenliggende</button>
                <button v-if="canUngroup(editor.layout, node.id)" type="button" class="text-lavoro-blue hover:underline"
                    @click="editor.ungroup(node.id)">Opheffen</button>
                <button v-if="parent" type="button" class="text-red-600 hover:underline dark:text-red-400" @click="editor.remove(node.id)">Verwijderen</button>
            </div>
        </header>

        <template v-if="!parent">
            <div class="flex items-center gap-3 text-sm text-gray-700 dark:text-slate-300">
                <input type="color" :value="node.color" :class="COLOR_INPUT" aria-label="Tekstkleur"
                    @input="event => editor.update(node, { color: event.target.value })">
                Tekstkleur
            </div>
            <label :class="LABEL">
                Tekstgrootte
                <select :value="node.font_size" :class="INPUT" @change="event => editor.update(node, { font_size: Number(event.target.value) })">
                    <option v-for="size in FONT_SIZES" :key="size" :value="size">{{ size }} px</option>
                </select>
            </label>
        </template>

        <template v-if="isGroup(node)">
            <div :class="LABEL">
                Richting
                <SegmentedToggle :model-value="node.direction" :options="DIRECTIONS" @update:model-value="setDirection" />
            </div>
            <template v-if="node.direction === 'row'">
                <div :class="LABEL">
                    Horizontaal
                    <SegmentedToggle :model-value="node.justify" :options="ROW_JUSTIFY" @update:model-value="justify => editor.update(node, { justify })" />
                </div>
                <div :class="LABEL">
                    Verticaal
                    <SegmentedToggle :model-value="node.align_items" :options="ROW_ALIGN" @update:model-value="align_items => editor.update(node, { align_items })" />
                </div>
            </template>
            <div v-else :class="LABEL">
                Horizontaal
                <SegmentedToggle :model-value="node.align_items" :options="COLUMN_ALIGN" @update:model-value="align_items => editor.update(node, { align_items })" />
            </div>
            <label :class="LABEL">
                Tussenruimte (pixels)
                <input type="number" min="0" max="48" :value="node.gap" :class="INPUT" @change="event => editor.update(node, { gap: Number(event.target.value) })">
            </label>
            <div class="flex items-center gap-3 text-sm text-gray-700 dark:text-slate-300">
                <input type="checkbox" :checked="!!node.background" class="rounded border-gray-300 text-lavoro-blue"
                    aria-label="Achtergrondkleur" @change="event => editor.update(node, { background: event.target.checked ? '#f3f4f6' : null })">
                <input v-if="node.background" type="color" :value="node.background" :class="COLOR_INPUT" aria-label="Kleur van de achtergrond"
                    @input="event => editor.update(node, { background: event.target.value })">
                Achtergrondkleur
            </div>
        </template>

        <template v-else>
            <div v-if="'align' in node" :class="LABEL">
                Uitlijning
                <SegmentedToggle :model-value="node.align" :options="ALIGNMENTS" @update:model-value="align => editor.update(node, { align })" />
            </div>

            <p v-if="node.type === 'text'" :class="HINT">
                Kies <strong>Plaatshouder invoegen…</strong> of typ <code v-text="'{{'" /> voor bijvoorbeeld het telefoonnummer.
                In de mail staat dan het nummer zelf, ook als het later verandert.
            </p>

            <label v-if="node.type === 'logo' || node.type === 'image'" :class="LABEL">
                Breedte (pixels)
                <input type="number" :value="node.width" :min="LIMITS.width.min" :max="LIMITS.width.max" :class="INPUT"
                    @change="event => editor.update(node, { width: Number(event.target.value) })">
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
                Hoogte (pixels)
                <input type="number" :value="node.height" :min="LIMITS.height.min" :max="LIMITS.height.max" :class="INPUT"
                    @change="event => editor.update(node, { height: Number(event.target.value) })">
            </label>
        </template>

        <label v-if="parent?.direction === 'row'" :class="LABEL">
            Breedte in de rij (%)
            <input type="number" :value="node.basis" :min="LIMITS.basis.min" :max="LIMITS.basis.max" :class="INPUT" placeholder="Automatisch"
                @change="event => editor.update(node, { basis: event.target.value === '' ? null : Number(event.target.value) })">
        </label>

        <BoxInput v-if="parent" label="Marge" :box="node.margin" />
        <BoxInput label="Binnenruimte" :box="node.padding" />
    </section>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { AlignCenter, AlignLeft, AlignRight, ImageUp } from '@lucide/vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import BoxInput from '@/Components/EmailLayout/BoxInput.vue'
import { useEmailLayoutEditor } from '@/Composables/useEmailLayoutEditor'
import { BLOCK_LABELS, GROUP_LABELS, LIMITS, SECTIONS, canUngroup, isGroup } from '@/Utilities/emailLayout'
import { COLOR_INPUT, HINT, INPUT, LABEL, PANEL, SECONDARY } from '@/Components/EmailLayout/styles'

/** The settings of the selected element, beside the mail. */
const props = defineProps({
    node: { type: Object, required: true },
    parent: { type: Object, default: null },
    section: { type: String, required: true },
})

const editor = useEmailLayoutEditor()

const FONT_SIZES = [10, 11, 12, 13, 14, 15, 16, 18, 20]
const DIRECTIONS = [{ value: 'row', label: GROUP_LABELS.row }, { value: 'column', label: GROUP_LABELS.column }]
const ROW_JUSTIFY = [
    { value: 'start', label: 'Links' }, { value: 'center', label: 'Midden' },
    { value: 'end', label: 'Rechts' }, { value: 'between', label: 'Verdeeld' },
]
const ROW_ALIGN = [{ value: 'start', label: 'Boven' }, { value: 'center', label: 'Midden' }, { value: 'end', label: 'Onder' }]
const COLUMN_ALIGN = [
    { value: 'start', label: 'Links' }, { value: 'center', label: 'Midden' },
    { value: 'end', label: 'Rechts' }, { value: 'stretch', label: 'Vol' },
]
const ALIGNMENTS = [
    { value: 'left', label: 'Links', icon: AlignLeft },
    { value: 'center', label: 'Midden', icon: AlignCenter },
    { value: 'right', label: 'Rechts', icon: AlignRight },
]

const title = computed(() => {
    if (!props.parent) return SECTIONS[props.section]
    return isGroup(props.node) ? GROUP_LABELS[props.node.direction] : BLOCK_LABELS[props.node.type]
})

/** Stretching to the full width only exists in a column; a row turned from one starts at the top. */
function setDirection(direction) {
    const align_items = direction === 'row' && props.node.align_items === 'stretch' ? 'start' : props.node.align_items
    editor.update(props.node, { direction, align_items })
}
</script>
