<template>
    <div class="mx-auto flex max-w-3xl flex-col gap-4">
        <BoxComponent padding="p-4 sm:p-5" data-tour="ticket.report">
            <component :is="mayOpenServiceOrder ? Link : 'p'"
                :href="mayOpenServiceOrder ? '/serviceorders/' + ticket.service_order_id : undefined"
                class="mb-3 inline-flex items-center gap-1 text-sm font-medium text-gray-500 dark:text-slate-400"
                :class="mayOpenServiceOrder ? 'hover:text-lavoro-blue dark:hover:text-sky-300' : ''">
                <ChevronLeft v-if="mayOpenServiceOrder" class="-ml-1 size-4" />
                Werkbon #{{ ticket.service_order_id }}
            </component>

            <div class="flex items-start gap-3">
                <div class="flex size-12 flex-none items-center justify-center rounded-lavoro-sm transition-colors duration-300"
                    :class="tile.bg">
                    <Siren class="size-6 transition-colors duration-300" :class="tile.text" />
                </div>
                <div class="min-w-0 flex-1">
                    <h1 class="text-lg font-bold leading-tight text-gray-900 dark:text-slate-100">{{ ticket.subject }}</h1>
                    <p class="mt-1 text-sm text-gray-700 dark:text-slate-300">{{ machine }}</p>
                    <p v-if="place" class="mt-0.5 flex items-start gap-1.5 text-sm text-gray-500 dark:text-slate-400">
                        <MapPin class="mt-0.5 size-4 flex-none text-gray-400" />
                        {{ place }}
                    </p>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                <span class="inline-flex items-center gap-2">
                    <BadgeComponent :color="statusColor" :has-dot="false">{{ ticket.status }}</BadgeComponent>
                    <button v-if="isClosed && mayChangeStatus" type="button" @click="emit('set-status', 'In behandeling')"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-lavoro-blue hover:opacity-80 dark:text-sky-300 cursor-pointer">
                        <RotateCcw class="size-3.5" />
                        Heropenen
                    </button>
                </span>
                <span class="inline-flex items-center gap-1 text-xs text-gray-500 dark:text-slate-400">
                    <component :is="trend.icon" :class="['size-4', trend.class]" />
                    Prioriteit {{ ticket.priority.toLowerCase() }}
                </span>
                <span v-if="ticket.status_code" class="inline-flex items-center gap-1 text-xs text-gray-500 dark:text-slate-400">
                    <Hash class="size-3.5" />
                    Storingscode {{ ticket.status_code }}
                </span>
            </div>

            <div v-if="ticket.description" class="mt-4 rounded-lavoro-sm bg-gray-50 p-3 dark:bg-slate-800/60">
                <p class="text-xs font-semibold text-gray-500 dark:text-slate-400">Melding</p>
                <p ref="descriptionEl" class="mt-1 whitespace-pre-line text-sm text-gray-800 dark:text-slate-200"
                    :class="descriptionOpen ? '' : 'line-clamp-4'">{{ ticket.description }}</p>
                <button v-if="descriptionClamped" type="button" @click="descriptionOpen = !descriptionOpen"
                    class="mt-1 text-xs font-semibold text-lavoro-blue dark:text-sky-300">
                    {{ descriptionOpen ? 'Minder' : 'Lees verder' }}
                </button>
            </div>

            <button v-if="!isClosed" type="button" @click="writeFindings"
                class="mt-4 flex w-full items-center justify-center gap-2 rounded-lavoro-sm bg-lavoro-blue px-4 py-3 text-base font-semibold text-white transition hover:brightness-110 cursor-pointer">
                <NotebookPen class="size-5" />
                Noteer bevindingen
            </button>
        </BoxComponent>

        <BoxComponent ref="findingsBox" padding="p-4 sm:p-5" data-tour="ticket.findings" class="scroll-mt-4 transition-shadow duration-500"
            :class="flash ? 'ring-2 ring-lavoro-blue/60' : ''">
            <RemarksComponent ref="remarks" title="Bevindingen" subtitle="Wat je gevonden en gedaan hebt."
                placeholder="Wat heb je gevonden en wat heb je gedaan?" :remarkable-type="'App\\Models\\Ticket'"
                :remarkable-id="ticket.id" :comments="ticket.remarks" />
        </BoxComponent>

        <MaterialsCompact data-tour="ticket.materials" :service-order-id="ticket.service_order_id"
            :materials="materials" :freeform-materials="freeformMaterials" :all-materials="allMaterials"
            :materials-use-ajax="materialsUseAjax" :categories="materialCategories" :usage-units="materialUsageUnits"
            :is-closed="ticket.service_order.is_closed"
            :sent-to-administration="!!ticket.service_order.sent_to_administration"
            :type="ticket.service_order.type" :booking-fields="{ ticket_id: ticket.id }"
            :subtitle="'Komt ook op werkbon #' + ticket.service_order_id + '.'" />

        <BoxComponent padding="p-4 sm:p-5">
            <ImageUploadComponent title="Foto's van de storing" :existing="ticket.images" :imageable-id="ticket.id"
                imageable-type="\App\Models\Ticket" />
        </BoxComponent>

        <template v-if="finish">
            <div class="h-20" aria-hidden="true" />
            <FinishBar data-tour="ticket.close" :label="finish.label" :icon="finish.icon" :tone="finish.tone" @click="finish.run()" />
        </template>

        <ModalDialog :open="askFindings" title="Nog geen bevindingen genoteerd" @update:open="askFindings = $event"
            @closed="dialogClosed">
            <p class="text-sm text-gray-600 dark:text-slate-300">
                Schrijf op wat je gevonden en gedaan hebt. Dan ziet de volgende die deze storing of machine opent
                wat er aan de hand was.
            </p>
            <template #footer>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" @click="closeTicket"
                        class="rounded-lavoro-sm px-4 py-2.5 text-sm font-semibold text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-800 cursor-pointer">
                        Toch sluiten
                    </button>
                    <button type="button" @click="writeFindingsFirst"
                        class="inline-flex items-center justify-center gap-2 rounded-lavoro-sm bg-lavoro-blue px-4 py-2.5 text-sm font-semibold text-white hover:brightness-110 cursor-pointer">
                        <NotebookPen class="size-4" />
                        Noteer bevindingen
                    </button>
                </div>
            </template>
        </ModalDialog>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ArrowLeft, Check, ChevronLeft, Hash, MapPin, NotebookPen, RotateCcw, Siren } from '@lucide/vue'
