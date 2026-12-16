<template>
    <div class="flex items-start justify-between gap-4 mb-6">
        <BreadcrumbComponent :items="[{ label: 'Voertuigen', href: '/vehicles' }, { label: vehicle.name }]" />
        <div class="flex items-center gap-4">
            <AssistantButton />
            <button v-if="canDelete" type="button" @click="destroy" v-tooltip="'Verwijder voertuig'"
                class="flex-none flex items-center justify-center size-10 aspect-square bg-white text-red-600 ring-1 ring-gray-200 rounded-full cursor-pointer hover:bg-gray-50 dark:bg-slate-800 dark:text-red-400 dark:ring-slate-600 dark:hover:bg-slate-700">
                <TrashIcon class="size-5" />
            </button>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row mt-2 mb-4">
        <div class="flex flex-col justify-around flex-grow items-start py-2 sm:py-6 gap-3">
            <h1 class="text-2xl font-bold">{{ [vehicle.brand, vehicle.model].filter(Boolean).join(' ') || 'Voertuig' }}</h1>
            <LicensePlate :plate="vehicle.license_plate" />
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <BoxComponent>
                <SectionHeader :icon="TruckIcon" title="Voertuiggegevens"
                    subtitle="Kenteken, merk, model en APK, en wie erin rijdt. Een nieuw kenteken haalt de rest op bij de RDW." chapter="details" />
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-model="form.license_plate" type="input" label="Kenteken" :readonly="!canUpdate"
                            placeholder="Geen kenteken" :error="form.errors.license_plate"
                            @update="(license_plate) => save({ license_plate })" @revert="form.clearErrors('license_plate')" />
                        <EditableTextField v-model="form.brand" type="combobox" label="Merk" :readonly="!canUpdate"
                            :picker="TextChoicePicker" :options="brands" placeholder="Geen merk" indicator="select"
                            :error="form.errors.brand" @update="pickBrand" @revert="form.clearErrors('brand')" />
                        <EditableTextField v-model="form.model" type="combobox" label="Model" :readonly="!canUpdate"
                            :picker="TextChoicePicker" :options="models" placeholder="Geen model" indicator="select"
                            :error="form.errors.model" @update="(model) => save({ model })" @revert="form.clearErrors('model')" />
                    </div>
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-model="form.apk_expires_on" type="input" inputType="date" label="APK tot"
                            :readonly="!canUpdate" clearable :error="form.errors.apk_expires_on"
                            @update="(apk_expires_on) => save({ apk_expires_on })" @revert="form.clearErrors('apk_expires_on')">
                            <template #display><DueDateBadge :date="vehicle.apk_expires_on" kind="apk" /></template>
                        </EditableTextField>
                        <EditableTextField v-model="form.driver_ids" type="combobox" multiple label="Bestuurders"
                            :readonly="!canUpdate" :options="users" indicator="select" :error="form.errors.driver_ids"
                            @update="(driver_ids) => save({ driver_ids })" @revert="form.clearErrors('driver_ids')">
                            <template #display>
                                <span v-if="vehicle.drivers.length">{{ vehicle.drivers.map(driver => driver.name).join(', ') }}</span>
                                <span v-else class="font-normal italic text-gray-400 dark:text-slate-500">Geen bestuurder</span>
                            </template>
                        </EditableTextField>
                        <div v-if="canUpdate && vehicle.license_plate">
                            <button type="button" :disabled="fetching" @click="fetchFromRegister"
                                class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-2 text-xs font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 cursor-pointer disabled:opacity-50 dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-700">
                                <RefreshCwIcon class="size-4" :class="{ 'animate-spin': fetching }" /> Opnieuw ophalen bij de RDW
                            </button>
                        </div>
                    </div>
                </div>
            </BoxComponent>

            <BoxComponent v-if="tools">
                <SectionHeader :icon="HammerIcon" title="Gereedschap in dit voertuig"
                    subtitle="Wat er in dit voertuig ligt. Kies gereedschap om het hierheen te verplaatsen." chapter="materials" border />
                <ComboBox v-if="canMoveTools" v-model="toolToAdd" :options="otherTools" class="mb-4"
                    placeholder="Kies of typ gereedschap om toe te voegen…" :create-label="canCreateTools ? 'Nieuw gereedschap' : ''"
                    :empty-message="canCreateTools ? 'Er is nog geen ander gereedschap. Typ een naam om het aan te maken.' : 'Er is nog geen ander gereedschap.'"
                    @create="createTool" />
                <p v-if="!tools.length" class="text-sm text-gray-400 italic">Er ligt geen gereedschap in dit voertuig.</p>
                <ul v-else v-auto-animate class="divide-y divide-gray-100 dark:divide-slate-800">
                    <li v-for="tool in tools" :key="tool.id" class="flex items-center gap-4 py-2 text-sm">
                        <Link :href="`/tools/${tool.id}`" class="min-w-0 flex-auto text-blue-500 hover:underline truncate">
                            {{ tool.name }}<span v-if="tool.model" class="text-gray-500 dark:text-slate-400"> · {{ tool.model }}</span>
                        </Link>
                        <span class="font-mono text-xs text-gray-500 dark:text-slate-400">{{ tool.code }}</span>
                        <DueDateBadge :date="tool.next_service_date" />
                        <button v-if="canMoveTools" type="button" v-tooltip="'Uit dit voertuig halen'"
                            :aria-label="'Haal ' + tool.name + ' uit dit voertuig'"
                            class="text-red-400 hover:text-red-600 dark:hover:text-red-400 cursor-pointer" @click="moveTool(tool.id, null)">
                            <LogOutIcon class="size-4" />
                        </button>
                    </li>
                </ul>
            </BoxComponent>

            <BoxComponent v-if="materials">
                <SectionHeader :icon="PackageIcon" title="Materialen in dit voertuig"
                    subtitle="Wat er uit het magazijn is ingeladen. Inladen en uitladen gaat met de scanner op de telefoon." border />
                <p v-if="!materials.length" class="text-sm text-gray-400 italic">Er ligt geen materiaal in dit voertuig.</p>
                <ul v-else v-auto-animate class="divide-y divide-gray-100 dark:divide-slate-800">
                    <li v-for="material in materials" :key="material.id" class="flex items-center gap-4 py-2 text-sm">
                        <Link :href="`/materials/${material.id}`" class="min-w-0 flex-auto text-blue-500 hover:underline truncate">
                            {{ material.name }}
                        </Link>
                        <span v-if="material.code" class="font-mono text-xs text-gray-500 dark:text-slate-400">{{ material.code }}</span>
                        <span class="font-semibold tabular-nums">
                            {{ material.quantity.toLocaleString('nl-NL') }}<span v-if="material.unit" class="font-normal text-gray-500 dark:text-slate-400"> {{ material.unit }}</span>
                        </span>
                    </li>
                </ul>
            </BoxComponent>
        </div>

        <div class="space-y-6">
            <BoxComponent>
                <SectionHeader :icon="TimelineIcon" title="Tijdlijn"
                    subtitle="Alles wat er met dit voertuig gebeurd is, op volgorde." chapter="timeline" />
                <TimelineComponent :activities="vehicle.activities ?? []" subject-type="App\Models\Vehicle" />
            </BoxComponent>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { HammerIcon, LogOutIcon, PackageIcon, RefreshCwIcon, TimelineIcon, TrashIcon, TruckIcon } from '@lucide/vue'
