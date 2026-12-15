<template>
    <IndexHeaderComponent ref="header" title="Producten" subtitle="Hieronder een lijst van alle producten" search-url="/products"
        search-label="Zoek binnen producten" search-placeholder="Zoek op model, merk, omschrijving of artikelnummer"
        :search-other-params="filterParams" :paginator="false" add-label="Voeg product toe"
        :has-active-filters="activeFilters.length > 0" @add="openNewProductDrawer"
        :can-add="hasPermission('product.create')">
        <template #actions>
            <ImportUploadButton v-if="canImport" kind="products" />
            <TourButton tour="producten" />
        </template>
        <template #filters>
            <div class="flex flex-col sm:flex-row gap-y-4 sm:gap-y-0">
                <div class="flex-grow">
                    <div class="flex items-end gap-2">
                        <ComboBox :options="productTypes" v-model="productTypeToShow" multiple
                            placeholder="Selecteer producttype" class="w-full" label="Filter op type" />
                        <button type="button" @click="productTypeToShow = []"
                            class="h-9 w-9 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-600 dark:hover:text-slate-400"
                            v-tooltip="'Reset filter op producttype'">
                            <XCircleIcon class="h-5 w-5" />
                        </button>
                    </div>
                </div>
                <div class="flex-grow">
                    <div class="flex items-end gap-2">
                        <ComboBox :options="brands" v-model="brandToShow" multiple placeholder="Selecteer merk"
                            class="w-full" label="Filter op merk" />
                        <button type="button" @click="brandToShow = []"
                            class="h-9 w-9 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-600 dark:hover:text-slate-400"
                            v-tooltip="'Reset filter op merk'">
                            <XCircleIcon class="h-5 w-5" />
                        </button>
                    </div>
                </div>
                <div class="hidden sm:flex w-1/6 items-end justify-end text-lavoro-blue dark:text-blue-400 font-semibold text-sm cursor-pointer"
                    @click="clearAllFilters">
                    <RotateCcwIcon class="h-5 w-5 mr-1" />Wis filters
                </div>
            </div>
            <div v-if="productAttributes.length" class="flex flex-wrap gap-4 mt-4">
                <div v-for="attr in productAttributes" :key="attr.id" class="flex-grow min-w-48">
                    <div v-if="attr.value_type === 'number'" class="flex items-start gap-2">
                        <TextInput v-for="end in ['min', 'max']" :key="end" :id="`range-${attr.id}-${end}`"
                            v-model="rangesSelected[attr.id][end]" type="text" class="flex-1"
                            :label="end === 'min' ? `${attr.name} vanaf` : 'tot en met'" :placeholder="attr.unit ?? ''"
                            :has-error="Boolean(errors[`range.${attr.id}.${end}`])"
                            :error-message="errors[`range.${attr.id}.${end}`]" />
                    </div>
                    <div v-else class="flex items-end gap-2">
                        <ComboBox :options="attr.values.map(v => ({ id: v.id, name: v.value }))"
                            v-model="attrValuesSelected[attr.id]" multiple
                            :placeholder="`Selecteer ${attr.name.toLowerCase()}`" class="w-full"
                            :label="`Filter op ${attr.name.toLowerCase()}`" />
                        <button type="button" @click="attrValuesSelected[attr.id] = []"
                            class="h-9 w-9 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-600 dark:hover:text-slate-400"
                            v-tooltip="`Reset filter op ${attr.name.toLowerCase()}`">
                            <XCircleIcon class="h-5 w-5" />
                        </button>
                    </div>
                </div>
            </div>
            <div v-if="activeFilters.length" class="flex flex-wrap gap-2 mt-3" v-auto-animate>
                <span v-for="filter in activeFilters" :key="filter.key"
                    class="inline-flex items-center gap-x-1.5 rounded-md px-3 py-2 text-xs font-medium text-gray-700 ring-1 ring-inset ring-gray-200 bg-white dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-700">
                    <span class="text-gray-400 dark:text-slate-400">{{ filter.label }}:</span>
                    {{ filter.value }}
                    <button type="button" @click="filter.clear()"
                        class="group relative -mr-1 h-3.5 w-3.5 rounded-sm hover:bg-gray-500/20">
                        <span class="sr-only">Verwijder filter</span>
                        <svg viewBox="0 0 14 14"
                            class="h-3.5 w-3.5 stroke-gray-600/75 group-hover:stroke-gray-600 dark:stroke-slate-400 dark:group-hover:stroke-slate-300">
                            <path d="M4 4l6 6m0-6l-6 6" />
                        </svg>
                        <span class="absolute -inset-1" />
                    </button>
                </span>
                <div class="flex sm:hidden p-2 items-end justify-end text-lavoro-blue dark:text-blue-400 font-semibold text-sm cursor-pointer"
                    v-if="activeFilters.length" @click="clearAllFilters">
                    <RotateCcwIcon class="h-5 w-5 mr-1" />Wis filters
                </div>
            </div>
        </template>
    </IndexHeaderComponent>
    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="displayProducts.length">
            <div
                class="hidden md:flex items-center font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm bg-lavoro-lightgray dark:bg-slate-800/50">
                <div class="w-10 flex-none flex items-center justify-center">
                    <AnimatedCheckbox :model-value="allCurrentPageSelected" @update:model-value="toggleSelectAll" />
                </div>
                <div class="flex-1 grid grid-cols-12 p-4">
                    <div class="col-span-4">Model</div>
                    <div class="col-span-2">Merk</div>
                    <div class="col-span-2">Producttype</div>
                    <div class="col-span-2">Verkoopperiode</div>
                    <div class="col-span-1">Bundel</div>
                    <div class="col-span-1 text-right">Acties</div>
                </div>
            </div>
            <div v-auto-animate>
                <div v-for="product in displayProducts" :key="product.id" role="row" data-tour="products.row"
                    class="flex items-start sm:items-center text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2">
                    <div class="w-10 flex-none flex items-start sm:items-center justify-center self-stretch pt-4">
                        <AnimatedCheckbox data-cell="check" :model-value="selectedIds.includes(product.id)"
                            @update:model-value="toggleSelectProduct(product.id)" />
                    </div>
                    <div class="flex-1 grid grid-cols-12 p-4">
                        <div class="col-span-10 sm:col-span-4 flex items-start sm:items-center gap-4">
                            <Link :href="`/products/${product.id}`"
                                class="w-20 h-20 p-1 rounded-sm border-lavoro-lightgray dark:border-slate-800 border-1 flex items-center justify-center flex-none">
                                <img :src="product.main_image?.[0] ? imageFileUrl(product.main_image[0]) : '/img/placeholder.png'"
                                    alt="">
                            </Link>
                            <div class="flex flex-col">
                                <EditableTextField :model-value="product.model" type="input" :decoration="false"
                                    @update="(val) => router.patch(`/products/${product.id}`, { model: val }, { preserveScroll: true, preserveState: true })">
                                    <template #display><span class="font-bold">{{ product.brand.name }} {{ product.model }}</span></template>
                                </EditableTextField>
                                <span class="text-slate-600 dark:text-slate-400">{{ product.part_no }}</span>
                                <div v-if="product.attribute_value_map" class="mt-1">
                                    <div v-for="(value, key) in product.attribute_value_map" :key="key"
                                        class="flex flex-col gap-y-1 sm:grid grid-cols-3 text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                                        <div class="col-span-1 pr-2 font-bold">{{ key }}</div>
                                        <div class="col-span-2">{{ value }}</div>
                                    </div>
                                </div>
                                <div class="flex flex-col sm:hidden text-xs text-gray-500 dark:text-slate-400 mt-1 gap-y-2 items-start">
                                    {{ product.product_type?.name }}
                                    <BadgeComponent :color="productKindColor(product)">
                                        {{ productKindLabel(product) }}
                                    </BadgeComponent>
                                </div>
                            </div>
                        </div>
                        <div class="col-span-2 items-start sm:items-center pr-2 hidden sm:flex">
                            <EditableTextField type="combobox" :model-value="product.brand_id" :options="brands"
                                :decoration="false"
                                @update="(val) => router.patch(`/products/${product.id}`, { brand_id: val }, { preserveScroll: true, preserveState: true })">
                                <template #display>{{ product.brand?.name }}</template>
                            </EditableTextField>
                        </div>
                        <div class="col-span-2 items-start sm:items-center hidden sm:flex pr-2" data-cell="type">
                            <EditableTextField type="combobox" :model-value="product.product_type_id"
                                :options="productTypes" :decoration="false"
                                @update="(val) => router.patch(`/products/${product.id}`, { product_type_id: val }, { preserveScroll: true, preserveState: true })">
                                <template #display>{{ product.product_type?.name }}</template>
                            </EditableTextField>
                        </div>
                        <div class="col-span-2 items-start sm:items-center hidden sm:flex pr-2">
                            <EditableTextField :decoration="false"
                                @open="saleEdits[product.id] = { start_sell: product.start_sell ?? '', end_sell: product.end_sell ?? '' }">
                                <template #display>{{ formatProductSalePeriod(product.start_sell,
                                    product.end_sell, 'index') }}</template>
                                <template #open="{ close }">
                                    <div class="flex flex-col gap-2 w-full" @click.stop>
                                        <input type="date" v-model="saleEdits[product.id].start_sell"
                                            class="ring ring-gray-300 rounded-md p-1 text-sm py-2 bg-white dark:bg-slate-800 dark:ring-slate-700/60 dark:text-slate-200" />
                                        <input type="date" v-model="saleEdits[product.id].end_sell"
                                            class="ring ring-gray-300 rounded-md p-1 text-sm py-2 bg-white dark:bg-slate-800 dark:ring-slate-700/60 dark:text-slate-200" />
                                        <button @click.stop="saveSalePeriod(product.id, close)"
                                            class="text-sm text-green-600 hover:text-green-800 dark:hover:text-green-200 dark:text-green-400 font-medium text-left">Opslaan</button>
                                    </div>
                                </template>
                            </EditableTextField>
                        </div>
                        <div class="col-span-1 items-start sm:items-center hidden sm:flex pr-2" data-cell="kind">
                            <EditableTextField :decoration="false"
                                @open="bundleEdits[product.id] = { bundle: product.bundle, registable: product.registable }">
                                <template #display>
                                    <BadgeComponent :color="productKindColor(product)">
                                        {{ productKindLabel(product) }}
                                    </BadgeComponent>
                                </template>
                                <template #open="{ close }">
                                    <div class="flex flex-col gap-3" @click.stop>
                                        <label class="flex items-center gap-2 text-xs text-gray-500 dark:text-slate-400">
                                            <SwitchComponent v-model="bundleEdits[product.id].bundle"
                                                @update:modelValue="updateProduct(product.id, { bundle: bundleEdits[product.id].bundle }, close)" />
                                            Bundel
                                        </label>
                                        <label v-if="!bundleEdits[product.id].bundle"
                                            class="flex items-center gap-2 text-xs text-gray-500 dark:text-slate-400">
                                            <SwitchComponent v-model="bundleEdits[product.id].registable"
                                                @update:modelValue="updateProduct(product.id, { registable: bundleEdits[product.id].registable }, close)" />
                                            Registreerbaar
                                        </label>
                                    </div>
                                </template>
                            </EditableTextField>
                        </div>
                        <div class="col-span-2 sm:col-span-1 items-start sm:items-center flex justify-end" data-cell="actions">
                            <div class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2 flex flex-col sm:flex-row">
                                <div class="pb-2 sm:pb-0">
                                    <Link :href="`/products/${product.id}`" class="text-sm text-lavoro-darkerblue">
                                        <EyeIcon class="h-5 w-5" />
                                    </Link>
                                </div>
                                <div v-if="hasPermission('product.create')"
                                    class="ml-0 sm:ml-2 border-l-lavoro-darkblue border-l-0 sm:border-l-1 border-t-1 sm:border-t-0 pl-0 sm:pl-2 pt-2 sm:pt-0 pb-2 sm:pb-0">
                                    <CopyIcon class="h-5 w-5 cursor-pointer text-lavoro-darkerblue"
                                        @click="copyProduct(product)" v-tooltip="'Product kopiëren'" />
                                </div>
                                <div v-if="hasPermission('product.delete')"
                                    class="ml-0 sm:ml-2 border-l-lavoro-darkblue border-l-0 sm:border-l-1 border-t-1 sm:border-t-0 pl-0 sm:pl-2 pt-2 sm:pt-0">
                                    <TrashIcon class="h-5 w-5 cursor-pointer text-red-500"
                                        @click="deleteProduct(product.id)" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex justify-between bg-white dark:bg-slate-900 rounded-b-lavoro-sm p-4">
                <PageRecordCountComponent :total="products.total" :per-page="perPage" label="producten" />
                <PaginationComponent v-if="products.data.length" :paginator="products" />
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <BoxIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Geen producten gevonden</p>
            </div>
        </div>
    </BoxComponent>

    <DrawerComponent v-model="showProductDrawer"
        :title="isCopyingProduct ? 'Product kopiëren' : 'Nieuw product toevoegen'"
        :subtitle="isCopyingProduct ? 'Pas de gegevens aan en sla op als nieuw product.' : 'Vul onderstaande velden in om een nieuw product toe te voegen.'"
        max-width-class="max-w-2xl">
        <ProductFormFields :form="newProductForm" :attribute-values="newProductAttributeValues"
            :attributes="newProductAttributes" :brands="brands" :product-types="productTypes" />
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button" @click="closeProductDrawer"
                    class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                    Annuleren
                </button>
                <button type="button" data-tour="products.new.save" @click="submitNewProduct" :disabled="newProductForm.processing"
                    class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-60 disabled:cursor-not-allowed">
                    Opslaan
                </button>
            </div>
        </template>
    </DrawerComponent>

    <DrawerComponent v-model="bulkEditOpen" title="Producten bewerken"
        :subtitle="`${selectedIds.length} producten geselecteerd`">
        <div class="divide-y divide-gray-100 dark:divide-slate-700">
            <div class="px-4 sm:px-6 py-4">
                <p
                    class="text-sm text-gray-500 dark:text-slate-400 bg-gray-50 dark:bg-slate-900/40 rounded-md px-3 py-2 border-l-2 border-gray-200 dark:border-slate-600">
                    Vink de velden aan die je wilt aanpassen. Niet-aangevinkte velden worden niet gewijzigd.
                </p>
            </div>
            <div v-for="attr in drawerAttributes" :key="attr.id" class="flex items-start gap-3 px-4 sm:px-6 py-4">
                <AnimatedCheckbox v-model="bulkEditChecked[attr.id]" class="mt-0.5 flex-shrink-0" />
                <div class="flex-1 min-w-0">
                    <div class="flex items-center flex-wrap gap-2 mb-2">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ attr.name }}</span>
                        <span v-if="attr.applicableCount < selectedIds.length"
                            class="inline-flex items-center gap-1 text-xs text-amber-700 bg-amber-50 dark:bg-amber-900/20 dark:text-amber-400 px-2 py-0.5 rounded">
                            ⚠ Geldt voor {{ attr.applicableCount }} van {{ selectedIds.length }} producten
                        </span>
                    </div>
                    <ComboBox :options="attr.values.map(v => ({ id: v.id, name: v.value }))"
                        v-model="bulkEditValues[attr.id]" :placeholder="`Selecteer ${attr.name.toLowerCase()}`"
                        :disabled="!bulkEditChecked[attr.id]" />
                </div>
            </div>
            <div class="flex items-start gap-3 px-4 sm:px-6 py-4">
                <AnimatedCheckbox v-model="bulkEditChecked['_brand_']" class="mt-0.5 flex-shrink-0" />
                <div class="flex-1 min-w-0">
                    <div class="flex items-center flex-wrap gap-2 mb-2">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">Merk</span>
                    </div>
                    <ComboBox :options="brands" v-model="bulkEditValues['_brand_']" placeholder="Selecteer merk"
                        :disabled="!bulkEditChecked['_brand_']" />
                </div>
            </div>
            <div class="flex items-start gap-3 px-4 sm:px-6 py-4">
                <AnimatedCheckbox v-model="bulkEditChecked['_type_']" class="mt-0.5 flex-shrink-0" />
                <div class="flex-1 min-w-0">
                    <div class="flex items-center flex-wrap gap-2 mb-2">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">Producttype</span>
                    </div>
                    <ComboBox :options="productTypes" v-model="bulkEditValues['_type_']"
                        placeholder="Selecteer producttype" :disabled="!bulkEditChecked['_type_']" />
                </div>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button" @click="bulkEditOpen = false"
                    class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                    Annuleren
                </button>
                <button type="button" @click="saveBulkEdit"
                    class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90">
                    Opslaan
                </button>
            </div>
        </template>
    </DrawerComponent>

    <SelectionBar :count="selectedIds.length" noun="producten" @clear="selectedIds = []">
        <button type="button" data-tour="products.bulk" @click="openBulkEditDrawer"
            class="bg-lavoro-blue text-white font-bold text-sm px-5 py-2 rounded-md hover:opacity-90">
            Bewerken
        </button>
    </SelectionBar>
