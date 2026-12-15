<template>
    <IndexHeaderComponent title="Voertuigen" subtitle="De auto's en bussen van het bedrijf, en wie erin rijdt"
        add-label="Nieuw voertuig" search-placeholder="Zoek op kenteken, merk, model of bestuurder..."
        search-url="/vehicles" :can-add="canCreate" @add="showNew = true" />

    <PaginationComponent v-if="(vehicles.links || []).length" :paginator="vehicles" :params="{ search: searchParam }"
        class="border-b border-gray-200 dark:border-slate-700/60" />
    <div class="bg-white dark:bg-slate-900 ring-1 ring-gray-200 dark:ring-slate-700/60 sm:rounded-lg overflow-hidden">
        <ul v-if="vehicles.data.length" role="list" class="divide-y divide-gray-100 dark:divide-slate-800/70">
            <li v-for="vehicle in vehicles.data" :key="vehicle.id">
                <Link :href="`/vehicles/${vehicle.id}`"
                    class="group grid w-full grid-cols-[minmax(0,1fr)_24px] sm:grid-cols-[minmax(0,1fr)_220px_120px_110px_20px] items-start sm:items-center gap-y-2 sm:gap-y-0 gap-x-6 px-4 py-5 hover:bg-gray-50 dark:hover:bg-slate-800/60 focus-visible:outline-none transition even:bg-gray-50 even:dark:bg-slate-800/40">
                    <div class="flex min-w-0 items-center gap-x-4 col-start-1 row-start-1">
                        <span
                            class="size-12 flex-none rounded-full bg-gray-200 dark:bg-slate-700 ring-1 ring-gray-300 dark:ring-slate-600 flex items-center justify-center text-gray-600 dark:text-slate-200">
                            <TruckIcon class="size-5" />
                        </span>
                        <div class="min-w-0 flex-auto">
                            <p class="text-sm font-semibold leading-6 text-gray-900 dark:text-slate-100 group-hover:underline">
                                {{ makeOf(vehicle) }}
                            </p>
                            <p class="mt-1">
                                <LicensePlate :plate="vehicle.license_plate" />
                            </p>
                        </div>
                    </div>
                    <div class="col-start-1 row-start-2 sm:col-start-2 sm:row-start-1 pl-16 sm:pl-0 text-sm text-gray-700 dark:text-slate-300">
                        <span v-if="vehicle.drivers.length">{{ vehicle.drivers.map(driver => driver.name).join(', ') }}</span>
                        <span v-else class="text-xs italic text-gray-400 dark:text-slate-500">Geen bestuurder</span>
                    </div>
                    <div class="hidden sm:block text-xs text-gray-500 dark:text-slate-400">
                        {{ vehicle.tools_count === 1 ? '1 gereedschap' : vehicle.tools_count + ' gereedschappen' }}
                    </div>
                    <div class="hidden sm:block">
                        <DueDateBadge :date="vehicle.apk_expires_on" kind="apk" />
                    </div>
                    <div class="flex justify-end col-start-2 sm:col-start-5 row-span-2 sm:row-span-1 self-center">
                        <ChevronRightIcon class="size-5 text-gray-400 dark:text-slate-500 group-hover:text-gray-500 dark:group-hover:text-slate-400"
                            aria-hidden="true" />
                    </div>
                </Link>
            </li>
        </ul>
        <div v-else class="p-6 text-center text-gray-400">
            <TruckIcon class="h-12 w-12 mx-auto mb-3" />
            <p class="text-sm">{{ searchParam ? 'Geen voertuigen gevonden' : 'Nog geen voertuigen' }}</p>
        </div>
    </div>
    <PaginationComponent v-if="(vehicles.links || []).length" :paginator="vehicles" :params="{ search: searchParam }"
        class="border-t border-gray-200 dark:border-slate-700/60" />

    <DrawerComponent v-if="canCreate" v-model="showNew" title="Nieuw voertuig"
        subtitle="Met alleen een kenteken haalt Lavoro merk, model en APK-datum op bij de RDW. Wat je zelf invult, blijft staan." @closed="resetForm">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Kenteken</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.license_plate" placeholder="bijv. VX-123-B"
                        :hasError="Boolean(newForm.errors.license_plate)" :errorMessage="newForm.errors.license_plate" />
                    <Transition enter-active-class="transition duration-200" enter-from-class="opacity-0 -translate-y-1"
                        leave-active-class="transition duration-150" leave-to-class="opacity-0">
                        <p v-if="registerNote" class="mt-1.5 flex items-center gap-1.5 text-xs text-gray-500 dark:text-slate-400">
                            <LoaderCircleIcon v-if="lookingUp" class="size-3.5 animate-spin" />{{ registerNote }}
                        </p>
                    </Transition>
                </div>
            </div>
            <VehicleMakeFields v-model:brand="newForm.brand" v-model:model="newForm.model" :catalog="catalog"
                :errors="newForm.errors" />
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">APK tot</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.apk_expires_on" type="date"
                        :hasError="Boolean(newForm.errors.apk_expires_on)" :errorMessage="newForm.errors.apk_expires_on" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Bestuurders</label>
                <div class="sm:col-span-2">
                    <ComboBox v-model="newForm.driver_ids" :options="users" multiple placeholder="Kies gebruikers…"
                        :has-error="Boolean(newForm.errors.driver_ids)" :error-message="newForm.errors.driver_ids" />
                </div>
            </div>
        </div>
        <template #footer>
            <DrawerFooter label="Aanmaken" :processing="newForm.processing" @cancel="showNew = false" @submit="submitNew" />
        </template>
    </DrawerComponent>
