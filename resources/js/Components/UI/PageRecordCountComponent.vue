<template>
    <PageSizeSelect :model-value="perPage" :total="total" :label="label" :page="page"
        @update:model-value="size => visit({ perPage: size })" />
</template>

<script setup>
import { computed } from 'vue'
import PageSizeSelect from '@/Components/UI/PageSizeSelect.vue'
import { useQueryParams } from '@/Composables/useQueryParams'

/** The page size of a list paged on the server; which page it is on comes from the address, as the server read it. */
defineProps({
    total: { type: Number, required: true },
    perPage: { type: Number, default: 20 },
    label: { type: String, default: 'records' },
})

const { params, visit } = useQueryParams()

const page = computed(() => Math.max(1, parseInt(params.value.page, 10) || 1))
</script>