</template>

<script setup>
import SelectionBar from '@/Components/UI/SelectionBar.vue'
import { Link, useForm, router, usePage } from '@inertiajs/vue3'
import { ref, computed, reactive, watch, onMounted } from 'vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import ImportUploadButton from '@/Components/Imports/ImportUploadButton.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import { XCircleIcon } from '@heroicons/vue/24/outline'
import { formatProductSalePeriod, hasPermission } from '@/Utilities/Utilities'
import { BoxIcon, CopyIcon, EyeIcon, RotateCcwIcon, TrashIcon } from '@lucide/vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import PageRecordCountComponent from '@/Components/UI/PageRecordCountComponent.vue'
import AnimatedCheckbox from '@/Components/UI/AnimatedCheckbox.vue'
import ProductFormFields from '@/Components/Products/ProductFormFields.vue'
import { useProductForm } from '@/Composables/useProductForm'
import { imageFileUrl } from '@/Utilities/imageFiles.js';
import { opensWithAssistantFilter } from '@/Utilities/assistantFilter'
import TourButton from '@/Components/Tour/TourButton.vue'
import { cellsOf, useTour } from '@/Composables/useTour'

const { products, brands, productTypes, productAttributes, ranges, perPage, canImport } = defineProps({
    products: { type: Object, required: true },
    brands: { type: Array, default: () => [] },
    productTypes: { type: Array, default: () => [] },
    productAttributes: { type: Array, default: () => [] },
    /** Per numeric kenmerk id the range filtered on: { min, max }, either end null. */
    ranges: { type: Object, default: () => ({}) },
    perPage: { type: Number, default: 20 },
    canImport: { type: Boolean, default: false },
})

