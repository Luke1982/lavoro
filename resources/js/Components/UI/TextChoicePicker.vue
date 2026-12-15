<template>
    <ComboBox v-bind="$attrs" :model-value="modelValue" :options="choices" :initial-id="modelValue"
        :create-label="createLabel" @update:model-value="(value) => emit('update:modelValue', value)"
        @create="useTyped" />
</template>

<script setup>
import { computed, ref } from 'vue'
import ComboBox from '@/Components/UI/ComboBox.vue'

/**
 * Een keuzelijst van woorden in plaats van records: gekozen wordt de tekst zelf.
 * Staat wat je zoekt er niet in, dan neem je over wat je typte. Voor velden die
 * als tekst bewaard worden, zoals het merk en model van een voertuig.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
    modelValue: { type: String, default: null },
    options: { type: Array, default: () => [] },
    createLabel: { type: String, default: 'Gebruik' },
})

const emit = defineEmits(['update:modelValue'])

const typed = ref([])

const choices = computed(() => [...new Set([
    ...(props.modelValue ? [props.modelValue] : []),
    ...props.options,
    ...typed.value,
])].map(value => ({ id: value, name: value })))

function useTyped(text) {
    const value = text.trim()
    if (!value) return
    typed.value.push(value)
    emit('update:modelValue', value)
}
</script>
