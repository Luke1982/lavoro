<template>
    <div class="flex items-start justify-between gap-4 mb-6">
        <BreadcrumbComponent :items="[{ label: 'Gereedschap', href: '/tools' }, { label: tool.name }]" />
        <div class="flex items-center gap-4">
            <AssistantButton />
            <button v-if="canDelete" type="button" @click="destroy" v-tooltip="'Verwijder gereedschap'"
                class="flex-none flex items-center justify-center size-10 aspect-square bg-white text-red-600 ring-1 ring-gray-200 rounded-full cursor-pointer hover:bg-gray-50 dark:bg-slate-800 dark:text-red-400 dark:ring-slate-600 dark:hover:bg-slate-700">
                <TrashIcon class="size-5" />
            </button>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row mt-2 mb-4">
        <div class="flex flex-col justify-around flex-grow items-start py-2 sm:py-6 gap-3">
            <h1 class="text-2xl font-bold">{{ tool.name }}</h1>
            <p v-if="tool.model" class="text-sm text-gray-500 dark:text-slate-400">{{ tool.model }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <BoxComponent>
                <SectionHeader :icon="HammerIcon" title="Gereedschapgegevens"
                    subtitle="Wat het is, waar het ligt, waar het vandaan komt en wanneer het een service nodig heeft." chapter="details" />
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-model="form.name" type="input" label="Naam" :readonly="!canUpdate"
                            :error="form.errors.name" @update="(name) => save({ name })" @revert="form.clearErrors('name')" />
                        <EditableTextField v-model="form.model" type="input" label="Model" :readonly="!canUpdate"
                            placeholder="Geen model" :error="form.errors.model" @update="(model) => save({ model })"
                            @revert="form.clearErrors('model')" />
                        <EditableTextField v-model="form.code" type="input" label="Code" :readonly="!canUpdate"
                            :error="form.errors.code" @update="(code) => save({ code })" @revert="form.clearErrors('code')">
                            <template #display><span class="font-mono">{{ tool.code }}</span></template>
                        </EditableTextField>
                    </div>
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-if="'vehicle' in tool" v-model="form.vehicle_id" type="combobox" label="Voertuig"
                            :readonly="!canUpdate || !vehicles.length" :options="vehicles" indicator="select"
                            :error="form.errors.vehicle_id" @update="(vehicle_id) => save({ vehicle_id })"
                            @revert="form.clearErrors('vehicle_id')">
                            <template #display>
                                <Link v-if="tool.vehicle" :href="`/vehicles/${tool.vehicle.id}`"
                                    class="text-blue-500 hover:underline">{{ tool.vehicle.name }}</Link>
                                <span v-else class="font-normal italic text-gray-400 dark:text-slate-500">Niet in een voertuig</span>
                            </template>
                        </EditableTextField>
                        <EditableTextField v-if="'suppliers' in tool" v-model="form.supplier_id" type="combobox" label="Leverancier"
                            :readonly="!canUpdate || !readsSuppliers" :options="supplierOptions" indicator="select"
                            :has-external-searching="suppliersUseAjax" :searching="supplierSearching" @change="searchSuppliers"
                            :error="form.errors.supplier_id" @update="(supplier_id) => save({ supplier_id })"
                            @revert="form.clearErrors('supplier_id')">
                            <template #display>
                                <Link v-if="supplier" :href="`/suppliers/${supplier.id}`"
                                    class="text-blue-500 hover:underline">{{ supplier.name }}</Link>
                                <span v-else class="font-normal italic text-gray-400 dark:text-slate-500">Geen leverancier</span>
                            </template>
                        </EditableTextField>
                        <EditableTextField v-model="form.next_service_date" type="input" inputType="date"
                            label="Volgende service" :readonly="!canUpdate" clearable placeholder="Geen servicedatum"
                            :error="form.errors.next_service_date" @update="(next_service_date) => save({ next_service_date })"
                            @revert="form.clearErrors('next_service_date')">
                            <template #display><DueDateBadge :date="tool.next_service_date" /></template>
                        </EditableTextField>
                    </div>
                </div>
            </BoxComponent>

            <BoxComponent>
                <ImageUploadComponent :existing="tool.images" :imageable-id="tool.id" imageable-type="\App\Models\Tool" />
            </BoxComponent>
        </div>

        <div class="space-y-6">
            <BoxComponent>
                <SectionHeader :icon="QrCodeIcon" title="QR-code"
                    subtitle="Scan hem met een telefoon om de pagina van dit gereedschap te openen. Het etiket is een PDF van 50 bij 60 mm voor een stickerprinter." chapter="details" />
                <div class="flex flex-col items-center gap-3">
                    <div class="rounded-lg bg-white p-3 ring-1 ring-gray-200 dark:ring-slate-600 [&>svg]:size-48" v-html="qr" />
                    <p class="font-mono text-sm font-semibold">{{ tool.code }}</p>
                    <div class="flex gap-2">
                        <a :href="`/tools/${tool.id}/label`" download
                            class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-xs font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-700">
                            <PrinterIcon class="size-4" /> Etiket (PDF)
                        </a>
                        <a :href="qrDownload" :download="tool.code + '.svg'"
                            class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-xs font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-700">
                            <DownloadIcon class="size-4" /> QR-code (SVG)
                        </a>
                    </div>
                </div>
            </BoxComponent>

            <BoxComponent>
                <SectionHeader :icon="TimelineIcon" title="Tijdlijn"
                    subtitle="Alles wat er met dit gereedschap gebeurd is, op volgorde." chapter="timeline" />
                <TimelineComponent :activities="tool.activities ?? []" subject-type="App\Models\Tool" />
            </BoxComponent>
        </div>
    </div>
</template>

<script setup>
import { computed, watch } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { DownloadIcon, HammerIcon, PrinterIcon, QrCodeIcon, TimelineIcon, TrashIcon } from '@lucide/vue'
import AssistantButton from '@/Components/Assistant/AssistantButton.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue'
import BreadcrumbComponent from '@/Components/UI/BreadcrumbComponent.vue'
import DueDateBadge from '@/Components/UI/DueDateBadge.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import { useComboSearch } from '@/Composables/useComboSearch'
import { hasPermission } from '@/Utilities/Utilities'

const props = defineProps({
    tool: { type: Object, required: true },
    qr: { type: String, required: true },
    vehicles: { type: Array, default: () => [] },
    allSuppliers: { type: Array, default: () => [] },
    suppliersUseAjax: { type: Boolean, default: false },
    readsSuppliers: { type: Boolean, default: false },
})

const canUpdate = hasPermission('tool.update')
const canDelete = hasPermission('tool.delete')

/** A tool comes from one supplier: the first, and only, of its links. */
const supplierOf = (tool) => tool.suppliers?.[0] ?? null
const supplier = computed(() => supplierOf(props.tool))

const { options: supplierOptions, searching: supplierSearching, search: searchSuppliers } =
    useComboSearch('suppliers', supplier.value
        ? [supplier.value, ...props.allSuppliers.filter((option) => option.id !== supplier.value.id)]
        : props.allSuppliers, props.suppliersUseAjax)

const fieldsOf = (tool) => ({
    name: tool.name,
    model: tool.model,
    code: tool.code,
    supplier_id: supplierOf(tool)?.id ?? null,
    vehicle_id: tool.vehicle_id,
    next_service_date: tool.next_service_date,
})

const form = useForm(fieldsOf(props.tool))

watch(() => props.tool, (tool) => {
    form.defaults(fieldsOf(tool))
    form.reset()
})

/** Elk veld slaat alleen zichzelf op: wie het gereedschap intussen elders verplaatste, wordt niet overschreven. */
function save(changes) {
    form.transform(() => changes).patch(`/tools/${props.tool.id}`, { preserveScroll: true })
}

const qrDownload = computed(() => 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(props.qr))

function destroy() {
    if (!confirm('Weet je zeker dat je dit gereedschap wilt verwijderen?')) return
    router.delete(`/tools/${props.tool.id}`)
}
</script>