import AssistantButton from '@/Components/Assistant/AssistantButton.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue'
import BreadcrumbComponent from '@/Components/UI/BreadcrumbComponent.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import DueDateBadge from '@/Components/UI/DueDateBadge.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import TextChoicePicker from '@/Components/UI/TextChoicePicker.vue'
import LicensePlate from '@/Components/Vehicles/LicensePlate.vue'
import { hasPermission } from '@/Utilities/Utilities'
import { brandsOf, modelsOf } from '@/Utilities/vehicleCatalog'

const props = defineProps({
    vehicle: { type: Object, required: true },
    tools: { type: Array, default: null },
    materials: { type: Array, default: null },
    otherTools: { type: Array, default: () => [] },
    catalog: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
})

const canUpdate = hasPermission('vehicle.update')
const canDelete = hasPermission('vehicle.delete')
const canMoveTools = hasPermission('tool.update')
const canCreateTools = hasPermission('tool.create')

const fieldsOf = (vehicle) => ({
    license_plate: vehicle.license_plate,
    brand: vehicle.brand,
    model: vehicle.model,
    apk_expires_on: vehicle.apk_expires_on,
    driver_ids: vehicle.drivers.map(driver => driver.id),
})

const form = useForm(fieldsOf(props.vehicle))

/**
 * Wat de server terugstuurt is leidend: na een nieuw kenteken heeft de RDW merk,
 * model en APK ingevuld, en die moeten in het formulier staan voordat iemand
 * het volgende veld opslaat.
 */
watch(() => props.vehicle, (vehicle) => {
    form.defaults(fieldsOf(vehicle))
    form.reset()
})

const brands = computed(() => brandsOf(props.catalog))
const models = computed(() => modelsOf(props.catalog, form.brand))

/** Elk veld slaat alleen zichzelf op, zodat niets wat de server intussen invulde wordt overschreven. */
function save(changes) {
    form.transform(() => changes).patch(`/vehicles/${props.vehicle.id}`, { preserveScroll: true })
}

/** Een ander merk maakt het model leeg: een Crafter van Renault bestaat niet. */
function pickBrand(brand) {
    form.model = null
    save({ brand, model: null })
}

const fetching = ref(false)

function fetchFromRegister() {
    router.post(`/vehicles/${props.vehicle.id}/register`, {}, {
        preserveScroll: true,
        onStart: () => { fetching.value = true },
        onFinish: () => { fetching.value = false },
    })
}

const toolToAdd = ref(null)

watch(toolToAdd, (id) => {
    if (id === null) return
    moveTool(id, props.vehicle.id)
    toolToAdd.value = null
})

/** Gereedschap verplaatsen is het gereedschap wijzigen: het ligt in één voertuig tegelijk. */
function moveTool(id, vehicleId) {
    router.patch(`/tools/${id}`, { vehicle_id: vehicleId }, { preserveScroll: true })
}

/** Nieuw gereedschap komt meteen in dit voertuig; op zijn eigen pagina vul je de rest in en druk je het etiket af. */
function createTool(name) {
    router.post('/tools', { name, vehicle_id: props.vehicle.id })
}

function destroy() {
    if (!confirm('Weet je zeker dat je dit voertuig wilt verwijderen? Het gereedschap erin blijft bestaan, zonder voertuig.')) return
    router.delete(`/vehicles/${props.vehicle.id}`)
}
</script>
