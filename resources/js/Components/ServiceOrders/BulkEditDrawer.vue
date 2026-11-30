<template>
    <DrawerComponent v-model="open" title="Werkbonnen bewerken"
        :subtitle="`${serviceOrderIds.length} werkbonnen geselecteerd`">
        <div class="divide-y divide-gray-100 dark:divide-slate-800">
            <div class="px-4 sm:px-6 py-4 space-y-4">
                <p
                    class="text-sm text-gray-500 dark:text-slate-400 bg-gray-50 dark:bg-slate-900/40 rounded-md px-3 py-2 border-l-2 border-gray-200 dark:border-slate-600">
                    Vink de velden aan die je wilt aanpassen. Niet-aangevinkte velden worden niet gewijzigd.
                </p>
                <div data-tour="serviceorders.bulk.search">
                    <TextInput v-model="query" :icon-left="MagnifyingGlassIcon" placeholder="Zoek een veld" />
                    <DrawerFieldError :message="form.errors.service_order_ids" />
                </div>
            </div>
            <div v-for="field in shownFields" :key="field.key" :data-bulk-field="field.key"
                class="flex items-start gap-3 px-4 sm:px-6 py-4">
                <AnimatedCheckbox v-model="checked[field.key]" class="mt-0.5 flex-shrink-0" />
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white mb-2">{{ field.label }}</p>
                    <ComboBox v-if="field.kind === 'choice'" v-model="values[field.key]" :options="field.options"
                        :placeholder="field.placeholder" :disabled="!checked[field.key]" />
                    <textarea v-else-if="field.kind === 'textarea'" v-model="values[field.key]" rows="3"
                        :placeholder="field.placeholder" :disabled="!checked[field.key]"
                        class="block w-full rounded-md border-0 ring-1 ring-inset ring-gray-300 dark:ring-slate-600 dark:bg-slate-900 placeholder:text-gray-400 dark:placeholder:text-gray-600 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:text-sm p-2 disabled:bg-gray-50 disabled:text-gray-400 dark:disabled:bg-slate-800 disabled:cursor-not-allowed" />
                    <TextInput v-else v-model="values[field.key]" :type="field.kind" :placeholder="field.placeholder"
                        :disabled="!checked[field.key]" />
                    <DrawerFieldError :message="form.errors[field.key]" />
                </div>
            </div>
            <p v-if="!shownFields.length" class="px-4 sm:px-6 py-4 text-sm text-gray-500 dark:text-slate-400">
                Geen veld gevonden voor ‘{{ query }}’.
            </p>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button" @click="open = false"
                    class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                    Annuleren
                </button>
                <button type="button" @click="save" :disabled="form.processing"
                    class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-50">
                    Opslaan
                </button>
            </div>
        </template>
    </DrawerComponent>
</template>

<script setup>
/**
 * Changes the werkbonnen picked in the list together. Only ticked fields are
 * sent; a ticked text field left empty empties it on every werkbon. A ticked
 * field stays in view while the search hides the others, so nothing changes
 * that the person cannot see.
 */
import { computed, reactive, ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { MagnifyingGlassIcon } from '@heroicons/vue/24/outline'
import AnimatedCheckbox from '@/Components/UI/AnimatedCheckbox.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerFieldError from '@/Components/UI/DrawerFieldError.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import { hasPermission } from '@/Utilities/Utilities'

const open = defineModel('open', { type: Boolean, default: false })

const props = defineProps({
    serviceOrderIds: { type: Array, required: true },
    stages: { type: Array, required: true },
    types: { type: Array, required: true },
})

const emit = defineEmits(['saved'])

const EMPTIES = 'Leeg laten maakt het veld leeg'

const fields = computed(() => [
    { key: 'service_order_stage_id', label: 'Fase', kind: 'choice', options: props.stages, placeholder: 'Selecteer fase' },
    { key: 'external_invoice_no', label: 'Extern factuurnummer', kind: 'text', placeholder: EMPTIES },
    { key: 'external_purchaseorder_no', label: 'Externe referentie', kind: 'text', placeholder: EMPTIES },
    { key: 'order_date', label: 'Datum opdracht', kind: 'date' },
    hasPermission('serviceorder.change_type')
        && { key: 'type', label: 'Type', kind: 'choice', options: props.types, placeholder: 'Selecteer type' },
    hasPermission('serviceorder.see_financials')
        && { key: 'financial_comments', label: 'Financieel commentaar', kind: 'textarea', placeholder: EMPTIES },
].filter(Boolean))

const query = ref('')
const checked = reactive({})
const values = reactive({})
const form = useForm({})

const shownFields = computed(() => {
    const needle = query.value.trim().toLowerCase()

    return fields.value.filter(field => checked[field.key] || field.label.toLowerCase().includes(needle))
})

watch(open, isOpen => {
    if (!isOpen) return

    fields.value.forEach(field => {
        checked[field.key] = false
        values[field.key] = field.kind === 'choice' ? null : ''
    })
    query.value = ''
    form.clearErrors()
})

function save() {
    const ticked = fields.value.filter(field => checked[field.key])

    form.transform(() => ({
        service_order_ids: props.serviceOrderIds,
        ...Object.fromEntries(ticked.map(field => [field.key, values[field.key]])),
    })).post('/serviceorders/bulk-update', {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            open.value = false
            emit('saved')
        },
    })
}
</script>
