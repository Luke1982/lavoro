<template>
    <IndexHeaderComponent title="Materialen" subtitle="Zoek binnen materialen" search-url="/materials"
        search-label="Zoek binnen materialen" search-placeholder="Zoek op naam, code of categorie"
        add-label="Voeg materiaal toe" :paginator="false" @add="() => materialFormRef?.show()">
        <template #actions>
            <ImportUploadButton v-if="canImport" kind="materials" data-tour="materials.import" />
            <TourButton tour="materialen" />
        </template>
        <template #filters>
            <div class="flex gap-2">
                <button v-for="source in pullSources" :key="source.id" @click="pullFrom(source)"
                    :disabled="pulling !== null"
                    class="ml-auto px-3 py-2 bg-lavoro-blue text-white text-xs font-semibold rounded hover:opacity-90 disabled:bg-gray-400">
                    {{ pulling === source.id ? 'Bezig...' : 'Materialen ophalen uit ' + source.label }}
                </button>
            </div>
        </template>
    </IndexHeaderComponent>
    <div class="mb-4" v-auto-animate data-tour="materials.new">
        <CreateRecordForm ref="materialFormRef" external-trigger action="/materials" :fields="materialFields"
            add-button-label="Voeg materiaal toe" submit-label="Toevoegen" />
    </div>
    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="innerMaterials.length">
            <div
                class="hidden lg:flex items-center font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm bg-lavoro-lightgray dark:bg-slate-800/50">
                <div v-if="canBulkEdit" class="w-10 flex-none flex items-center justify-center">
                    <AnimatedCheckbox :model-value="allOnPageSelected" @update:model-value="togglePage" />
                </div>
                <div class="flex-1 grid grid-cols-12 p-4">
                    <SortableColumnHeader class="col-span-3" column="name">Naam</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="code">Code</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="price">Prijs</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-1" column="divisable">Deelbaar</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-1" column="active">Actief</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-2" column="category">Categorie</SortableColumnHeader>
                    <SortableColumnHeader class="col-span-1" column="unit">Eenheid</SortableColumnHeader>
                </div>
                <div class="w-14 shrink-0" />
            </div>
            <div v-for="mat in innerMaterials" :key="mat.id" role="row" data-tour="materials.row"
                class="flex items-center text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2">
                <div v-if="canBulkEdit" class="w-10 flex-none flex items-center justify-center self-stretch" data-cell="check">
                    <AnimatedCheckbox :model-value="isSelected(mat.id)" @update:model-value="toggle(mat.id)" />
                </div>
                <div class="grid grid-cols-12 flex-1 p-4 items-center">
                <div class="col-span-10 lg:col-span-3 flex items-center">
                    <EditableTextField :model-value="mat.name" :decoration="false"
                        @update="(val) => updateMaterial(mat, { name: val })">
                        <template #display>
                            <span class="font-semibold">{{ mat.name }}</span>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2">
                    <EditableTextField :model-value="mat.code" :decoration="false" placeholder="—"
                        @update="(val) => updateMaterial(mat, { code: val })">
                        <template #display>{{ mat.code || '—' }}</template>
                    </EditableTextField>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2">
                    <EditableTextField :model-value="mat.price" inputType="currency" :decoration="false"
                        @update="(val) => updateMaterial(mat, { price: val })">
                        <template #display>{{ formatPrice(mat.price) }}</template>
                    </EditableTextField>
                </div>
                <div class="col-span-1 items-center hidden lg:flex pr-2" data-cell="divisable">
                    <EditableTextField :decoration="false"
                        @open="boolEdits[mat.id] = { divisable: mat.divisable }">
                        <template #display>
                            <BadgeComponent :color="mat.divisable ? 'green' : 'gray'" :has-dot="false">
                                {{ mat.divisable ? 'Ja' : 'Nee' }}
                            </BadgeComponent>
                        </template>
                        <template #open="{ close }">
                            <div class="flex gap-2" @click.stop>
                                <SwitchComponent v-model="boolEdits[mat.id].divisable"
                                    @update:modelValue="updateMaterial(mat, { divisable: boolEdits[mat.id].divisable }, close)" />
                            </div>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-span-1 items-center hidden lg:flex pr-2">
                    <EditableTextField :decoration="false"
                        @open="boolEdits[mat.id] = { ...boolEdits[mat.id], is_active: mat.is_active }">
                        <template #display>
                            <BadgeComponent :color="mat.is_active ? 'green' : 'gray'" :has-dot="false">
                                {{ mat.is_active ? 'Actief' : 'Inactief' }}
                            </BadgeComponent>
                        </template>
                        <template #open="{ close }">
                            <div class="flex gap-2" @click.stop>
                                <SwitchComponent v-model="boolEdits[mat.id].is_active"
                                    @update:modelValue="updateMaterial(mat, { is_active: boolEdits[mat.id].is_active }, close)" />
                            </div>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-span-2 items-center hidden lg:flex pr-2">
                    <EditableTextField type="combobox" :model-value="mat.material_category_id" :options="categories"
                        :decoration="false"
                        @update="(val) => updateMaterial(mat, { material_category_id: val })">
                        <template #display>{{ mat.category?.name || '—' }}</template>
                    </EditableTextField>
                </div>
                <div class="col-span-1 items-center hidden lg:flex pr-2">
                    <EditableTextField type="combobox" :model-value="mat.material_usage_unit_id" :options="usageUnits"
                        :decoration="false"
                        @update="(val) => updateMaterial(mat, { material_usage_unit_id: val })">
                        <template #display>{{ mat.usage_unit?.name || '—' }}</template>
                    </EditableTextField>
                </div>
                <div class="col-span-2 lg:hidden flex items-center justify-end text-xs text-gray-500 dark:text-slate-400 gap-2">
                    <BadgeComponent :color="mat.is_active ? 'green' : 'gray'" :has-dot="false">
                        {{ mat.is_active ? 'Actief' : 'Inactief' }}
                    </BadgeComponent>
                </div>
                </div>
                <div class="pr-4 shrink-0" data-cell="open">
                    <div class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2">
                        <Link :href="`/materials/${mat.id}`" class="text-sm text-lavoro-darkerblue">
                            <EyeIcon class="h-5 w-5" />
                        </Link>
                    </div>
                </div>
            </div>
            <div class="flex justify-between bg-white dark:bg-slate-900 rounded-b-lavoro-sm p-4">
                <PageRecordCountComponent :total="materials.total" :per-page="materials.per_page" label="materialen" />
                <PaginationComponent :paginator="materials" />
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <PackageIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Geen materialen gevonden</p>
            </div>
        </div>
    </BoxComponent>

    <BulkEditBar :selection="selection" title="Materialen bewerken" noun="materialen" ids-key="material_ids"
        url="/materials/bulk-update" :fields="bulkFields" />
