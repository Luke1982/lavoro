<template>
    <BoxComponent>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 flex-1">
                <EditableTextField type="input" :decoration="false" :model-value="faultSet.name" :readonly="!canUpdate"
                    :error="errors.name || ''" @update="name => save({ name })">
                    <template #display>
                        <span class="text-lg font-bold text-gray-900 decoration-slate-300 decoration-dotted underline-offset-4 hover:underline dark:text-slate-100">{{ faultSet.name }}</span>
                    </template>
                </EditableTextField>
                <EditableTextField type="combobox" multiple :decoration="false" :options="options"
                    :model-value="faultSet.product_type_ids" :readonly="!canUpdate"
                    :error="errors.product_type_ids || errors['product_type_ids.0'] || ''"
                    @update="ids => save({ product_type_ids: ids })">
                    <template #display>
                        <span v-auto-animate data-tour="faults.types" class="flex flex-wrap gap-1.5">
                            <span v-for="type in chosen" :key="type.id" v-tooltip="type.name"
                                class="rounded-full bg-lavoro-lightblue px-2.5 py-0.5 text-xs font-medium text-lavoro-blue dark:bg-blue-900/30 dark:text-blue-300">
                                {{ productTypeLeaf(type.name) }}
                            </span>
                        </span>
                    </template>
                </EditableTextField>
            </div>
            <button v-if="canDelete" type="button"
                class="self-start rounded-md px-3 py-2 text-sm font-semibold text-red-700 ring-1 ring-inset ring-red-200 transition-colors hover:bg-red-50 dark:text-red-300 dark:ring-red-800 dark:hover:bg-red-900/30"
                @click="emit('remove')">
                Set verwijderen
            </button>
        </div>
    </BoxComponent>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import BoxComponent from '@/Components/BoxComponent.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import { productTypeLeaf } from '@/Utilities/Utilities'

/**
 * A fault set's name and product types, changed where they stand. Only
 * product types in no other set can join: a product type has one set. Removing
 * the set is the page's to do, as it guards the canvas.
 */
const props = defineProps({
    /** { id, name, product_type_ids } */
    faultSet: { type: Object, required: true },
    /** Every product type, with the set it is in: [{ id, name, fault_set: { id, name } | null }] */
    productTypes: { type: Array, required: true },
    canUpdate: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
})

const emit = defineEmits(['remove'])

const options = computed(() => props.productTypes.filter(type => !type.fault_set || type.fault_set.id === props.faultSet.id))
const chosen = computed(() => props.productTypes.filter(type => props.faultSet.product_type_ids.includes(type.id)))

const errors = ref({})

function save(changes) {
    router.put(`/faultsets/${props.faultSet.id}`, {
        name: props.faultSet.name,
        product_type_ids: props.faultSet.product_type_ids,
        ...changes,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => { errors.value = {} },
        onError: next => { errors.value = next },
    })
}
</script>
