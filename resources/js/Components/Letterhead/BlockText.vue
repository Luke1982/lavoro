<template>
    <div v-if="selected" class="text-left text-sm text-gray-900" @click.stop>
        <PlaceholderText :target="block" />
    </div>
    <div v-else class="letterhead-text" v-bind="$attrs" v-html="fillPlaceholders(block.html, editor.values)" />
</template>

<script setup>
import PlaceholderText from '@/Components/Letterhead/PlaceholderText.vue'
import { useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import { fillPlaceholders } from '@/Utilities/emailPlaceholders'

/**
 * The text of a text or warning block: as the mail or PDF prints it, or in
 * the editor while the block is selected. Its own style is for the printed
 * text only; the editor keeps its own size.
 */
defineOptions({ inheritAttrs: false })

defineProps({
    block: { type: Object, required: true },
    selected: { type: Boolean, default: false },
})

const editor = useLetterheadEditor()
</script>
