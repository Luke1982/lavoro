<template>
    <div class="relative flex min-h-8" :class="row ? 'flex-row items-stretch' : 'flex-col'"
        :style="{ justifyContent: row ? JUSTIFY[group.justify] : undefined }">
        <LayoutNode v-for="(child, index) in group.children" :key="child.id" :node="child" :parent="group"
            :index="index" :path="`${path}.children.${index}`" />

        <div v-if="!group.children.length" class="flex-1 rounded-md border-2 border-dashed px-3 py-4 text-center text-xs transition-colors"
            :class="active ? 'border-lavoro-blue bg-blue-50 text-lavoro-blue' : 'border-gray-300 text-gray-400'"
            @dragover="editor.over($event, end)" @dragleave="editor.leave(end)" @drop="editor.land($event, end)">
            Sleep hier een blok naartoe
        </div>
        <template v-else-if="editor.dragged">
            <div class="absolute z-10" :class="row ? 'inset-y-0 -right-1.5 w-3' : 'inset-x-0 -bottom-1.5 h-3'"
                @dragover="editor.over($event, end)" @dragleave="editor.leave(end)" @drop="editor.land($event, end)" />
            <div v-if="active" class="pointer-events-none absolute z-30 rounded-full bg-lavoro-blue"
                :class="row ? 'inset-y-0 -right-0.5 w-1' : 'inset-x-0 -bottom-0.5 h-1'" />
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useLetterheadEditor } from '@/Composables/useLetterheadEditor'
import LayoutNode from '@/Components/Letterhead/LayoutNode.vue'

/**
 * What a group holds, laid out with flexbox: side by side or stacked. The
 * space between the elements is theirs (see LayoutNode), as it is in the mail or PDF.
 */
const props = defineProps({
    group: { type: Object, required: true },
    path: { type: String, required: true },
})

const JUSTIFY = { start: 'flex-start', center: 'center', end: 'flex-end', between: 'space-between' }

const editor = useLetterheadEditor()
const row = computed(() => props.group.direction === 'row')
const end = computed(() => ({ kind: 'into', parentId: props.group.id, beforeId: null }))
const active = computed(() => editor.isTarget(end.value))
</script>
