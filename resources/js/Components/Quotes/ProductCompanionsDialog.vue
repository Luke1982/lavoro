<template>
    <ModalDialog :open="open" @update:open="(value) => !value && emit('cancel')" max-width-class="sm:max-w-2xl"
        :title="product ? `${nlQuantity(quantity)} × ${product.name}` : ''">
        <p class="mt-1 text-sm text-gray-500 dark:text-slate-400">
            Wat bied je mee aan? De aantallen zijn voor {{ nlQuantity(quantity) }} stuks.
        </p>

        <div v-if="rows.required.length" class="mt-4 flex items-start gap-3 rounded-lg bg-slate-50 dark:bg-slate-800/50 p-3">
            <SwitchComponent v-model="partsInPrice" />
            <div>
                <div class="text-sm font-medium text-gray-900 dark:text-white">Eén totaalprijs</div>
                <div class="text-xs text-gray-500 dark:text-slate-400">
                    <template v-if="partsInPrice">
                        Jij zet de prijs van het product; de verplichte onderdelen staan eronder, zonder eigen prijs.
                    </template>
                    <template v-else>
                        De verplichte onderdelen staan eronder met hun eigen prijs, en tellen op bij de prijs van het product.
                    </template>
                </div>
            </div>
        </div>

        <template v-for="section in shownSections" :key="section.key">
            <h3 class="mt-5 text-xs font-bold text-slate-500 dark:text-slate-300">{{ section.title }}</h3>
            <div class="mt-1 divide-y divide-gray-200 dark:divide-slate-700">
                <div v-for="row in rows[section.key]" :key="row.id" class="flex items-center gap-3 py-2">
                    <SwitchComponent v-if="section.switchable" v-model="row.chosen" />
                    <div class="flex-grow min-w-0">
                        <div class="text-sm font-medium truncate" :class="row.chosen ? '' : 'text-gray-400 dark:text-slate-500'">
                            {{ row.name }}
                        </div>
                        <div class="text-xs text-gray-500 dark:text-slate-400">{{ detailOf(section, row) }}</div>
                    </div>
                    <div v-if="!row.settable" class="w-28 pr-3 text-right text-sm tabular-nums text-gray-700 dark:text-slate-300">
                        {{ nlQuantity(row.quantity) }}
                    </div>
                    <div v-else class="w-28">
                        <TextInput v-model="row.quantity" type="number" :disabled="!row.chosen"
                            :has-error="Boolean(errorFor(section, row))" :error-message="errorFor(section, row)" />
                    </div>
                </div>
            </div>
        </template>

        <div v-if="always.length" class="mt-4 rounded-lavoro-sm bg-slate-50 dark:bg-slate-800/50 p-3">
            <div class="text-xs font-bold text-slate-500 dark:text-slate-300 mb-1">Komt altijd mee</div>
            <div v-for="row in always" :key="row.id" class="flex justify-between text-sm text-slate-600 dark:text-slate-300">
                <span>{{ row.name }}</span>
                <span class="tabular-nums">{{ nlQuantity(row.quantity * quantity) }}{{ row.unit ? ' ' + row.unit : '' }}</span>
            </div>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <button type="button" @click="emit('cancel')"
                class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                Annuleren
            </button>
            <button type="button" @click="confirm" :disabled="processing"
                class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-60">
                Toevoegen aan offerte
            </button>
        </div>
    </ModalDialog>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import { nlCurrency, nlQuantity } from '@/Utilities/Utilities'

/**
 * The question that comes up when a product is offered that brings something along
 * to settle: how its required parts are priced on this quote, how many of a required
 * part whose number is left free (the indoor units of a multi split), which optional
 * parts go along, and which of the standard materials set to be asked or suggested.
 *
 * The required parts are always there. With one total price they are named under the
 * product without a price of their own, and the product's price is whatever is set on
 * it; without, each has its own price and adds to the total. A fixed number is only
 * shown: the server makes it. An optional part starts off, a material set to be asked
 * starts on and a suggested one off; each quantity is the standard per unit (QuoteParts,
 * QuoteMaterials) times the number of units. What always comes along is shown, not
 * asked: the server adds it either way.
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    product: { type: Object, default: null },
    quantity: { type: Number, default: 1 },
    errors: { type: Object, default: () => ({}) },
    processing: { type: Boolean, default: false },
})

const emit = defineEmits(['cancel', 'confirm'])

/** The lists the server reads, with the key that names a row in each. */
const CHOICE_KEYS = { parts: 'part_id', materials: 'default_id' }

/**
 * Per section the list it goes to. Required and optional parts go to the server as one
 * list, in this order, which is how its errors are numbered.
 */
const SECTIONS = [
    { key: 'required', title: 'Verplichte onderdelen', field: 'parts', switchable: false },
    { key: 'optional', title: 'Optionele onderdelen', field: 'parts', switchable: true },
    { key: 'materials', title: 'Materialen', field: 'materials', switchable: true },
]

const parts = computed(() => props.product?.parts ?? [])
const defaults = computed(() => props.product?.defaults ?? [])
const always = computed(() => defaults.value.filter(row => row.prompt === 'always'))
const rows = reactive({ required: [], optional: [], materials: [] })
const partsInPrice = ref(false)
const shownSections = computed(() => SECTIONS.filter(section => rows[section.key].length))

const forUnits = (perUnit) => Math.round(perUnit * props.quantity * 100) / 100

watch(() => [props.open, props.product], () => {
    if (!props.open) return
    partsInPrice.value = false
    rows.required = parts.value
        .filter(part => part.is_required)
        .map(part => ({ ...part, chosen: true, settable: part.flex_quantity, quantity: forUnits(part.quantity) }))
    rows.optional = parts.value
        .filter(part => !part.is_required)
        .map(part => ({ ...part, chosen: false, settable: true, quantity: forUnits(part.quantity) }))
    rows.materials = defaults.value
        .filter(row => row.prompt !== 'always')
        .map(row => ({ ...row, chosen: row.prompt === 'ask', settable: true, quantity: forUnits(row.quantity) }))
}, { immediate: true })

function detailOf(section, row) {
    if (section.key === 'materials') {
        return `${nlCurrency(row.price)}${row.unit ? ' per ' + row.unit : ''} · ${row.prompt === 'ask' ? 'standaard aan' : 'voorstel'}`
    }
    const price = section.key === 'required' && partsInPrice.value ? 'In de totaalprijs' : `${nlCurrency(row.price)} per stuk`

    return price + (row.flex_quantity ? ' · vrij aantal' : '')
}

/** The rows going to one of the server's lists, in the order they are sent: chosen, and with a number to settle. */
const sentTo = (field) => SECTIONS
    .filter(section => section.field === field)
    .flatMap(section => rows[section.key].filter(row => row.chosen && row.settable))

function errorFor(section, row) {
    const index = sentTo(section.field).indexOf(row)
    if (index === -1) return null

    const at = `${section.field}.${index}`

    return props.errors[`${at}.quantity`] ?? props.errors[`${at}.${CHOICE_KEYS[section.field]}`] ?? null
}

function confirm() {
    emit('confirm', {
        ...Object.fromEntries(Object.entries(CHOICE_KEYS).map(([field, key]) => [
            field,
            sentTo(field).map(row => ({ [key]: row.id, quantity: row.quantity })),
        ])),
        parts_in_price: partsInPrice.value,
    })
}
</script>