const showProductDrawer = ref(false)
const isCopyingProduct = ref(false)

const selectedIds = ref([])

const allCurrentPageSelected = computed(() =>
    displayProducts.value.length > 0 &&
    displayProducts.value.every(p => selectedIds.value.includes(p.id))
)

function toggleSelectProduct(id) {
    const idx = selectedIds.value.indexOf(id)
    if (idx === -1) {
        selectedIds.value.push(id)
    } else {
        selectedIds.value.splice(idx, 1)
    }
}

function toggleSelectAll() {
    if (allCurrentPageSelected.value) {
        const pageIds = new Set(displayProducts.value.map(p => p.id))
        selectedIds.value = selectedIds.value.filter(id => !pageIds.has(id))
    } else {
        const existing = new Set(selectedIds.value)
        displayProducts.value.forEach(p => {
            if (!existing.has(p.id)) selectedIds.value.push(p.id)
        })
    }
}

const bulkEditOpen = ref(false)
const bulkEditChecked = reactive({})
const bulkEditValues = reactive({})

const drawerAttributes = computed(() => {
    if (!selectedIds.value.length) return []
    const selectedTypeIds = new Set(
        displayProducts.value
            .filter(p => selectedIds.value.includes(p.id))
            .map(p => p.product_type_id)
    )
    return productAttributes
        .filter(attr => attr.product_type_ids.some(tid => selectedTypeIds.has(tid)))
        .map(attr => {
            const applicableCount = displayProducts.value.filter(
                p => selectedIds.value.includes(p.id) &&
                    attr.product_type_ids.includes(p.product_type_id)
            ).length
            return { ...attr, applicableCount }
        })
})

