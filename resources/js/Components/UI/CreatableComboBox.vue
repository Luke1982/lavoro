<template>
    <ComboBox v-bind="$attrs" v-model="selected" :create-label="canCreate ? createLabel : ''" @create="startCreating" />
    <component :is="modal" v-if="canCreate" v-model:open="creating" v-bind="modalProps" :typed="typed"
        @created="select" />
</template>

<script setup>
import { ref } from 'vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import { hasPermission } from '@/Utilities/Utilities'

/**
 * A ComboBox, taking everything a ComboBox takes, that can also make the record
 * it does not have. Whoever holds `permission` types the missing record and
 * picks the last row; `modal` opens with what was typed (its `typed` prop) and
 * emits `created` with the option it made. That option goes to the parent,
 * which owns the list, and is selected. `modalProps` carries what the form
 * needs besides the text, such as the customer a new location belongs to.
 */
defineOptions({ inheritAttrs: false })

const selected = defineModel({ type: [Number, String], default: null })

const props = defineProps({
    createLabel: { type: String, required: true },
    permission: { type: String, required: true },
    modal: { type: Object, required: true },
    modalProps: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['created'])

const canCreate = hasPermission(props.permission)
const creating = ref(false)
const typed = ref('')

function startCreating(text) {
    typed.value = text
    creating.value = true
}

function select(option) {
    emit('created', option)
    selected.value = option.id
}

/**
 * For a rondleiding: opens the form as if `text` had been typed and "Nieuw …"
 * picked, and says how to close it again.
 */
function create(text) {
    if (!canCreate || creating.value) return null
    startCreating(text)

    return () => { creating.value = false }
}

defineExpose({ create })
</script>
