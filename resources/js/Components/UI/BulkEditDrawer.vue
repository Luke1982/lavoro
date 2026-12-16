<template>
    <DrawerComponent v-model="open" :title="title" :subtitle="`${ids.length} ${noun} geselecteerd`">
        <div class="divide-y divide-gray-100 dark:divide-slate-800">
            <div class="px-4 sm:px-6 py-4 space-y-4">
                <p
                    class="text-sm text-gray-500 dark:text-slate-400 bg-gray-50 dark:bg-slate-900/40 rounded-md px-3 py-2 border-l-2 border-gray-200 dark:border-slate-600">
                    Vink de velden aan die je wilt aanpassen. Niet-aangevinkte velden worden niet gewijzigd.
                </p>
                <div :data-tour="searchTour">
                    <TextInput v-if="fields.length > SEARCH_FROM" v-model="query" :icon-left="MagnifyingGlassIcon"
                        placeholder="Zoek een veld" />
                    <DrawerFieldError :message="form.errors[idsKey]" />
                </div>
            </div>
            <div v-for="field in shownFields" :key="field.key" :data-bulk-field="field.key"
                class="flex items-start gap-3 px-4 sm:px-6 py-4">
                <AnimatedCheckbox v-model="checked[field.key]" class="mt-0.5 flex-shrink-0" />
                <div class="flex-1 min-w-0">
                    <div class="flex items-center flex-wrap gap-2 mb-2">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ field.label }}</span>
                        <span v-if="field.note"
                            class="text-xs text-amber-700 bg-amber-50 dark:text-amber-300 dark:bg-amber-900/30 rounded px-1.5 py-0.5">
                            {{ field.note }}
                        </span>
                    </div>
                    <ComboBox v-if="field.kind === 'choice'" v-model="values[field.key]" :options="field.options"
                        :placeholder="field.placeholder" :disabled="!checked[field.key]" />
                    <div v-else-if="field.kind === 'switch'" class="flex items-center gap-3">
                        <SwitchComponent v-model="values[field.key]" :disabled="!checked[field.key]" />
                        <span class="text-sm text-gray-700 dark:text-slate-300">{{ values[field.key] ? 'Ja' : 'Nee' }}</span>
                    </div>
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
 * Changes the records picked in a list together, behind the "Bewerken" button of
 * its SelectionBar. Each field has a tick; only ticked fields are sent, and a
 * ticked text field left empty empties it on every record. Past a handful of
 * fields a search narrows them, and a ticked field stays in view while it does,
 * so nothing changes that the person cannot see. The server's EditsFieldsInBulk
 * decides what may change; what it refuses shows under its field.
 *
 * A field is { key, label, kind, options?, placeholder?, note? }, kind one of
 * choice, switch, textarea, or an input type (text, date, number). `note` is a
 * warning next to the label, for a field that does not apply to every record.
 */
import { computed, reactive, ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { MagnifyingGlassIcon } from '@heroicons/vue/24/outline'
import AnimatedCheckbox from '@/Components/UI/AnimatedCheckbox.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerFieldError from '@/Components/UI/DrawerFieldError.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import TextInput from '@/Components/UI/TextInput.vue'

const open = defineModel('open', { type: Boolean, default: false })

const props = defineProps({
    title: { type: String, required: true },
    /** What is selected, in the plural: "werkbonnen". */
    noun: { type: String, required: true },
    ids: { type: Array, required: true },
    /** The field the server reads the selection from: "service_order_ids". */
    idsKey: { type: String, required: true },
    url: { type: String, required: true },
    fields: { type: Array, required: true },
    /** Shapes the ticked values into what the server reads, for fields that are not one column each. */
    transform: { type: Function, default: changes => changes },
    searchTour: { type: String, default: null },
})

const emit = defineEmits(['saved'])

const SEARCH_FROM = 5

const query = ref('')
const checked = reactive({})
const values = reactive({})
const form = useForm({})

const shownFields = computed(() => {
    const needle = query.value.trim().toLowerCase()

    return props.fields.filter(field => checked[field.key] || field.label.toLowerCase().includes(needle))
})

function emptyValue(field) {
    if (field.kind === 'choice') return null
    if (field.kind === 'switch') return true

    return ''
}

watch(open, isOpen => {
    if (!isOpen) return

    props.fields.forEach(field => {
        checked[field.key] = false
        values[field.key] = emptyValue(field)
    })
    query.value = ''
    form.clearErrors()
})

function save() {
    const ticked = props.fields.filter(field => checked[field.key])
    const changes = Object.fromEntries(ticked.map(field => [field.key, values[field.key]]))

    form.transform(() => ({ [props.idsKey]: props.ids, ...props.transform(changes) })).post(props.url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            open.value = false
            emit('saved')
        },
    })
}
</script>