function openBulkEditDrawer() {
    drawerAttributes.value.forEach(attr => {
        bulkEditChecked[attr.id] = false
        bulkEditValues[attr.id] = null
    })
    bulkEditChecked['_brand_'] = false
    bulkEditValues['_brand_'] = null
    bulkEditChecked['_type_'] = false
    bulkEditValues['_type_'] = null
    bulkEditOpen.value = true
}

function saveBulkEdit() {
    const attributes = drawerAttributes.value
        .filter(attr => bulkEditChecked[attr.id] && bulkEditValues[attr.id])
        .map(attr => ({
            product_attribute_id: attr.id,
            product_attribute_value_id: bulkEditValues[attr.id]?.id ?? bulkEditValues[attr.id],
        }))

    const payload = { product_ids: selectedIds.value }

    if (bulkEditChecked['_brand_'] && bulkEditValues['_brand_']) {
        payload.brand_id = bulkEditValues['_brand_']?.id ?? bulkEditValues['_brand_']
    }
    if (bulkEditChecked['_type_'] && bulkEditValues['_type_']) {
        payload.product_type_id = bulkEditValues['_type_']?.id ?? bulkEditValues['_type_']
    }
    if (attributes.length) {
        payload.attributes = attributes
    }

    if (!payload.brand_id && !payload.product_type_id && !payload.attributes) return

    router.post('/products/bulk-update', payload, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            bulkEditOpen.value = false
            selectedIds.value = []
        },
    })
}

