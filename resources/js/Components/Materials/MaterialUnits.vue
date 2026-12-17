<template>
    <BoxComponent data-tour="material.units">
        <SectionHeader :icon="RulerIcon" title="Eenheden" chapter="units"
            :subtitle="`Waarin je dit materiaal ook gebruikt en verkoopt. De voorraad blijft in ${base} geteld.`">
            <template v-if="canUpdate" #actions>
                <button type="button" @click="adding = !adding" data-tour="material.units.add"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-white bg-lavoro-blue hover:bg-lavoro-blue/90 rounded-md transition-colors">
                    <PlusIcon class="size-4" />
                    <span class="hidden sm:inline">Eenheid toevoegen</span>
                </button>
            </template>
        </SectionHeader>

        <div v-auto-animate>
            <div v-if="adding && canUpdate"
                class="mb-4 p-0 sm:p-4 sm:border rounded-lavoro-sm border-gray-200/70 dark:border-slate-700 dark:bg-slate-800/50">
                <div class="grid gap-3 md:grid-cols-[1fr_1fr_1fr_auto] md:gap-y-0">
                    <div :class="field">
                        <span :class="label">Eenheid</span>
                        <ComboBox v-model="form.material_usage_unit_id" :options="addable" placeholder="Kies er een"
                            :has-error="Boolean(form.errors.material_usage_unit_id)"
                            :error-message="form.errors.material_usage_unit_id" />
                    </div>
                    <div :class="field">
                        <span :class="label">{{ howMany }}</span>
                        <TextInput v-model="form.factor" type="number" step="any" :min="0"
                            placeholder="Leeg als je het niet weet"
                            :has-error="Boolean(form.errors.factor)" :error-message="form.errors.factor" />
                    </div>
                    <div :class="field">
                        <span :class="label">{{ picked ? `Verkoopprijs per ${picked}` : 'Verkoopprijs' }}</span>
                        <TextInput v-model="form.price" type="number" step="0.01" :min="0"
                            :placeholder="form.factor ? `Leeg: ${nlCurrency(defaultPrice(form.factor))}` : 'Vul een prijs in'"
                            :has-error="Boolean(form.errors.price)" :error-message="form.errors.price" />
                    </div>
                    <button type="button" @click="add" :disabled="!canAdd" :class="[
                        'md:col-start-4 md:row-start-2 md:self-start px-4 py-2 rounded-md text-sm font-medium transition-colors',
                        canAdd
                            ? 'bg-lavoro-blue text-white hover:bg-lavoro-blue/90 cursor-pointer'
                            : 'bg-gray-300 dark:bg-slate-700 text-gray-500 dark:text-slate-400 cursor-not-allowed',
                    ]">
                        Toevoegen
                    </button>
                </div>
                <p v-if="picked && !form.factor" :class="warning" class="mt-3">
                    <TriangleAlertIcon class="size-4 shrink-0 mt-0.5" />
                    Weet je niet hoeveel {{ base }} er in een {{ picked }} gaat? Dan blijft de voorraad gelijk als iemand dit
                    materiaal per {{ picked }} boekt. Vul dan wel zelf een verkoopprijs per {{ picked }} in: die kan Lavoro niet
                    uitrekenen.
                </p>
            </div>
        </div>

        <div v-if="units.length" class="border-1 rounded-lavoro-sm border-gray-200/70 dark:border-slate-700/70">
            <div :class="columns"
                class="hidden md:grid text-xs font-bold uppercase tracking-wide text-slate-400 dark:text-slate-400 border-b border-gray-200/70 bg-gray-50/60 dark:bg-slate-800/40 pt-3 pb-4 dark:border-slate-700 mb-1">
                <div class="pl-3">Eenheid</div>
                <div>Inhoud</div>
                <div>Verkoopprijs</div>
                <div v-if="canUpdate" class="text-right pr-2">Acties</div>
            </div>

            <div v-auto-animate>
                <div v-for="unit in units" :key="unit.id" :class="columns"
                    class="relative grid grid-cols-12 pt-8 pb-3 md:py-3 items-center border-b border-gray-100 dark:border-slate-800 last:border-b-0 px-3 sm:px-1">
                    <div class="col-span-12 md:col-span-1 sm:pl-3 md:pr-4 font-semibold text-sm text-gray-900 dark:text-slate-100">
                        1 {{ lower(unit.name) }}
                    </div>

                    <div class="col-span-6 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Inhoud</span>
                        <EditableTextField input-type="number" :model-value="unit.factor" :readonly="!canUpdate" :bordered="false"
                            :error="errors[unit.id]?.factor ?? ''" class="pt-2"
                            @update="value => save(unit, { factor: value === '' ? null : value })" @revert="clearErrors(unit)">
                            <template #display>
                                <span v-if="countsStock(unit)" class="text-sm">{{ unitContents(unit, base) }}</span>
                                <span v-else :class="warning">
                                    <TriangleAlertIcon class="size-4 shrink-0 mt-0.5" />
                                    <span>Onbekend<span class="block text-xs font-normal">Telt niet mee in de voorraad</span></span>
                                </span>
                            </template>
                        </EditableTextField>
                    </div>

                    <div class="col-span-6 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Verkoopprijs</span>
                        <EditableTextField input-type="currency" :model-value="unit.price" :readonly="!canUpdate" :bordered="false"
                            :error="errors[unit.id]?.price ?? ''" class="pt-2"
                            @update="value => save(unit, { price: value === '' ? null : value })" @revert="clearErrors(unit)">
                            <template #display><span :class="priceClass(unit)">{{ priceText(unit) }}</span></template>
                        </EditableTextField>
                    </div>

                    <div v-if="canUpdate" class="absolute top-2 right-2 md:static md:col-span-1 flex justify-end pr-0 sm:pr-2">
                        <TrashIcon @click="destroy(unit)" v-tooltip="'Niet meer in deze eenheid boeken'"
                            class="size-5 text-red-400 hover:text-red-600 dark:hover:text-red-400 cursor-pointer transition-colors" />
                    </div>

                    <p v-if="errors[unit.id]?.unit" class="col-span-full sm:pl-3 mt-1 text-xs text-red-600 dark:text-red-400">
                        {{ errors[unit.id].unit }}
                    </p>
                </div>
            </div>
        </div>
        <p v-else-if="!adding" class="py-3 text-sm text-gray-400 dark:text-slate-500">
            Alleen in {{ base }}. Gebruik of verkoop je het ook per doos, rol of kilogram? Voeg die eenheid hier toe.
        </p>
    </BoxComponent>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { PlusIcon, RulerIcon, TrashIcon, TriangleAlertIcon } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import { useRowEdits } from '@/Composables/useRowEdits'
