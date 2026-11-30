<template>
    <CreatableComboBox v-if="customerId" placeholder="Kies een locatie" create-label="Nieuwe locatie"
        permission="location.create" :modal="LocationCreateModal" :modal-props="{ customerId }"
        @created="emit('created', $event)" />
    <ComboBox v-else placeholder="Kies een locatie" />
</template>

<script setup>
import ComboBox from '@/Components/UI/ComboBox.vue'
import CreatableComboBox from '@/Components/UI/CreatableComboBox.vue'
import LocationCreateModal from '@/Components/Locations/LocationCreateModal.vue'

/**
 * The picker for a location of the customer a form is about. A location that
 * is not there yet is made on that customer from what was typed, picked, and
 * handed to the parent through `created` to take into its list. Without a
 * customer there is nothing to make it on, so it is only a picker.
 */
defineProps({
    customerId: { type: [Number, String], default: null },
})

const emit = defineEmits(['created'])
</script>
