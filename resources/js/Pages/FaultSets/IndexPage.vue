<template>
    <IndexHeaderComponent title="Maximale afwijkingen" subtitle="Hoe ver een meting van de nominale waarde mag liggen, per set producttypes of producten"
        :icon="Workflow" :show-search="false" add-label="Nieuwe set" :can-add="canCreate" @add="openCreate()" />

    <div v-auto-animate class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Link v-for="set in faultSets" :key="set.id" :href="`/faultsets/${set.id}`"
            class="group flex flex-col gap-3 rounded-lavoro-sm border-lavoro-box bg-white p-5 shadow-lavoro-box transition-[box-shadow,transform] duration-200 hover:-translate-y-0.5 hover:shadow-lg motion-reduce:transition-none motion-reduce:hover:translate-y-0 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-[15px] font-bold text-gray-900 group-hover:text-lavoro-blue dark:text-slate-100">{{ set.name }}</h2>
                <ChevronRightIcon class="size-5 shrink-0 text-slate-300 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-lavoro-blue" />
            </div>
            <div class="flex flex-wrap gap-1.5">
                <span v-for="type in set.product_types" :key="type.id"
                    class="rounded-full bg-lavoro-lightblue px-2.5 py-0.5 text-xs font-medium text-lavoro-blue dark:bg-blue-900/30 dark:text-blue-300">
                    {{ type.name }}
                </span>
                <span v-for="product in set.products" :key="'p' + product.id"
                    class="rounded-full px-2.5 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-300 dark:text-slate-200 dark:ring-slate-600">
                    {{ product.name }}
                </span>
            </div>
            <p class="mt-auto text-xs text-slate-600 dark:text-slate-400">{{ summary(set) }}</p>
        </Link>

        <BoxComponent v-if="!faultSets.length" key="empty" padding="p-10" extra-classes="sm:col-span-2 xl:col-span-3">
            <div class="text-center text-slate-500 dark:text-slate-400">
                <Workflow class="mx-auto mb-3 size-10 text-slate-300 dark:text-slate-600" />
                <p class="text-sm">Nog geen sets. Een set geldt voor een of meer producttypes of losse producten, en hun keurpunten met een getal.</p>
            </div>
        </BoxComponent>
    </div>

    <DrawerComponent v-model="createOpen" title="Nieuwe set"
        subtitle="Voor welke producttypes of losse producten deze maximale afwijkingen gelden. Elk zit in één set; de set van een product gaat voor die van zijn producttype.">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <DrawerField label="Naam">
                <TextInput v-model="form.name" placeholder="bijv. ‘Persen’"
                    :has-error="Boolean(form.errors.name)" :error-message="form.errors.name" />
            </DrawerField>
            <DrawerField label="Producttypes" tall>
                <ComboBox :key="opened" v-model="form.product_type_ids" :options="freeProductTypes" multiple
                    :initial-ids="form.product_type_ids" placeholder="Kies een of meer producttypes" />
                <p v-if="takenCount" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                    {{ takenCount === 1 ? '1 producttype zit al in een set en staat er niet tussen.' : `${takenCount} producttypes zitten al in een set en staan er niet tussen.` }}
                </p>
                <DrawerFieldError :message="form.errors.product_type_ids || form.errors['product_type_ids.0']" />
            </DrawerField>
            <DrawerField label="Losse producten" tall>
                <ComboBox :key="opened" v-model="form.product_ids" :options="productOptions" multiple
                    has-external-searching :searching="productSearching" placeholder="Zoek op merk of model…"
                    @change="searchProducts" />
                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                    Voor deze producten gaat de set voor die van hun producttype.
                </p>
                <DrawerFieldError :message="form.errors.product_ids || form.errors['product_ids.0']" />
            </DrawerField>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button"
                    class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                    @click="createOpen = false">
                    Annuleren
                </button>
                <button type="button" :disabled="form.processing"
                    class="rounded-md bg-lavoro-blue px-4 py-2 text-sm font-medium text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    @click="submit">
                    Aanmaken
                </button>
            </div>
        </template>
    </DrawerComponent>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import { ChevronRightIcon } from '@heroicons/vue/20/solid'
import { Workflow } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerField from '@/Components/UI/DrawerField.vue'
import DrawerFieldError from '@/Components/UI/DrawerFieldError.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import { useMultiComboSearch } from '@/Composables/useComboSearch'
import { productTypeLeaf } from '@/Utilities/Utilities'

/**
 * The fault sets: each holds the maximum faults of the numeric keurpunten of
 * one or more product types or single products. Coming from a product type
 * without a set opens a new one for it.
 */
const props = defineProps({
    faultSets: { type: Array, required: true },
    /** [{ id, name, fault_set: { id, name } | null }] */
    productTypes: { type: Array, required: true },
    productType: { type: Number, default: null },
    canCreate: { type: Boolean, default: false },
})

const createOpen = ref(false)
const opened = ref(0)

const form = useForm({ name: '', product_type_ids: [], product_ids: [] })
const { options: productOptions, searching: productSearching, search: searchProducts } = useMultiComboSearch('products', () => form.product_ids)

const freeProductTypes = computed(() => props.productTypes.filter(type => !type.fault_set))
const takenCount = computed(() => props.productTypes.length - freeProductTypes.value.length)

/** The picker reads its choice when it is made, so each opening makes it again with the form as filled in. */
function openCreate(product_type_id = null) {
    form.reset()
    form.clearErrors()
    const preselected = freeProductTypes.value.find(type => type.id === product_type_id)
    form.product_type_ids = preselected ? [preselected.id] : []
    form.name = preselected ? productTypeLeaf(preselected.name) : ''
    opened.value++
    createOpen.value = true
}

onMounted(() => {
    if (props.productType && props.canCreate) openCreate(props.productType)
})

function summary(set) {
    const parts = [
        set.numeric_checks_count === 1 ? '1 keurpunt met een getal' : `${set.numeric_checks_count} keurpunten met een getal`,
    ]
    if (set.groups_count) parts.push(set.groups_count === 1 ? '1 groep' : `${set.groups_count} groepen`)
    if (set.comparisons_count) parts.push(set.comparisons_count === 1 ? '1 vergelijking' : `${set.comparisons_count} vergelijkingen`)

    return parts.join(' · ')
}

function submit() {
    form.post('/faultsets', { preserveScroll: true })
}
</script>
