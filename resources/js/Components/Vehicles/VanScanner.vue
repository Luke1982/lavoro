<template>
    <BarcodeScanner :open="open" title="Inladen of uitladen" :message="message"
        @update:open="emit('update:open', $event)" @detected="lookUp">
        <Transition v-bind="fadeUp" mode="out-in">
            <div v-if="!chosen && hits.length" key="hits" class="flex flex-col gap-2">
                <button v-for="hit in hits" :key="hit.kind + hit.item.id" type="button" @click="choose(hit)"
                    class="flex w-full items-center gap-3 rounded-md border border-gray-200 px-3 py-2 text-left transition-colors hover:border-lavoro-blue hover:bg-lavoro-blue/5 dark:border-slate-600">
                    <component :is="hit.kind === 'tool' ? WrenchIcon : PackageIcon" class="size-5 shrink-0 text-gray-400" />
                    <span class="min-w-0">
                        <span class="block truncate text-sm text-gray-900 dark:text-slate-100">{{ hit.item.name }}</span>
                        <span class="block text-xs text-gray-500 dark:text-slate-400">{{ hitDetail(hit) }}</span>
                    </span>
                </button>
            </div>

            <form v-else-if="chosen" key="move" class="flex flex-col gap-4" @submit.prevent="move">
                <div class="flex items-center gap-3">
                    <component :is="chosen.kind === 'tool' ? WrenchIcon : PackageIcon" class="size-6 shrink-0 text-lavoro-blue" />
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-gray-900 dark:text-slate-100">{{ chosen.item.name }}</p>
                        <p class="text-xs text-gray-500 dark:text-slate-400">{{ chosen.item.code }}</p>
                    </div>
                </div>

                <div v-if="vehicles.length > 1" class="flex flex-wrap gap-2">
                    <button v-for="vehicle in vehicles" :key="vehicle.id" type="button" @click="toggleVehicle(vehicle.id)"
                        class="rounded-full border px-3 py-1.5 text-xs transition-colors"
                        :class="vehicleId === vehicle.id
                            ? 'border-lavoro-blue bg-lavoro-blue text-white'
                            : 'border-gray-200 text-gray-700 hover:border-lavoro-blue dark:border-slate-600 dark:text-slate-200'">
                        {{ vehicle.name }}
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <button v-for="tile in tiles" :key="tile.direction" type="button" :disabled="tile.disabled"
                        @click="toggleDirection(tile.direction)"
                        class="flex flex-col items-center gap-2 rounded-lavoro-sm border-2 px-3 py-4 text-center transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-40"
                        :class="direction === tile.direction
                            ? 'scale-[1.02] border-lavoro-blue bg-lavoro-blue/10 shadow-md'
                            : 'border-gray-200 hover:border-lavoro-blue/60 dark:border-slate-600'">
                        <span class="flex items-center gap-1.5 text-lavoro-blue">
                            <component :is="tile.from" class="size-7" />
                            <ArrowRightIcon class="size-4" />
                            <component :is="tile.to" class="size-7" />
                        </span>
                        <span class="text-sm font-semibold text-gray-900 dark:text-slate-100">{{ tile.label }}</span>
                        <span class="text-xs text-gray-500 dark:text-slate-400">{{ tile.detail }}</span>
                    </button>
                </div>

                <div v-if="chosen.kind === 'material'" class="flex items-center justify-center gap-3">
                    <button type="button" aria-label="Eén minder" @click="step(-1)"
                        class="flex size-11 items-center justify-center rounded-full border border-gray-300 text-gray-700 dark:border-slate-600 dark:text-slate-200">
                        <MinusIcon class="size-5" />
                    </button>
                    <input v-model.number="quantity" type="number" inputmode="decimal" min="0" step="any" aria-label="Aantal"
                        class="w-24 rounded-md border-gray-300 text-center text-lg font-semibold dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100" />
                    <button type="button" aria-label="Eén meer" @click="step(1)"
                        class="flex size-11 items-center justify-center rounded-full border border-gray-300 text-gray-700 dark:border-slate-600 dark:text-slate-200">
                        <PlusIcon class="size-5" />
                    </button>
                </div>

                <Transition v-bind="fadeUp">
                    <p v-if="error" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
                </Transition>

                <button type="submit" :disabled="!direction || !vehicleId || busy"
                    class="rounded-md bg-lavoro-blue px-4 py-3 text-sm font-semibold text-white transition-opacity disabled:opacity-40">
                    {{ submitLabel }}
                </button>
            </form>
        </Transition>
    </BarcodeScanner>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import {
    ArrowRight as ArrowRightIcon,
    Minus as MinusIcon,
    Package as PackageIcon,
    Plus as PlusIcon,
    Truck as TruckIcon,
    Warehouse as WarehouseIcon,
    Wrench as WrenchIcon,
} from '@lucide/vue'
import BarcodeScanner from '@/Components/UI/BarcodeScanner.vue'
import { fadeUp } from '@/Utilities/transitions.js'
import { showSuccess } from '@/Utilities/notification.js'
import { requestFailureMessage } from '@/Utilities/requestFailure.js'