const {
    form: newProductForm,
    attributeValues: newProductAttributeValues,
    attributesForType: newProductAttributes,
    payload: newProductPayload,
    reset: resetNewProductForm,
    fill: fillNewProductForm,
} = useProductForm(() => productAttributes)

function submitNewProduct() {
    newProductForm
        .transform(newProductPayload)
        .post('/products', {
            preserveScroll: true,
            onSuccess: () => {
                showProductDrawer.value = false
                isCopyingProduct.value = false
                resetNewProductForm()
            },
        })
}

function openNewProductDrawer() {
    isCopyingProduct.value = false
    resetNewProductForm()
    showProductDrawer.value = true
}

async function copyProduct(product) {
    resetNewProductForm()
    await fillNewProductForm(product)

    isCopyingProduct.value = true
    showProductDrawer.value = true
}

function closeProductDrawer() {
    showProductDrawer.value = false
    isCopyingProduct.value = false
    resetNewProductForm()
}

const openIds = ref(new Set())
const displayProducts = computed(() => (products.data || []).map(p => ({
    ...p,
    open: openIds.value.has(p.id)
})))
const errors = computed(() => usePage().props.errors ?? {})

const idsFrom = text => (text || '').split(',').map(Number).filter(Boolean)
const urlParam = key => typeof window === 'undefined' ? '' : new URLSearchParams(window.location.search).get(key)
const decimal = number => (number === null || number === undefined ? '' : String(number).replace('.', ','))

