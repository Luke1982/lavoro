<template>
    <IndexHeaderComponent title="Gereedschap" subtitle="Het gereedschap van het bedrijf, met waar het ligt en wanneer het een service nodig heeft"
        add-label="Nieuw gereedschap" search-placeholder="Zoek op naam, model, code of leverancier..."
        search-url="/tools" :can-add="canCreate" @add="showNew = true" />

    <PaginationComponent v-if="(tools.links || []).length" :paginator="tools" :params="{ search: searchParam }"
        class="border-b border-gray-200 dark:border-slate-700/60" />
    <div class="bg-white dark:bg-slate-900 ring-1 ring-gray-200 dark:ring-slate-700/60 sm:rounded-lg overflow-hidden">
        <ul v-if="tools.data.length" role="list" class="divide-y divide-gray-100 dark:divide-slate-800/70">
            <li v-for="tool in tools.data" :key="tool.id">
                <Link :href="`/tools/${tool.id}`"
                    class="group grid w-full grid-cols-[minmax(0,1fr)_24px] sm:grid-cols-[minmax(0,1fr)_220px_150px_20px] items-start sm:items-center gap-y-2 sm:gap-y-0 gap-x-6 px-4 py-5 hover:bg-gray-50 dark:hover:bg-slate-800/60 focus-visible:outline-none transition even:bg-gray-50 even:dark:bg-slate-800/40">
                    <div class="flex min-w-0 items-center gap-x-4 col-start-1 row-start-1">
                        <span
                            class="size-12 flex-none rounded-full bg-gray-200 dark:bg-slate-700 ring-1 ring-gray-300 dark:ring-slate-600 flex items-center justify-center text-gray-600 dark:text-slate-200">
                            <HammerIcon class="size-5" />
                        </span>
                        <div class="min-w-0 flex-auto">
                            <p class="text-sm font-semibold leading-6 text-gray-900 dark:text-slate-100 group-hover:underline">
                                {{ tool.name }}<span v-if="tool.model" class="font-normal text-gray-500 dark:text-slate-400"> · {{ tool.model }}</span>
                            </p>
                            <p class="mt-1 truncate font-mono text-xs leading-5 text-gray-500 dark:text-slate-400">{{ tool.code }}</p>
                        </div>
                    </div>
                    <div class="col-start-1 row-start-2 sm:col-start-2 sm:row-start-1 pl-16 sm:pl-0 min-w-0">
                        <p v-if="'vehicle' in tool" class="truncate text-sm text-gray-900 dark:text-slate-200">{{ tool.vehicle?.name ?? 'Niet in een voertuig' }}</p>
                        <p v-if="'suppliers' in tool" class="mt-1 truncate text-xs text-gray-600 dark:text-slate-400">{{ tool.suppliers[0]?.name ?? 'Geen leverancier' }}</p>
                    </div>
                    <div class="hidden sm:block">
                        <DueDateBadge :date="tool.next_service_date" />
                    </div>
                    <div class="flex justify-end col-start-2 sm:col-start-4 row-span-2 sm:row-span-1 self-center">
                        <ChevronRightIcon class="size-5 text-gray-400 dark:text-slate-500 group-hover:text-gray-500 dark:group-hover:text-slate-400"
                            aria-hidden="true" />
                    </div>
                </Link>
            </li>
        </ul>
        <div v-else class="p-6 text-center text-gray-400">
            <HammerIcon class="h-12 w-12 mx-auto mb-3" />
            <p class="text-sm">{{ searchParam ? 'Geen gereedschap gevonden' : 'Nog geen gereedschap' }}</p>
        </div>
    </div>
    <PaginationComponent v-if="(tools.links || []).length" :paginator="tools" :params="{ search: searchParam }"
        class="border-t border-gray-200 dark:border-slate-700/60" />

    <DrawerComponent v-if="canCreate" v-model="showNew" title="Nieuw gereedschap"
        subtitle="Laat je de code leeg, dan bedenkt Lavoro er een. De QR-code op de pagina van het gereedschap draagt die code."
        @closed="resetForm">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Naam <span class="text-red-500">*</span></label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.name" placeholder="bijv. Boorhamer"
                        :hasError="Boolean(newForm.errors.name)" :errorMessage="newForm.errors.name" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Model</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.model" placeholder="bijv. Hilti TE 30-A36"
                        :hasError="Boolean(newForm.errors.model)" :errorMessage="newForm.errors.model" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Code</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.code" placeholder="Leeg laten om er een te maken"
                        :hasError="Boolean(newForm.errors.code)" :errorMessage="newForm.errors.code" />
                </div>
            </div>
            <div v-if="readsSuppliers" class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Leverancier</label>
                <div class="sm:col-span-2">
                    <ComboBox v-model="newForm.supplier_id" :options="supplierOptions" placeholder="Kies een leverancier…"
                        :has-external-searching="suppliersUseAjax" :searching="supplierSearching" @change="searchSuppliers"
                        :has-error="Boolean(newForm.errors.supplier_id)" :error-message="newForm.errors.supplier_id" />
                </div>
            </div>
            <div v-if="vehicles.length" class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Voertuig</label>
                <div class="sm:col-span-2">
                    <ComboBox v-model="newForm.vehicle_id" :options="vehicles" placeholder="In welk voertuig ligt het?"
                        :has-error="Boolean(newForm.errors.vehicle_id)" :error-message="newForm.errors.vehicle_id" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Volgende service</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.next_service_date" type="date"
                        :hasError="Boolean(newForm.errors.next_service_date)" :errorMessage="newForm.errors.next_service_date" />
                </div>
            </div>
        </div>
        <template #footer>
            <DrawerFooter label="Aanmaken" :processing="newForm.processing" @cancel="showNew = false" @submit="submitNew" />
        </template>
    </DrawerComponent>
</template>

<script setup>
import { ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import { ChevronRightIcon } from '@heroicons/vue/24/outline'
import { HammerIcon } from '@lucide/vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerFooter from '@/Components/UI/DrawerFooter.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import DueDateBadge from '@/Components/UI/DueDateBadge.vue'
import { useComboSearch } from '@/Composables/useComboSearch'
import { hasPermission } from '@/Utilities/Utilities'

const props = defineProps({
    tools: { type: Object, required: true },
    vehicles: { type: Array, default: () => [] },
    allSuppliers: { type: Array, default: () => [] },
    suppliersUseAjax: { type: Boolean, default: false },
    readsSuppliers: { type: Boolean, default: false },
})

const canCreate = hasPermission('tool.create')

const searchParam = typeof window !== 'undefined'
    ? new URLSearchParams(window.location.search).get('search') || ''
    : ''

const { options: supplierOptions, searching: supplierSearching, search: searchSuppliers } =
    useComboSearch('suppliers', props.allSuppliers, props.suppliersUseAjax)

const showNew = ref(false)
const newForm = useForm({ name: '', model: '', code: '', supplier_id: null, vehicle_id: null, next_service_date: '' })

/** Het formulier wordt pas leeggemaakt als de lade dicht is, niet terwijl hij wegschuift. */
function resetForm() {
    newForm.reset()
    newForm.clearErrors()
}

function submitNew() {
    newForm.post('/tools', { onSuccess: () => { showNew.value = false } })
}
</script>