</template>

<script setup>
import SortableColumnHeader from '@/Components/UI/SortableColumnHeader.vue'
import AnimatedCheckbox from '@/Components/UI/AnimatedCheckbox.vue'
import BulkEditBar from '@/Components/UI/BulkEditBar.vue'
import { usePageSelection } from '@/Composables/usePageSelection'
import { hasPermission } from '@/Utilities/Utilities'
import { router, useForm, Link } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'
import CreateRecordForm from '@/Components/UI/CreateRecordForm.vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import ImportUploadButton from '@/Components/Imports/ImportUploadButton.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import PageRecordCountComponent from '@/Components/UI/PageRecordCountComponent.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { cellsOf, useTour } from '@/Composables/useTour'
import { PackageIcon, EyeIcon } from '@lucide/vue'

const materialFormRef = ref(null)
const pulling = ref(null)
const pullForm = useForm({})
const boolEdits = reactive({})

const { materials, categories, usageUnits, pullSources, canImport } = defineProps({
    materials: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    usageUnits: { type: Array, default: () => [] },
    search: { type: String, default: '' },
    pullSources: { type: Array, default: () => [] },
    canImport: { type: Boolean, default: false },
})

const innerMaterials = computed(() => materials?.data || [])

const canBulkEdit = hasPermission('material.update')
const selection = usePageSelection(innerMaterials)
const { isSelected, toggle, allOnPageSelected, togglePage } = selection

const bulkFields = [
    { key: 'material_category_id', label: 'Categorie', kind: 'choice', options: categories, placeholder: 'Selecteer categorie' },
    { key: 'material_usage_unit_id', label: 'Gebruikseenheid', kind: 'choice', options: usageUnits, placeholder: 'Selecteer eenheid' },
    { key: 'is_active', label: 'Actief', kind: 'switch' },
    { key: 'divisable', label: 'Deelbaar', kind: 'switch' },
]

const materialFields = [
    { key: 'name', label: 'Naam', type: 'text' },
    { key: 'code', label: 'Code', type: 'text' },
    { key: 'price', label: 'Prijs', type: 'currency', default: 0 },
    { key: 'material_category_id', label: 'Categorie', type: 'combobox', options: categories, initialId: categories[0]?.id },
    { key: 'material_usage_unit_id', label: 'Gebruikseenheid', type: 'combobox', options: usageUnits, initialId: usageUnits[0]?.id },
    { key: 'divisable', label: 'Deelbaar', type: 'boolean', class: 'w-auto' },
    { key: 'is_active', label: 'Actief', type: 'boolean', class: 'w-auto', default: true },
]

const currencyFormatter = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' })

function formatPrice(price) {
    if (price === null || price === undefined) return '—'
    return currencyFormatter.format(Number(price))
}

function updateMaterial(mat, patch, close = null) {
    router.patch(`/materials/${mat.id}`, {
        name: mat.name,
        stock: mat.stock ?? 0,
        min_stock: mat.min_stock ?? 0,
        max_stock: mat.max_stock ?? 0,
        material_category_id: mat.material_category_id,
        material_usage_unit_id: mat.material_usage_unit_id,
        price: mat.price,
        code: mat.code,
        divisable: mat.divisable,
        is_active: mat.is_active,
        is_service: mat.is_service,
        ...patch,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => close?.(),
    })
}

function pullFrom(source) {
    pulling.value = source.id
    pullForm.post(`/integrations/${source.id}/pull/materials`, {
        preserveScroll: true,
        onFinish: () => { pulling.value = null },
    })
}

/**
 * The materials rondleiding points at the first material in the list and its
 * cells, and folds open the form for a new one without saving it.
 */
useTour('materialen', {
    openNewMaterial: () => materialFormRef.value?.showTemporarily() ?? null,
}, {
    spots: {
        'materials.row.divisable': cellsOf('materials.row', 'divisable'),
        'materials.row.open': cellsOf('materials.row', 'open'),
        'materials.new.name': () => materialFormRef.value?.element('name') ?? null,
        'materials.new.submit': () => materialFormRef.value?.element('submit') ?? null,
    },
})
</script>