const typeFromURL = idsFrom(urlParam('onlyType'))
const brandFromURL = idsFrom(urlParam('onlyBrand'))
const attrValFromURL = idsFrom(urlParam('onlyAttributeValues'))

const productTypeToShow = ref(typeFromURL)
const brandToShow = ref(brandFromURL)

/** One selection array per kenmerk with a list of values. */
const attrValuesSelected = reactive(Object.fromEntries(productAttributes.map(attr => [attr.id, []])))

function selectAttributeValues(ids) {
    productAttributes.forEach(attr => {
        const own = new Set(attr.values.map(v => v.id))
        attrValuesSelected[attr.id] = ids.filter(id => own.has(id))
    })
}
selectAttributeValues(attrValFromURL)

/** One range per numeric kenmerk, as typed: a decimal comma stays a comma. */
const numericAttributes = productAttributes.filter(attr => attr.value_type === 'number')
const rangesSelected = reactive(Object.fromEntries(numericAttributes.map(attr => [attr.id, {
    min: decimal(ranges[attr.id]?.min),
    max: decimal(ranges[attr.id]?.max),
}])))

function selectRanges(selected) {
    numericAttributes.forEach(attr => {
        rangesSelected[attr.id] = { min: selected[attr.id]?.min ?? '', max: selected[attr.id]?.max ?? '' }
    })
}

