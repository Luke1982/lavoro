<template>
    <QuickCreateModal v-model:open="open" title="Nieuwe locatie" submit-label="Locatie aanmaken" url="/locations"
        :form="form" :error="form.errors.customer_id" @created="emit('created', $event)">
        <LocationFormFields :form="form" />
    </QuickCreateModal>
</template>

<script setup>
import { watch } from 'vue'
import QuickCreateModal from '@/Components/UI/QuickCreateModal.vue'
import LocationFormFields from '@/Components/Locations/LocationFormFields.vue'
import { useLocationForm } from '@/Composables/useLocationForm'

/**
 * Makes a location of the customer the form is already about, starting from
 * what was typed in the location picker as its title.
 */
const open = defineModel('open', { type: Boolean, default: false })

const props = defineProps({
    /** What was typed in the picker, taken as the title. */
    typed: { type: String, default: '' },
    customerId: { type: [Number, String], default: null },
})

const emit = defineEmits(['created'])

const form = useLocationForm()

watch(open, (isOpen) => {
    if (!isOpen) return

    form.reset()
    form.clearErrors()
    form.customer_id = props.customerId
    form.title = props.typed
})
</script>
