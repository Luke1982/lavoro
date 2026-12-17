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
                <div class="flex flex-col md:flex-row md:items-start gap-3">
                    <div class="flex flex-col w-full md:w-40 shrink-0">
                        <span :class="label">Eenheid</span>
                        <ComboBox v-model="form.material_usage_unit_id" :options="addable" placeholder="Kies er een"
                            :has-error="Boolean(form.errors.material_usage_unit_id)"
                            :error-message="form.errors.material_usage_unit_id" />
                    </div>
                    <div class="flex flex-col w-full min-w-0 md:flex-[3]">
                        <span :class="label">{{ pickedName ? howMany(pickedName) : `Hoeveel ${base} gaat erin?` }}</span>
                        <TextInput v-model="form.factor" type="number" step="any" :min="0"
                            placeholder="Leeg als je het niet weet"
                            :has-error="Boolean(form.errors.factor)" :error-message="form.errors.factor" />
                    </div>
                    <div class="flex flex-col w-full min-w-0 md:flex-[2]">
                        <span :class="label">{{ pickedName ? `Verkoopprijs per ${lower(pickedName)}` : 'Verkoopprijs' }}</span>
                        <TextInput v-model="form.price" type="number" step="0.01" :min="0"
                            :placeholder="form.factor ? `Leeg: ${nlCurrency(defaultPrice(form.factor))}` : 'Nodig zonder inhoud'"
                            :has-error="Boolean(form.errors.price)" :error-message="form.errors.price" />
                    </div>
                    <button type="button" @click="add" :disabled="!canAdd" :class="[
                        'w-full md:w-auto md:mt-4.5 px-4 py-2 rounded-md text-sm font-medium transition-colors shrink-0',
                        canAdd
                            ? 'bg-lavoro-blue text-white hover:bg-lavoro-blue/90 cursor-pointer'
                            : 'bg-gray-300 dark:bg-slate-700 text-gray-500 dark:text-slate-400 cursor-not-allowed',
                    ]">
                        Toevoegen
                    </button>
                </div>
                <p v-if="pickedName && !form.factor" :class="warning" class="mt-3">
                    <TriangleAlertIcon class="size-4 shrink-0" />
                    Zonder inhoud verandert boeken in {{ lower(pickedName) }} de voorraad niet. Geef de eenheid dan een eigen verkoopprijs.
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
                        <EditableTextField v-if="canUpdate" input-type="number" :model-value="unit.factor" :bordered="false"
                            :error="errors[unit.id]?.factor ?? ''" class="pt-2"
                            @update="value => save(unit, { factor: value === '' ? null : value })" @revert="clearErrors(unit)">
                            <template #display>
                                <span v-if="countsStock(unit)" class="text-sm">{{ unitContents(unit, base) }}</span>
                                <span v-else :class="warning">
                                    <TriangleAlertIcon class="size-4 shrink-0" />
                                    <span>Geen inhoud<span class="block text-xs font-normal">Voorraad blijft gelijk</span></span>
                                </span>
                            </template>
                        </EditableTextField>
                        <span v-else-if="countsStock(unit)" class="text-sm text-gray-700 dark:text-slate-300">{{ unitContents(unit, base) }}</span>
                        <span v-else :class="warning">
                            <TriangleAlertIcon class="size-4 shrink-0" />
                            <span>Geen inhoud<span class="block text-xs font-normal">Voorraad blijft gelijk</span></span>
                        </span>
                    </div>

                    <div class="col-span-6 md:col-span-1 mt-2 md:mt-0 md:pr-4">
                        <span :class="cellLabel">Verkoopprijs</span>
                        <EditableTextField v-if="canUpdate" input-type="currency" :model-value="unit.price" :bordered="false"
                            :error="errors[unit.id]?.price ?? ''" class="pt-2"
                            @update="value => save(unit, { price: value === '' ? null : value })" @revert="clearErrors(unit)">
                            <template #display><span :class="priceClass(unit)">{{ priceText(unit) }}</span></template>
                        </EditableTextField>
                        <span v-else :class="priceClass(unit)">{{ priceText(unit) }}</span>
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
 * contents are left empty leaves the stock as it is, and says so in amber.
 */
const props = defineProps({
    material: { type: Object, required: true },
    units: { type: Array, default: () => [] },
    usageUnits: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
})

const lower = name => (name ?? '').toLowerCase()

/** The material's own unit, as it reads in a sentence: "meter". */
const base = computed(() => lower(props.usageUnits.find(unit => unit.id === props.material.material_usage_unit_id)?.name) || 'eenheid')

/** "Hoeveel meter gaat er in een kilogram?" */
const howMany = name => `Hoeveel ${base.value} gaat er in een ${lower(name)}?`

const addable = computed(() => props.usageUnits.filter(unit => unit.id !== props.material.material_usage_unit_id
    && !props.units.some(existing => existing.material_usage_unit_id === unit.id)))

const label = 'text-xs font-bold text-slate-400 dark:text-slate-300 mb-0.5 block'
const warning = 'flex items-center gap-1.5 text-sm text-amber-600 dark:text-amber-400'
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
const form = useForm({ material_usage_unit_id: null, factor: null, price: null })
const pickedName = computed(() => props.usageUnits.find(unit => unit.id === form.material_usage_unit_id)?.name ?? null)
const canAdd = computed(() => Boolean(form.material_usage_unit_id) && !form.processing)

function add() {
    form.post(endpoint, { preserveScroll: true, onSuccess: () => form.reset() })
}

const { errors, save, destroy, clearErrors } = useRowEdits(endpoint, null,
    unit => `${unit.name} niet meer als eenheid van dit materiaal gebruiken?`)
</script>
