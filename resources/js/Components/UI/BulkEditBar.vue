<template>
    <SelectionBar :count="ids.length" :noun="noun" @clear="selection.clear">
        <slot />
        <button v-if="fields.length" type="button" :data-tour="tour" @click="open = true"
            class="bg-lavoro-blue text-white font-bold text-sm px-5 py-2 rounded-md hover:opacity-90">
            Bewerken
        </button>
    </SelectionBar>

    <BulkEditDrawer v-model:open="open" :title="title" :noun="noun" :ids="ids" :ids-key="idsKey" :url="url"
        :fields="fields" :transform="transform" :search-tour="searchTour" @saved="selection.clear" />
</template>

<script setup>
import { computed } from 'vue'
import BulkEditDrawer from '@/Components/UI/BulkEditDrawer.vue'
import SelectionBar from '@/Components/UI/SelectionBar.vue'

/**
 * What a list shows while rows are ticked: the bar along the bottom with
 * "Bewerken", and the drawer it opens to change those rows together. Other
 * actions on the same rows go in the slot, before "Bewerken". Without a field
 * this person may change there is no "Bewerken". A saved change, like
 * "Deselecteer alles", empties the selection.
 */
const open = defineModel('open', { type: Boolean, default: false })

const props = defineProps({
    /** A usePageSelection. */
    selection: { type: Object, required: true },
    title: { type: String, required: true },
    /** What is selected, in the plural: "werkbonnen". */
    noun: { type: String, required: true },
    idsKey: { type: String, required: true },
    url: { type: String, required: true },
    /** As BulkEditDrawer takes them. */
    fields: { type: Array, required: true },
    /** As BulkEditDrawer takes it; left out, the drawer sends the fields as they are. */
    transform: Function,
    tour: { type: String, default: null },
    searchTour: { type: String, default: null },
})

const ids = computed(() => props.selection.selectedIds.value)
</script>
