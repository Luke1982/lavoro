<template>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
        <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Merk</label>
        <div class="sm:col-span-2">
            <TextChoicePicker :model-value="brand" :options="brands" placeholder="Kies of typ een merk…"
                :has-error="Boolean(errors.brand)" :error-message="errors.brand" @update:model-value="pickBrand" />
        </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
        <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Model</label>
        <div class="sm:col-span-2">
            <TextChoicePicker v-model="model" :options="models" placeholder="Kies of typ een model…"
                :has-error="Boolean(errors.model)" :error-message="errors.model" />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import TextChoicePicker from '@/Components/UI/TextChoicePicker.vue'
import { brandsOf, modelsOf } from '@/Utilities/vehicleCatalog'

/**
 * Merk en model van een voertuig in een formulier. Een ander merk kiezen maakt
 * het model leeg: een Crafter van Renault bestaat niet.
 */
const props = defineProps({
    catalog: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
})

const brand = defineModel('brand', { type: String, default: null })
const model = defineModel('model', { type: String, default: null })

const brands = computed(() => brandsOf(props.catalog))
const models = computed(() => modelsOf(props.catalog, brand.value))

function pickBrand(value) {
    if (value !== brand.value) model.value = null
    brand.value = value
}
</script>