import { hasPermission } from '@/Utilities/Utilities'
import { ticketPriorityTrend, ticketStatusColor, ticketStatusTile } from '@/Utilities/tickets.js'
import BoxComponent from '@/Components/BoxComponent.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import RemarksComponent from '@/Components/RemarksComponent.vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import MaterialsCompact from '@/Components/ServiceOrders/Mechanic/MaterialsCompact.vue'
import FinishBar from '@/Components/ServiceOrders/Mechanic/FinishBar.vue'

/**
 * De storing zoals een monteur hem op locatie gebruikt: wat er gemeld is en
 * waar, wat er gevonden en gedaan is, welk materiaal erin ging, foto's, en
 * onderin de knop om de storing te sluiten. Prioriteit en status zijn hier om
 * te lezen; wie ze wil wijzigen, of de klant iets wil vragen, schakelt naar de
 * standaardweergave.
 *
 * Materiaal dat hier geboekt wordt is een regel op de werkbon, die er de
 * voorraad en de factuur mee regelt; de regel onthoudt dat hij voor deze
 * storing was. Daarom is er zonder werkbon niets te boeken.
 *
 * Sluiten zonder dat er iets genoteerd is mag, maar vraagt eerst of de monteur
 * de bevindingen niet wil opschrijven. Is de storing dicht, dan brengt de knop
 * onderin terug naar de werkbon, waar de monteur vandaan kwam; heropenen staat
 * dan naast de status.
 */
const props = defineProps({
    ticket: { type: Object, required: true },
    materials: { type: Array, default: () => [] },
    freeformMaterials: { type: Array, default: () => [] },
    allMaterials: { type: Array, default: () => [] },
    materialsUseAjax: { type: Boolean, default: false },
    materialCategories: { type: Array, default: () => [] },
    materialUsageUnits: { type: Array, default: () => [] },
    mayChangeStatus: { type: Boolean, default: false },
    /** Whether the reader executes the werkbon, so may open it without the right to read werkbonnen. */
    viewerExecutes: { type: Boolean, default: false },
})

const emit = defineEmits(['set-status'])

const isClosed = computed(() => props.ticket.status === 'Gesloten')
const statusColor = computed(() => ticketStatusColor(props.ticket.status))
const tile = computed(() => ticketStatusTile(props.ticket.status))
const trend = computed(() => ticketPriorityTrend(props.ticket.priority))
const mayOpenServiceOrder = computed(() => props.viewerExecutes || hasPermission('serviceorder.read'))

const machine = computed(() => {
    const asset = props.ticket.asset
    const product = asset.product

    return [
        [product?.brand?.name, product?.model].filter(Boolean).join(' '),
        asset.serial_number && 's/n ' + asset.serial_number,
    ].filter(Boolean).join(' · ')
})

const place = computed(() => [props.ticket.asset.customer?.name, props.ticket.asset.linked_location?.title]
    .filter(Boolean).join(' · '))

const descriptionEl = ref(null)
const descriptionOpen = ref(false)
const descriptionClamped = ref(false)

/** "Lees verder" alleen als de melding echt langer is dan wat er past. */
onMounted(() => {
    const el = descriptionEl.value
    descriptionClamped.value = !!el && el.scrollHeight > el.clientHeight + 1
})

const findingsBox = ref(null)
const remarks = ref(null)
const flash = ref(false)

/**
 * Naar het vak met de bevindingen, met het tekstveld al klaar om in te typen.
 * Het vak licht even op, zodat het oog na het scrollen weet waar het moet kijken.
 */
function writeFindings() {
    findingsBox.value.$el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    remarks.value?.focus()
    flash.value = true
    setTimeout(() => { flash.value = false }, 1200)
}

const askFindings = ref(false)

/** Sluiten, of eerst de vraag of de bevindingen er niet bij moeten als er nog niets genoteerd is. */
function close() {
    if (props.ticket.remarks?.length) closeTicket()
    else askFindings.value = true
}

function closeTicket() {
    askFindings.value = false
    emit('set-status', 'Gesloten')
}

let findingsAfterDialog = false

/** Pas als de vraag van de pagina weg is: tot dan houdt de dialoog de rest buiten bereik, ook het tekstveld. */
function writeFindingsFirst() {
    findingsAfterDialog = true
    askFindings.value = false
}

function dialogClosed() {
    if (findingsAfterDialog) writeFindings()
    findingsAfterDialog = false
}

const finish = computed(() => {
    if (isClosed.value) {
        return mayOpenServiceOrder.value
            ? {
                label: 'Terug naar werkbon #' + props.ticket.service_order_id,
                icon: ArrowLeft,
                tone: 'neutral',
                run: () => router.visit('/serviceorders/' + props.ticket.service_order_id),
            }
            : null
    }

    if (!props.mayChangeStatus) return null

    return { label: 'Storing sluiten', icon: Check, tone: 'green', run: close }
})
</script>
