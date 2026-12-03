<template>
    <IndexHeaderComponent title="Eenheden" subtitle="Waarin keurpunten met een getal gemeten worden: bar, °C, A"
        :icon="Ruler" :show-search="false" add-label="Nieuwe eenheid" :can-add="canCreate" @add="openCreate" />

    <Transition enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
        enter-from-class="opacity-0 -translate-y-1" leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
        leave-to-class="opacity-0 -translate-y-1">
        <p v-if="refusal" role="alert"
            class="mb-4 rounded-lavoro-sm bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-900/20 dark:text-red-300">
            {{ refusal }}
        </p>
    </Transition>

    <BoxComponent padding="p-0" extra-classes="overflow-hidden">
        <div v-if="units.length"
            class="hidden grid-cols-[minmax(0,1fr)_minmax(0,2fr)_minmax(0,1.2fr)_44px] items-center gap-x-3 bg-lavoro-lightgray px-5 py-3 text-[13px] font-bold text-gray-900 md:grid dark:bg-slate-800/50 dark:text-slate-200">
            <span>Eenheid</span><span>Omschrijving</span><span>Gebruikt bij</span><span></span>
        </div>
        <TransitionGroup tag="div" name="unit-row">
            <div v-for="unit in units" :key="unit.id"
                class="group grid grid-cols-[minmax(0,1fr)_40px] items-center gap-x-3 gap-y-1 border-b-2 border-b-lavoro-gray-150 px-4 py-3.5 text-sm transition-colors duration-200 hover:bg-lavoro-lightgray/70 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_minmax(0,1.2fr)_44px] md:px-5 dark:border-b-slate-800 dark:hover:bg-slate-800/40">
                <div class="min-w-0">
                    <EditableTextField type="input" :decoration="false" :model-value="unit.symbol" :readonly="!canUpdate"
                        :error="rowErrors[unit.id]?.symbol || ''" @update="symbol => save(unit, { symbol })">
                        <template #display>
                            <span class="font-bold text-gray-900 decoration-slate-300 decoration-dotted underline-offset-4 group-hover:underline dark:text-slate-100">{{ unit.symbol }}</span>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-start-1 min-w-0 md:col-start-auto">
                    <EditableTextField type="input" :decoration="false" :model-value="unit.name ?? ''" :readonly="!canUpdate"
                        :error="rowErrors[unit.id]?.name || ''" @update="name => save(unit, { name })">
                        <template #display>
                            <span v-if="unit.name" class="text-slate-700 dark:text-slate-300">{{ unit.name }}</span>
                            <span v-else class="italic text-slate-400 group-hover:text-slate-600 dark:group-hover:text-slate-300">omschrijving</span>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-start-1 text-xs text-slate-600 md:col-start-auto md:text-[13px] dark:text-slate-400">
                    {{ usedBy(unit) }}
                </div>
                <div class="col-start-2 row-span-3 row-start-1 flex justify-end self-start md:col-start-auto md:row-span-1 md:row-start-auto md:self-center">
                    <button v-if="canDelete" type="button" :aria-label="`${unit.symbol} verwijderen`"
                        v-tooltip="unit.service_checks_count ? 'In gebruik: geef de keurpunten eerst een andere eenheid' : 'Verwijderen'"
                        class="flex size-8 items-center justify-center rounded-md text-slate-400 transition-colors hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:hover:bg-transparent disabled:hover:text-slate-300 dark:hover:bg-red-900/30"
                        :disabled="unit.service_checks_count > 0" @click="remove(unit)">
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </div>
        </TransitionGroup>
        <div v-if="!units.length" class="p-10 text-center text-slate-500 dark:text-slate-400">
            <Ruler class="mx-auto mb-3 size-10 text-slate-300 dark:text-slate-600" />
            <p class="text-sm">Nog geen eenheden.</p>
        </div>
    </BoxComponent>

    <DrawerComponent v-model="createOpen" title="Nieuwe eenheid"
        subtitle="Een eenheid waarin keurpunten met een getal gemeten worden.">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <DrawerField label="Eenheid">
                <TextInput v-model="form.symbol" placeholder="bijv. ‘bar’ of ‘°C’"
                    :has-error="Boolean(form.errors.symbol)" :error-message="form.errors.symbol" />
            </DrawerField>
            <DrawerField label="Omschrijving">
                <TextInput v-model="form.name" placeholder="bijv. ‘Druk’ (mag leeg)"
                    :has-error="Boolean(form.errors.name)" :error-message="form.errors.name" />
            </DrawerField>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button"
                    class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                    @click="createOpen = false">
                    Annuleren
                </button>
                <button type="button" :disabled="form.processing"
                    class="rounded-md bg-lavoro-blue px-4 py-2 text-sm font-medium text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                    @click="submit">
                    Toevoegen
                </button>
            </div>
        </template>
    </DrawerComponent>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import { Ruler, Trash2 } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerField from '@/Components/UI/DrawerField.vue'
import TextInput from '@/Components/UI/TextInput.vue'

/**
 * Eenheden: the one list numeric keurpunten pick their unit from, so two
 * keurpunten in bar are in the same unit and their faults can be compared.
 */
defineProps({
    /** [{ id, symbol, name, service_checks_count }] */
    units: { type: Array, required: true },
    canCreate: { type: Boolean, default: false },
    canUpdate: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
})

const createOpen = ref(false)
const form = useForm({ symbol: '', name: '' })
const rowErrors = reactive({})
const refusal = ref(null)

function openCreate() {
    form.reset()
    form.clearErrors()
    createOpen.value = true
}

function submit() {
    form.post('/measurementunits', {
        preserveScroll: true,
        onSuccess: () => { createOpen.value = false },
    })
}

function usedBy(unit) {
    const count = unit.service_checks_count
    if (!count) return 'Nog geen keurpunten'

    return count === 1 ? '1 keurpunt' : `${count} keurpunten`
}

function save(unit, changes) {
    const next = { symbol: unit.symbol, name: unit.name, ...changes }
    if (next.symbol === unit.symbol && (next.name ?? '') === (unit.name ?? '')) return
    router.put(`/measurementunits/${unit.id}`, next, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => delete rowErrors[unit.id],
        onError: errors => { rowErrors[unit.id] = errors },
    })
}

function remove(unit) {
    if (!confirm(`Weet je zeker dat je de eenheid ‘${unit.symbol}’ wilt verwijderen?`)) return
    refusal.value = null
    router.delete(`/measurementunits/${unit.id}`, {
        preserveScroll: true,
        preserveState: true,
        onError: errors => { refusal.value = Object.values(errors)[0] },
    })
}

</script>

<style scoped>
.unit-row-enter-active,
.unit-row-leave-active {
    transition: opacity 250ms ease, transform 250ms ease;
}

.unit-row-enter-from,
.unit-row-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}

@media (prefers-reduced-motion: reduce) {
    .unit-row-enter-active,
    .unit-row-leave-active {
        transition: none;
    }
}
</style>