</template>

<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'
import { Link, useForm } from '@inertiajs/vue3'
import { ChevronRightIcon } from '@heroicons/vue/24/outline'
import { LoaderCircleIcon, TruckIcon } from '@lucide/vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerFooter from '@/Components/UI/DrawerFooter.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import DueDateBadge from '@/Components/UI/DueDateBadge.vue'
import LicensePlate from '@/Components/Vehicles/LicensePlate.vue'
import VehicleMakeFields from '@/Components/Vehicles/VehicleMakeFields.vue'
import { hasPermission } from '@/Utilities/Utilities'

defineProps({
    vehicles: { type: Object, required: true },
    catalog: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
})

const canCreate = hasPermission('vehicle.create')

const searchParam = typeof window !== 'undefined'
    ? new URLSearchParams(window.location.search).get('search') || ''
    : ''

const makeOf = (vehicle) => [vehicle.brand, vehicle.model].filter(Boolean).join(' ') || 'Onbekend merk'

const showNew = ref(false)
const newForm = useForm({ license_plate: '', brand: null, model: null, apk_expires_on: null, driver_ids: [] })

/** Het formulier wordt pas leeggemaakt als de lade dicht is, niet terwijl hij wegschuift. */
function resetForm() {
    newForm.reset()
    newForm.clearErrors()
    registerNote.value = ''
}

const lookingUp = ref(false)
const registerNote = ref('')
let lookupTimer = null
let lookupCount = 0

/**
 * Zodra er een heel kenteken staat, vraagt Lavoro de RDW wat het is en vult
 * merk, model en APK-datum in, voor zover die nog leeg zijn.
 */
watch(() => newForm.license_plate, (plate) => {
    clearTimeout(lookupTimer)
    const bare = (plate ?? '').replace(/[^a-z0-9]/gi, '')
    if (bare.length !== 6) {
        lookingUp.value = false
        registerNote.value = ''
        return
    }
    lookupTimer = setTimeout(() => lookUp(bare), 300)
})

async function lookUp(plate) {
    const mine = ++lookupCount
    lookingUp.value = true
    registerNote.value = 'Opzoeken bij de RDW…'
    try {
        const { data } = await axios.get('/vehicle-register', { params: { license_plate: plate } })
        if (mine !== lookupCount) return
        if (!data.found) {
            registerNote.value = data.unavailable
                ? 'De RDW is nu niet bereikbaar; Lavoro probeert het na het aanmaken opnieuw.'
                : 'De RDW kent dit kenteken niet.'
            return
        }
        newForm.brand ||= data.brand ?? null
        newForm.model ||= data.model ?? null
        newForm.apk_expires_on ||= data.apk_expires_on ?? null
        registerNote.value = 'Opgehaald bij de RDW: ' + [data.brand, data.model].filter(Boolean).join(' ')
    } catch {
        if (mine === lookupCount) registerNote.value = ''
    } finally {
        if (mine === lookupCount) lookingUp.value = false
    }
}

function submitNew() {
    newForm.post('/vehicles', { onSuccess: () => { showNew.value = false } })
}
</script>