import { nlCurrency } from '@/Utilities/Utilities.js'
import { countsStock, unitContents } from '@/Utilities/materialUnits.js'

/**
 * The other units a material can be booked in: how many of its own unit one
 * holds, and a sale price of its own. Without one it sells for that many times
 * the material's price, which the price column shows greyed out. A unit whose
 * contents are left empty ("Onbekend") leaves the stock as it is, and says so
 * in amber.
 */
const props = defineProps({
    material: { type: Object, required: true },
    units: { type: Array, default: () => [] },
    usageUnits: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
})

const lower = name => (name ?? '').toLowerCase()

/** A usage unit's name as it reads in a sentence: "kilogram"; empty for none. */
const nameOf = id => lower(props.usageUnits.find(unit => unit.id === id)?.name)

/** The material's own unit: "meter". */
const base = computed(() => nameOf(props.material.material_usage_unit_id) || 'eenheid')

const addable = computed(() => props.usageUnits.filter(unit => unit.id !== props.material.material_usage_unit_id
    && !props.units.some(existing => existing.material_usage_unit_id === unit.id)))

const field = 'flex flex-col min-w-0 md:grid md:row-span-2 md:grid-rows-subgrid'
const label = 'text-xs font-bold text-slate-400 dark:text-slate-300 mb-0.5 block'
const warning = 'flex items-start gap-1.5 text-sm text-amber-600 dark:text-amber-400'
const cellLabel = 'text-xs text-slate-500 dark:text-slate-400 font-medium block md:hidden'

const columns = computed(() => props.canUpdate
    ? 'md:grid-cols-[minmax(0,1fr)_13rem_15rem_4rem]'
    : 'md:grid-cols-[minmax(0,1fr)_13rem_15rem]')

/** What one of a unit sells for without a price of its own: that many times the material's price. */
function defaultPrice(factor) {
    return Number(factor || 0) * Number(props.material.price || 0)
}

const hasOwnPrice = unit => unit.price !== null && unit.price !== undefined

function priceText(unit) {
    return hasOwnPrice(unit) ? nlCurrency(unit.price) : `${nlCurrency(defaultPrice(unit.factor))}, uit de materiaalprijs`
}

function priceClass(unit) {
    return hasOwnPrice(unit) ? 'text-sm' : 'text-sm font-normal text-gray-400 dark:text-slate-500'
}

const endpoint = `/materials/${props.material.id}/units`

const adding = ref(false)
const form = useForm({ material_usage_unit_id: null, factor: '', price: '' })

/** The unit being added: "kilogram"; empty until one is picked. */
const picked = computed(() => nameOf(form.material_usage_unit_id))

/** "Hoeveel meter gaat er in een kilogram?" */
const howMany = computed(() => picked.value
    ? `Hoeveel ${base.value} gaat er in een ${picked.value}?`
    : `Hoeveel ${base.value} gaat erin?`)

const canAdd = computed(() => Boolean(form.material_usage_unit_id) && !form.processing)

function add() {
    form.post(endpoint, { preserveScroll: true, onSuccess: () => form.reset() })
}

const { errors, save, destroy, clearErrors } = useRowEdits(endpoint, null,
    unit => `${unit.name} niet meer als eenheid van dit materiaal gebruiken?`)
</script>
