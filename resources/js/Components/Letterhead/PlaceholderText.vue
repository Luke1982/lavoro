<template>
    <TipTapEditor :model-value="draft" :placeholders="editor.placeholders" compact @update:model-value="write" />
</template>

<script setup>
import { ref } from 'vue'
import TipTapEditor from '@/Components/UI/TipTapEditor.vue'
import { useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import { chipPlaceholders } from '@/Utilities/emailPlaceholders'

/**
 * The text of a block or a table cell in the editor, its placeholders shown as
 * pills again. The editor gets its own copy, so opening a text to look at it
 * changes nothing; only typing writes back.
 */
const props = defineProps({
    target: { type: Object, required: true },
})

const editor = useLetterheadEditor()
const draft = ref(chipPlaceholders(props.target.html))

function write(html) {
    draft.value = html
    editor.update(props.target, { html })
}
</script>
