<template>
    <div class="flex flex-wrap gap-1.5">
        <button v-for="column in shown" :key="column.field" type="button" :aria-pressed="isChosen(column.field)"
            :disabled="!isChosen(column.field) && modelValue.length >= max"
            class="disabled:opacity-40" :class="isChosen(column.field) ? CHIP_ON : CHIP_OFF"
            @click="toggle(column.field)">
            {{ column.label }}
        </button>
        <button v-if="expanded || hiddenCount > 0" type="button" :aria-expanded="expanded"
            class="px-1 text-xs font-medium text-lavoro-blue hover:underline dark:text-blue-400"
            @click="expanded = !expanded">
            {{ expanded ? 'Minder' : '+ ' + hiddenCount + (hiddenCount === 1 ? ' kolom' : ' kolommen') }}
        </button>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { CHIP_OFF, CHIP_ON } from '@/Components/Assistant/assistantStyles.js'

/**
 * The columns of one table on an assistant spreadsheet card: the ticked ones in
 * the order the file will have them, then the proposed ones taken off, so they
 * can be put back, then the rest when opened.
 */
const props = defineProps({
    modelValue: { type: Array, required: true },
    proposed: { type: Array, default: () => [] },
    offered: { type: Array, default: () => [] },
    max: { type: Number, default: 30 },
})

const emit = defineEmits(['update:modelValue'])

const expanded = ref(false)

const isChosen = (field) => props.modelValue.includes(field)

const shown = computed(() => {
    const every = [...props.proposed, ...props.offered]
    const ticked = props.modelValue.map((field) => every.find((column) => column.field === field)).filter(Boolean)
    const unticked = (columns) => columns.filter((column) => !isChosen(column.field))

    return [...ticked, ...unticked(props.proposed), ...(expanded.value ? unticked(props.offered) : [])]
})

const hiddenCount = computed(() => props.offered.filter((column) => !isChosen(column.field)).length)

function toggle(field) {
    emit('update:modelValue', isChosen(field)
        ? props.modelValue.filter((chosen) => chosen !== field)
        : [...props.modelValue, field])
}
</script>
