<template>
    <form class="flex flex-col gap-4" @submit.prevent="move">
        <div class="flex items-center gap-3">
            <component :is="hit.kind === 'tool' ? WrenchIcon : PackageIcon" class="size-6 shrink-0 text-lavoro-blue" />
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-gray-900 dark:text-slate-100">{{ hit.item.name }}</p>
                <p class="text-xs text-gray-500 dark:text-slate-400">{{ hit.item.code }}</p>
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
            <ScanTile v-for="tile in tiles" :key="tile.direction" :chosen="direction === tile.direction"
                :disabled="tile.disabled" :label="tile.label" :detail="tile.detail" @click="toggleDirection(tile.direction)">
                <component :is="tile.from" class="size-7" />
                <ArrowRightIcon class="size-4" />
                <component :is="tile.to" class="size-7" />
            </ScanTile>
        </div>

        <MaterialUnitChoice v-if="hit.kind === 'material'" v-model="unitId" :material="stockMaterial" class="text-center" />

        <div v-if="hit.kind === 'material'" class="flex items-center justify-center gap-3">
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

        <button type="submit" :disabled="!direction || !vehicleId || busy || needsUnit"
            class="rounded-md bg-lavoro-blue px-4 py-3 text-sm font-semibold text-white transition-opacity disabled:opacity-40">
            {{ submitLabel }}
        </button>
    </form>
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
import ScanTile from '@/Components/Scanner/ScanTile.vue'
import MaterialUnitChoice from '@/Components/Materials/MaterialUnitChoice.vue'
import { countsStock, unitName } from '@/Utilities/materialUnits.js'
import { fadeUp } from '@/Utilities/transitions.js'
import { showSuccess } from '@/Utilities/notification.js'
import { requestFailureMessage } from '@/Utilities/requestFailure.js'

/**
 * A scanned material or tool, moved between the warehouse and your own
 * vehicle: two tiles ask which way it goes, and for a material how many.
 *
 * The vehicle, the direction and the count belong to the scanner around it
 * (v-model), so they stay for the next code: loading a pile of things is one
 * tap per scan, and scanning the same material again counts one more.
 */
const props = defineProps({
    hit: { type: Object, required: true },
    vehicles: { type: Array, required: true },
})

const emit = defineEmits(['moved'])

const vehicleId = defineModel('vehicleId', { type: Number, default: null })
const direction = defineModel('direction', { type: String, default: null })
const quantity = defineModel('quantity', { type: [Number, String], default: 1 })

const error = ref('')
const busy = ref(false)

const number = (value) => Number(value ?? 0).toLocaleString('nl-NL')

const vehicleName = computed(() => props.vehicles.find((vehicle) => vehicle.id === vehicleId.value)?.name ?? 'het voertuig')

const inVehicle = computed(() => Number(props.hit.item.in_vehicles?.[vehicleId.value] ?? 0))

/** Both directions, each with where it stands now; a tool cannot go where it already is. */
const tiles = computed(() => {
    const item = props.hit.item

    if (props.hit.kind === 'tool') {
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

/** A direction this item cannot go lets go of the tile, so the button never offers it. */
watch(tiles, (shown) => {
    if (shown.find((tile) => tile.direction === direction.value)?.disabled) direction.value = null
}, { immediate: true })

/**
 * The material as far as its stock moves: a unit that does not say what it holds
 * moves nothing, so it is not offered here.
 */
const stockMaterial = computed(() => ({ ...props.hit.item, units: (props.hit.item.units ?? []).filter(countsStock) }))

/** The unit a material moves in: undefined until chosen, for a material with more than its own. */
const unitId = ref(undefined)
const needsUnit = computed(() => props.hit.kind === 'material' && stockMaterial.value.units.length > 0 && unitId.value === undefined)
const chosenUnitName = computed(() => unitName(props.hit.item, unitId.value))

watch(() => props.hit.item?.id, () => { unitId.value = undefined })
watch(() => props.hit, () => { error.value = '' })

const submitLabel = computed(() => {
    if (!direction.value) return 'Kies inladen of uitladen'
    const what = props.hit.kind === 'material' ? number(quantity.value) + ' ' + (chosenUnitName.value || '×') + ' ' : ''

    return (direction.value === 'in' ? 'Inladen: ' : 'Uitladen: ') + what + props.hit.item.name
})

/** Clicking the chosen tile or vehicle again lets go of it. */
const toggleDirection = (value) => { direction.value = direction.value === value ? null : value }
const toggleVehicle = (id) => { vehicleId.value = vehicleId.value === id ? null : id }

const step = (change) => { quantity.value = Math.max(1, Number(quantity.value || 0) + change) }

async function move() {
    const { kind, item } = props.hit
    const url = '/vehicles/' + vehicleId.value + (kind === 'tool' ? '/tools/' : '/materials/') + item.id + '/move'
    const data = kind === 'tool'
        ? { direction: direction.value }
        : { direction: direction.value, quantity: quantity.value, material_unit_id: unitId.value ?? null }

    busy.value = true
    error.value = ''
    try {
        const answer = (await axios.post(url, data)).data
        showSuccess(answer.message)
        emit('moved')
    } catch (failure) {
        error.value = requestFailureMessage(failure, 'Dat lukte niet')
    } finally {
        busy.value = false
    }
}
</script>
