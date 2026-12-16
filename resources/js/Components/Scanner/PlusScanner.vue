<template>
    <BarcodeScanner :open="open" title="Scannen" :message="message"
        @update:open="emit('update:open', $event)" @detected="lookUp">
        <Transition v-bind="fadeUp" mode="out-in">
            <div v-if="!chosen && hits.length" key="hits" class="flex flex-col gap-2">
                <button v-for="hit in hits" :key="hit.kind + hit.item.id" type="button" @click="choose(hit)"
                    class="flex w-full items-center gap-3 rounded-md border border-gray-200 px-3 py-2 text-left transition-colors hover:border-lavoro-blue hover:bg-lavoro-blue/5 dark:border-slate-600">
                    <component :is="ICONS[hit.kind]" class="size-5 shrink-0 text-gray-400" />
                    <span class="min-w-0">
                        <span class="block truncate text-sm text-gray-900 dark:text-slate-100">{{ hit.item.name }}</span>
                        <span class="block text-xs text-gray-500 dark:text-slate-400">{{ hitDetail(hit) }}</span>
                    </span>
                </button>
            </div>

            <ProductChoice v-else-if="chosen?.kind === 'product'" :key="'product' + chosen.item.id" :product="chosen.item" @go="go" />

            <VehicleMoveForm v-else-if="chosen" :key="'move' + chosen.kind" :hit="chosen" :vehicles="vehicles"
                v-model:vehicle-id="vehicleId" v-model:direction="direction" v-model:quantity="quantity" @moved="reset" />
        </Transition>
    </BarcodeScanner>
</template>

<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'
import { router } from '@inertiajs/vue3'
import { Box as BoxIcon, Package as PackageIcon, Wrench as WrenchIcon } from '@lucide/vue'
import BarcodeScanner from '@/Components/UI/BarcodeScanner.vue'
import ProductChoice from '@/Components/Scanner/ProductChoice.vue'
import VehicleMoveForm from '@/Components/Scanner/VehicleMoveForm.vue'
import { fadeUp } from '@/Utilities/transitions.js'
import { requestFailureMessage } from '@/Utilities/requestFailure.js'
import { findProductsByCode, syncProducts } from '@/Offline/products.js'

/**
 * The scanner behind the plus button. A product opens its page, or, when one
 * of your open tasks delivers it, asks whether you want to go to that task.
 * A material or a tool, for whoever drives a vehicle, is loaded into it or
 * taken out (VehicleMoveForm).
 *
 * The server says what a code is (ScanController). Without a connection the
 * phone's own product list answers (Offline/products.js); loading and
 * unloading wait for internet.
 */
const props = defineProps({
    open: { type: Boolean, required: true },
})

const emit = defineEmits(['update:open'])

const ICONS = { product: BoxIcon, material: PackageIcon, tool: WrenchIcon }

const message = ref('')
const hits = ref([])
const chosen = ref(null)
const vehicles = ref([])
const vehicleId = ref(null)
const direction = ref(null)
const quantity = ref(1)

let lookupCount = 0

/** A lookup still under way when the scanner closes shows nothing; the next opening starts empty. */
watch(() => props.open, (opened) => {
    lookupCount++
    if (!opened) return

    message.value = ''
    reset()
    direction.value = null
    syncProducts()
})

const number = (value) => Number(value ?? 0).toLocaleString('nl-NL')

function hitDetail({ kind, item }) {
    if (kind === 'tool') return 'Gereedschap · ' + (item.vehicle_name ?? 'magazijn')
    if (kind === 'material') return item.matched_on + ' · ' + number(item.stock) + ' in het magazijn'

    return item.matched_on + (item.deliveries.length ? ' · op ' + item.deliveries.map((delivery) => delivery.service_order).join(', ') : '')
}

function reset() {
    hits.value = []
    chosen.value = null
}

async function lookUp(code) {
    if (chosen.value?.kind === 'material' && [chosen.value.item.code, chosen.value.code].includes(code)) {
        quantity.value = Number(quantity.value || 0) + 1
        return
    }

    const mine = ++lookupCount
    message.value = 'Zoeken naar ' + code + '…'

    const found = await ask(code)
    if (mine !== lookupCount) return

    if (found.refused) {
        message.value = found.refused
        return
    }

    vehicles.value = found.vehicles
    if (!found.vehicles.some((vehicle) => vehicle.id === vehicleId.value)) vehicleId.value = found.vehicles[0]?.id ?? null

    const all = [
        ...found.products.map((item) => ({ kind: 'product', item, code })),
        ...found.tools.map((item) => ({ kind: 'tool', item, code })),
        ...found.materials.map((item) => ({ kind: 'material', item, code })),
    ]

    message.value = all.length ? '' : 'Niets gevonden met code ' + code + '.'
    hits.value = all
    chosen.value = null
    if (all.length === 1) choose(all[0])
}

/** What the server says the code is, or without a connection what the phone knows of products. */
async function ask(code) {
    try {
        return (await axios.get('/scan/lookup', { params: { code } })).data
    } catch (failure) {
        if (failure.response) return { refused: requestFailureMessage(failure, 'Opzoeken lukte niet') }
    }

    const products = await findProductsByCode(code)
    if (products === null) return { refused: 'Geen verbinding, en de productlijst staat nog niet op dit toestel.' }
    if (!products.length) return { refused: 'Geen product met code ' + code + ' op dit toestel. Materiaal en gereedschap inladen werkt alleen met internet.' }

    return { vehicles: [], materials: [], tools: [], products }
}

function choose(hit) {
    if (hit.kind === 'product' && !hit.item.deliveries.length) {
        if (hit.item.can_open) go('/products/' + hit.item.id)
        else message.value = hit.item.name + ' staat op geen van je open taken.'
        return
    }

    chosen.value = hit
    quantity.value = 1
}

function go(address) {
    emit('update:open', false)
    router.visit(address)
}
</script>