/** Only the ranges with an end, so an empty filter leaves the address bar alone. */
const activeRanges = computed(() => Object.fromEntries(
    Object.entries(rangesSelected)
        .map(([id, range]) => [id, Object.fromEntries(Object.entries(range).filter(([, bound]) => String(bound).trim() !== ''))])
        .filter(([, range]) => Object.keys(range).length),
))

watch(productTypeToShow, val => localStorage.setItem('productFilter_types', val.join(',')))
watch(brandToShow, val => localStorage.setItem('productFilter_brands', val.join(',')))
watch(attrValuesSelected, val => {
    localStorage.setItem('productFilter_attrValues', Object.values(val).flat().join(','))
}, { deep: true })
watch(activeRanges, val => localStorage.setItem('productFilter_ranges', JSON.stringify(val)))

function storedRanges() {
    try {
        return JSON.parse(localStorage.getItem('productFilter_ranges') || '{}') ?? {}
    } catch {
        return {}
    }
}

onMounted(() => {
    if (opensWithAssistantFilter()) return
    if (typeFromURL.length || brandFromURL.length || attrValFromURL.length || Object.keys(ranges).length) return
    const lsTypes = idsFrom(localStorage.getItem('productFilter_types'))
    const lsBrands = idsFrom(localStorage.getItem('productFilter_brands'))
    const lsAttrVals = idsFrom(localStorage.getItem('productFilter_attrValues'))
    const lsRanges = storedRanges()
    if (!lsTypes.length && !lsBrands.length && !lsAttrVals.length && !Object.keys(lsRanges).length) return
    productTypeToShow.value = lsTypes
    brandToShow.value = lsBrands
    selectAttributeValues(lsAttrVals)
    selectRanges(lsRanges)
    router.get('/products', filterParams.value, { replace: true, preserveState: true, preserveScroll: true })
})

const filterParams = computed(() => ({
    onlyType: productTypeToShow.value.join(','),
    onlyBrand: brandToShow.value.join(','),
    onlyAttributeValues: Object.values(attrValuesSelected).flat().join(','),
    range: Object.keys(activeRanges.value).length ? activeRanges.value : undefined,
}))

