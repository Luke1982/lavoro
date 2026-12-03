<template>
    <DrawerComponent v-model="open" title="Nieuw keurpunt"
        subtitle="Wat de monteur bij elke machine van deze producttypes controleert.">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <DrawerField label="Producttypes" tall>
                <ComboBox v-model="form.product_type_ids" :options="productTypes" multiple
                    :initial-ids="form.product_type_ids" placeholder="Kies een of meer producttypes"
                    @update:model-value="dropGroupThatNoLongerFits" />
                <DrawerFieldError :message="form.errors.product_type_ids || form.errors['product_type_ids.0']" />
            </DrawerField>
            <DrawerField label="Groep">
                <ComboBox :key="`group-${form.product_type_ids.join(',')}`" v-model="form.service_check_group_id"
                    :options="groupOptions" :initial-id="form.service_check_group_id" placeholder="Geen groep" />
                <DrawerFieldError :message="form.errors.service_check_group_id" />
            </DrawerField>
            <DrawerField label="Type">
                <ComboBox v-model="form.type" :options="typeOptions" :initial-id="form.type"
                    placeholder="Kies wat de monteur invult" />
                <DrawerFieldError :message="form.errors.type" />
            </DrawerField>
            <DrawerField label="Naam">
                <TextInput v-model="form.name" placeholder="bijv. ‘Zuigdruk (bar)’"
                    :has-error="Boolean(form.errors.name)" :error-message="form.errors.name" />
            </DrawerField>
            <div class="grid transition-[grid-template-rows,opacity] duration-300 ease-out motion-reduce:transition-none"
                :class="isNumber ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'" :inert="!isNumber">
                <div class="min-h-0 overflow-hidden">
                    <DrawerField label="Nominale waarde">
                        <div class="flex items-start gap-2">
                            <TextInput v-model="form.nominal" placeholder="bijv. 1000" class="flex-grow"
                                :has-error="Boolean(form.errors.nominal)" :error-message="form.errors.nominal" />
                            <div class="w-32 shrink-0">
                                <ComboBox :key="`unit-${opened}`" v-model="form.measurement_unit_id" :options="units"
                                    :initial-id="form.measurement_unit_id" placeholder="eenheid"
                                    empty-message="Nog geen eenheden. Maak ze aan onder Keurpunten → Eenheden."
                                    :has-error="Boolean(form.errors.measurement_unit_id)"
                                    :error-message="form.errors.measurement_unit_id" />
                            </div>
                        </div>
                    </DrawerField>
                </div>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button" @click="open = false"
                    class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                    Annuleren
                </button>
                <button type="button" @click="submit" :disabled="form.processing"
                    class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-60 disabled:cursor-not-allowed">
                    Opslaan
                </button>
            </div>
        </template>
    </DrawerComponent>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerField from '@/Components/UI/DrawerField.vue'
import DrawerFieldError from '@/Components/UI/DrawerFieldError.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import { groupFits } from '@/Components/ServiceChecks/groupFits.js'

const open = defineModel({ type: Boolean, default: false })

const props = defineProps({
    productTypes: { type: Array, required: true },
    units: { type: Array, default: () => [] },
    groups: { type: Array, required: true },
    typeOptions: { type: Array, required: true },
    /** The product type the overview is filtered on, which a new keurpunt starts with. */
    productTypeId: { type: Number, default: null },
})

const form = useForm({
    product_type_ids: [],
    service_check_group_id: null,
    type: null,
    name: '',
    nominal: '',
    measurement_unit_id: null,
})

const opened = ref(0)

const isNumber = computed(() => form.type === 'number')

const groupOptions = computed(() =>
    props.groups
        .filter((group) => groupFits(group, form.product_type_ids))
        .map((group) => ({ id: group.id, name: group.name }))
)

const dropGroupThatNoLongerFits = () => {
    if (!groupOptions.value.some((group) => group.id === form.service_check_group_id)) {
        form.service_check_group_id = null
    }
}

watch(open, (is_open) => {
    if (!is_open) return
    form.reset()
    form.clearErrors()
    form.product_type_ids = props.productTypeId ? [props.productTypeId] : []
    form.type = props.typeOptions[0]?.id ?? null
    opened.value++
})

const submit = () => {
    form
        .transform((data) => ({
            ...data,
            nominal: data.type === 'number' ? data.nominal : null,
            measurement_unit_id: data.type === 'number' ? data.measurement_unit_id : null,
        }))
        .post('/servicechecks', {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false
            },
        })
}
</script>