/**
 * Moving materials and tools between the warehouse and your own vehicle by
 * scanning them: a material's article code, or the QR code on a tool. Two tiles
 * ask which way it goes, and for a material how many.
 *
 * Built for loading a vehicle with a pile of things: the camera stays open after
 * each move, the chosen direction stays for the next code, and scanning the same
 * material again counts one more.
 */
const props = defineProps({
    open: { type: Boolean, required: true },
})

const emit = defineEmits(['update:open'])

const message = ref('')
const hits = ref([])
const chosen = ref(null)
const vehicles = ref([])
const vehicleId = ref(null)
const direction = ref(null)
const quantity = ref(1)
const error = ref('')
const busy = ref(false)

let lookupCount = 0

watch(() => props.open, (opened) => {
    lookupCount++
    if (!opened) return

    message.value = ''
    hits.value = []
    chosen.value = null
    direction.value = null
    error.value = ''
})

const number = (value) => Number(value ?? 0).toLocaleString('nl-NL')

const vehicleName = computed(() => vehicles.value.find((vehicle) => vehicle.id === vehicleId.value)?.name ?? 'het voertuig')

const inVehicle = computed(() => Number(chosen.value?.item.in_vehicles?.[vehicleId.value] ?? 0))

/** Both directions, each with where it stands now; a tool cannot go where it already is. */
const tiles = computed(() => {
    const item = chosen.value?.item
    if (!item) return []

    if (chosen.value.kind === 'tool') {
        const here = item.vehicle_id === vehicleId.value

        return [
            { direction: 'in', from: WarehouseIcon, to: TruckIcon, label: 'Inladen', disabled: here,
                detail: here ? 'Ligt al in ' + vehicleName.value : (item.vehicle_name ? 'Ligt nu in ' + item.vehicle_name : 'Ligt nu in het magazijn') },
            { direction: 'out', from: TruckIcon, to: WarehouseIcon, label: 'Uitladen', disabled: !here,
                detail: here ? 'Terug naar het magazijn' : 'Ligt niet in ' + vehicleName.value },
        ]
    }

    return [
        { direction: 'in', from: WarehouseIcon, to: TruckIcon, label: 'Inladen', disabled: false,
            detail: number(item.stock) + ' in het magazijn' },
        { direction: 'out', from: TruckIcon, to: WarehouseIcon, label: 'Uitladen', disabled: inVehicle.value <= 0,
            detail: number(inVehicle.value) + ' in ' + vehicleName.value },
    ]
})

const submitLabel = computed(() => {
    if (!direction.value) return 'Kies inladen of uitladen'
    const what = chosen.value.kind === 'material' ? number(quantity.value) + ' × ' : ''

    return (direction.value === 'in' ? 'Inladen: ' : 'Uitladen: ') + what + chosen.value.item.name
})

const hitDetail = (hit) => hit.kind === 'tool'
    ? 'Gereedschap · ' + (hit.item.vehicle_name ?? 'magazijn')
    : hit.item.matched_on + ' · ' + number(hit.item.stock) + ' in het magazijn'

/** Clicking the chosen tile again lets go of it. */
const toggleDirection = (value) => { direction.value = direction.value === value ? null : value }
const toggleVehicle = (id) => { vehicleId.value = vehicleId.value === id ? null : id }

const step = (change) => { quantity.value = Math.max(1, Number(quantity.value || 0) + change) }

async function lookUp(code) {
    if (chosen.value?.kind === 'material' && [chosen.value.item.code, chosen.value.code].includes(code)) {
        step(1)
        return
    }

    const mine = ++lookupCount
    message.value = 'Zoeken naar ' + code + '…'

    let found
    try {
        found = (await axios.get('/vehicle-load/lookup', { params: { code } })).data
    } catch (failure) {
        if (mine === lookupCount) {
            message.value = failure.response
                ? requestFailureMessage(failure, 'Opzoeken lukte niet')
                : 'Geen verbinding. Inladen en uitladen werkt alleen met internet.'
        }
        return
    }
    if (mine !== lookupCount) return

    vehicles.value = found.vehicles
    if (!found.vehicles.some((vehicle) => vehicle.id === vehicleId.value)) vehicleId.value = found.vehicles[0]?.id ?? null

    const all = [
        ...found.tools.map((item) => ({ kind: 'tool', item, code })),
        ...found.materials.map((item) => ({ kind: 'material', item, code })),
    ]

    message.value = all.length ? '' : 'Geen materiaal of gereedschap met code ' + code + '.'
    hits.value = all
    chosen.value = null
    if (all.length === 1) choose(all[0])
}

function choose(hit) {
    chosen.value = hit
    quantity.value = 1
    error.value = ''
    if (tiles.value.find((tile) => tile.direction === direction.value)?.disabled) direction.value = null
}

async function move() {
    const { kind, item } = chosen.value
    const url = '/vehicles/' + vehicleId.value + (kind === 'tool' ? '/tools/' : '/materials/') + item.id + '/move'
    const data = kind === 'tool' ? { direction: direction.value } : { direction: direction.value, quantity: quantity.value }

    busy.value = true
    error.value = ''
    try {
        const answer = (await axios.post(url, data)).data
        showSuccess(answer.message)
        hits.value = []
        chosen.value = null
    } catch (failure) {
        error.value = requestFailureMessage(failure, 'Dat lukte niet')
    } finally {
        busy.value = false
    }
}
</script>