function rangeText(attr, { min, max }) {
    const unit = attr.unit ? ' ' + attr.unit : ''
    if (min && max) return `${min} – ${max}${unit}`
    return min ? `vanaf ${min}${unit}` : `t/m ${max}${unit}`
}

const activeFilters = computed(() => {
    const filters = []
    productTypeToShow.value.forEach(id => {
        const match = productTypes.find(t => t.id === id)
        if (match) filters.push({ key: `type-${id}`, label: 'Type', value: match.name, clear: () => { productTypeToShow.value = productTypeToShow.value.filter(x => x !== id) } })
    })
    brandToShow.value.forEach(id => {
        const match = brands.find(b => b.id === id)
        if (match) filters.push({ key: `brand-${id}`, label: 'Merk', value: match.name, clear: () => { brandToShow.value = brandToShow.value.filter(x => x !== id) } })
    })
    productAttributes.forEach(attr => {
        ; (attrValuesSelected[attr.id] || []).forEach(id => {
            const val = attr.values.find(v => v.id === id)
            if (val) filters.push({ key: `attrval-${id}`, label: attr.name, value: val.value, clear: () => { attrValuesSelected[attr.id] = attrValuesSelected[attr.id].filter(x => x !== id) } })
        })
    })
    numericAttributes.forEach(attr => {
        const range = activeRanges.value[attr.id]
        if (range) filters.push({ key: `range-${attr.id}`, label: attr.name, value: rangeText(attr, range), clear: () => { rangesSelected[attr.id] = { min: '', max: '' } } })
    })
    return filters
})

function clearAllFilters() {
    productTypeToShow.value = []
    brandToShow.value = []
    selectAttributeValues([])
    selectRanges({})
    localStorage.removeItem('productFilter_types')
    localStorage.removeItem('productFilter_brands')
    localStorage.removeItem('productFilter_attrValues')
    localStorage.removeItem('productFilter_ranges')
}

const saleEdits = reactive({})
const bundleEdits = reactive({})

/**
 * The three kinds a product can be, in one badge: a bundel that groups other products, a
 * product whose machines are written down on serienummer, and one that is only counted.
 */
function productKindLabel(product) {
    if (product.bundle) return 'Bundel'

    return product.registable ? 'Registreerbaar' : 'Niet registreerbaar'
}

function productKindColor(product) {
    if (product.bundle) return 'green'

    return product.registable ? 'blue' : 'gray'
}

function updateProduct(product_id, data, close = null) {
    router.patch(`/products/${product_id}`, data, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => close?.()
    })
}

function saveSalePeriod(productId, close) {
    const edit = saleEdits[productId]
    updateProduct(productId, { start_sell: edit.start_sell, end_sell: edit.end_sell }, close)
}

const deleteProduct = (id) => {
    if (!confirm('Weet je zeker dat je dit product wilt verwijderen?')) return
    useForm({}).delete(`/products/${id}`, { preserveScroll: true, preserveState: true })
}


/**
 * The products rondleiding opens the filters and the drawer for a new product,
 * points at the first product in the list and its cells, and ticks it so the
 * bar along the bottom shows what can be done with a selection.
 */
const header = ref(null)

useTour('producten', {
    openFilters: () => header.value?.openFilters() ?? null,
    openNewProduct: () => {
        if (showProductDrawer.value) return null
        openNewProductDrawer()

        return closeProductDrawer
    },
    selectFirstProduct: () => {
        const first = displayProducts.value[0]
        if (!first || selectedIds.value.includes(first.id)) return null
        const previous = [...selectedIds.value]
        selectedIds.value = [...previous, first.id]

        return () => { selectedIds.value = previous }
    },
}, {
    spots: {
        'products.row.check': cellsOf('products.row', 'check'),
        'products.row.type': cellsOf('products.row', 'type'),
        'products.row.kind': cellsOf('products.row', 'kind'),
        'products.row.actions': cellsOf('products.row', 'actions'),
    },
})
</script>
