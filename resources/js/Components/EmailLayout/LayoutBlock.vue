<template>
    <template v-if="block.type === 'text'">
        <div v-if="selected" class="text-left text-sm text-gray-900" @click.stop>
            <TipTapEditor :model-value="draft" :placeholders="editor.placeholders" compact @update:model-value="write" />
        </div>
        <div v-else class="email-layout-text" v-html="fillPlaceholders(block.html, editor.values)" />
    </template>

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
import { computed, ref, watch } from 'vue'
import { ImageUp } from '@lucide/vue'
import TipTapEditor from '@/Components/UI/TipTapEditor.vue'
import { followPointer, useEmailLayoutEditor } from '@/Composables/useEmailLayoutEditor'
import { LIMITS, clamp } from '@/Utilities/emailLayout'
import { chipPlaceholders, fillPlaceholders } from '@/Utilities/emailPlaceholders'

/** A block as the mail will show it, with a handle to size it while it is selected. */
const props = defineProps({
    block: { type: Object, required: true },
    selected: { type: Boolean, default: false },
})

const editor = useEmailLayoutEditor()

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

/**
 * The text as the editor takes it, its tokens shown as grey blocks again. Kept
 * apart from the block, so opening a text to look at it changes nothing.
 */
const draft = ref('')

watch(() => props.selected, selected => {
    if (selected && props.block.type === 'text') draft.value = chipPlaceholders(props.block.html)
}, { immediate: true })

function write(html) {
    draft.value = html
    editor.update(props.block, { html })
}
</script>

<style scoped>
.email-layout-text :deep(p) { margin: 0 0 4px 0; }
.email-layout-text :deep(ul) { list-style: disc; padding-left: 1.25em; }
.email-layout-text :deep(ol) { list-style: decimal; padding-left: 1.25em; }
.email-layout-text :deep(a) { color: inherit; text-decoration: underline; }
</style>
