<template>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-blue-50 dark:bg-blue-900/30">
                <GaugeIcon class="size-7 text-lavoro-blue" />
            </div>
            <div>
                <h1 class="text-2xl font-bold">RME</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400">
                    Keuringsresultaten van meetmiddelen voor het register van de RDW, elke werkdag vanzelf verstuurd<span v-if="settings.environment !== 'production'" class="font-semibold text-orange-600"> ({{ settings.environment_label }})</span>.
                </p>
            </div>
        </div>
        <div v-if="canManage" class="flex flex-wrap items-center gap-2">
            <Link href="/rme/settings" class="rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-gray-300 dark:ring-slate-600">Instellingen</Link>
            <button type="button" :disabled="exchanging || !settings.has_certificate"
                class="rounded-md bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white disabled:opacity-50 cursor-pointer"
                @click="exchange">
                {{ exchanging ? 'Bezig…' : 'Nu uitwisselen' }}
            </button>
        </div>
    </header>

    <div v-if="settings.last_exchange_error" role="alert" class="mb-4 rounded-lavoro-sm bg-red-50 p-3 text-sm text-red-800 ring-1 ring-red-200 dark:bg-red-900/30 dark:text-red-200 dark:ring-red-800">
        De laatste uitwisseling ({{ nlDateTime(settings.last_exchange_at) }}) ging mis: {{ settings.last_exchange_error }}
    </div>
    <div v-if="!settings.has_certificate" role="alert" class="mb-4 rounded-lavoro-sm bg-orange-50 p-3 text-sm text-orange-800 ring-1 ring-orange-200 dark:bg-orange-900/30 dark:text-orange-200 dark:ring-orange-800">
        Er is nog geen RDW-certificaat. Zonder certificaat gaat er niets naar RME; de keuringen blijven in de wachtrij staan.
        <Link v-if="canManage" href="/rme/settings" class="font-semibold underline">Certificaat uploaden</Link>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <SegmentedToggle v-model="tab" :options="tabs" />
        <p class="text-xs text-gray-500 dark:text-slate-400">
            Laatste uitwisseling: {{ settings.last_exchange_at ? nlDateTime(settings.last_exchange_at) : 'nog nooit' }}.
            Elke werkdag om 9:15 vanzelf.
        </p>
    </div>

    <div v-if="tab === 'accepted'" class="mb-3">
        <input v-model="search" type="search" placeholder="Zoek op serienummer, klant of werkbon"
            class="w-full max-w-md rounded-md border-0 px-3 py-2 text-sm ring-1 ring-gray-300 dark:bg-slate-800 dark:ring-slate-600" />
    </div>

    <BoxComponent v-if="tab !== 'files'" padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="shown.length" v-auto-animate>
            <SubmissionRow v-for="submission in shown" :key="submission.id" :submission="submission"
                @history="openHistory({ keuring: submission.id })" />
        </div>
        <div v-else class="p-6 text-center text-sm text-gray-400">
            <GaugeIcon class="h-12 w-12 mx-auto mb-3" />
            {{ tab === 'accepted' && search ? 'Geen verwerkte keuring gevonden.' : EMPTY[tab] }}
        </div>
    </BoxComponent>
    <PaginationComponent v-if="tab === 'accepted' && accepted.last_page > 1" :paginator="accepted" preserve-state class="mt-4" />

    <div v-if="tab === 'files'" class="space-y-4" v-auto-animate>
        <BoxComponent v-if="canManage && settings.offers_manual">
            <SectionHeader :icon="HandIcon" title="Met de hand via WEBREB" chapter="details"
                subtitle="Alleen als het automatisch niet lukt: maak de bestanden hier, stuur ze zelf in op bestand-diensten.rdw.nl en upload daarna het verslag van RME." />
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" :disabled="manualForm.processing"
                    class="rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-gray-300 disabled:opacity-50 cursor-pointer dark:ring-slate-600"
                    @click="manualExport">
                    Bestand met de hand maken
                </button>
                <label class="rounded-md px-3 py-2 text-sm font-semibold ring-1 ring-gray-300 cursor-pointer dark:ring-slate-600"
                    :class="reportForm.processing ? 'opacity-50 pointer-events-none' : ''">
                    Verslag van RME uploaden
                    <input type="file" class="hidden" @change="uploadReport" />
                </label>
            </div>
            <p v-if="reportForm.errors.report" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ reportForm.errors.report }}</p>
        </BoxComponent>

        <BoxComponent v-for="batch in batches.data" :key="batch.id" v-auto-animate>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="font-semibold">{{ batch.process }} <span class="font-normal text-gray-500 dark:text-slate-400">· {{ batch.records }}</span></div>
                    <div class="text-xs text-gray-500 dark:text-slate-400">
                        {{ batch.filename }} · verwerkingscode {{ batch.reference }} · gemaakt {{ nlDateTime(batch.created_at) }}
                        <span v-if="batch.sent_at"> · verstuurd {{ nlDateTime(batch.sent_at) }}<span v-if="batch.sent_by"> door {{ batch.sent_by }}</span></span>
                        <span v-if="batch.environment !== 'production'" class="font-semibold text-orange-600"> · acceptatie</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="BATCH_CLASSES[batch.status]">{{ batch.status_label }}</span>
                    <button v-if="canManage && batch.status === 'ready'" type="button"
                        class="text-sm font-semibold text-lavoro-blue hover:underline cursor-pointer" @click="markSent(batch)">
                        Verstuurd in WEBREB
                    </button>
                    <button type="button" class="text-sm font-semibold text-lavoro-blue hover:underline cursor-pointer"
                        @click="openHistory({ bestand: batch.id })">
                        Geschiedenis
                    </button>
                    <button type="button" class="text-sm font-semibold text-lavoro-blue hover:underline cursor-pointer"
                        @click="viewBatch(batch)">
                        Bekijken
                    </button>
                    <a :href="`/rme/batches/${batch.id}/download`" class="text-sm font-semibold text-lavoro-blue hover:underline">Download</a>
                </div>
            </div>
            <p v-if="batch.status === 'processed' || batch.status === 'rejected'" class="mt-2 text-sm">
                {{ batch.accepted_count }} verwerkt, {{ batch.rejected_count }} geweigerd.
            </p>
            <p v-if="batch.error" class="mt-2 text-sm text-red-700 dark:text-red-400">{{ batch.error }}</p>
            <ul v-if="batch.reports.length" class="mt-3 space-y-2 border-t border-gray-100 pt-3 text-xs dark:border-slate-800">
                <li v-for="report in batch.reports" :id="`report-${report.id}`" :key="report.id">
                    <ReportLine :report="report" @view="viewReport(report)" />
                </li>
            </ul>
        </BoxComponent>

        <BoxComponent v-if="unmatchedReports.length">
            <SectionHeader :icon="FileQuestionIcon" title="Verslagen zonder bestand" chapter="details"
                subtitle="Van RME, maar ze horen bij geen bestand dat Lavoro verstuurde, of ze waren niet te lezen." />
            <ul class="space-y-2 text-xs">
                <li v-for="report in unmatchedReports" :id="`report-${report.id}`" :key="report.id">
                    <ReportLine :report="report" @view="viewReport(report)" />
                </li>
            </ul>
        </BoxComponent>

        <PaginationComponent v-if="batches.last_page > 1" :paginator="batches" preserve-state />

        <div v-if="!batches.data.length && !unmatchedReports.length" class="p-6 text-center text-sm text-gray-400">
            <FileTextIcon class="h-12 w-12 mx-auto mb-3" />
            Nog geen bestanden naar RME.
        </div>
    </div>

    <RmeHistoryDrawer v-model="historyOpen" :history="history" @open="openHistory" @view-report="viewReport" @closed="closeHistory" />

    <SpreadsheetViewerOverlay :open="viewing !== null" :url="viewing?.url ?? ''" :title="viewing?.title ?? ''"
        :filename="viewing?.filename ?? ''" @update:open="viewing = null" />
</template>
<script setup>
import BoxComponent from '@/Components/BoxComponent.vue'
import ReportLine from '@/Components/Rme/ReportLine.vue'
import RmeHistoryDrawer from '@/Components/Rme/RmeHistoryDrawer.vue'
import SubmissionRow from '@/Components/Rme/SubmissionRow.vue'
import { BATCH_CLASSES } from '@/Components/Rme/rmeStatus'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import SpreadsheetViewerOverlay from '@/Components/UI/SpreadsheetViewerOverlay.vue'
import { hasPermission, nlDateTime } from '@/Utilities/Utilities'
import { Link, router, useForm } from '@inertiajs/vue3'
import { FileQuestionIcon, FileTextIcon, GaugeIcon, HandIcon } from '@lucide/vue'
import { computed, onMounted, ref, watch } from 'vue'

const props = defineProps({
    settings: { type: Object, required: true },
    /** Every keuring someone may still have to act on, or that waits for RME's answer. */
    submissions: { type: Array, default: () => [] },
    /** Every keuring RME took in, newest first, a page at a time. */
    accepted: { type: Object, required: true },
    search: { type: String, default: '' },
    batches: { type: Object, required: true },
    unmatchedReports: { type: Array, default: () => [] },
    /** The report a notification links to with ?report=, opened in the viewer. */
    linkedReport: { type: Object, default: null },
    /** The keuring or file whose history is open (?keuring= or ?bestand=). */
    history: { type: Object, default: null },
})

const canManage = hasPermission('rme.manage')

const GROUPS = {
    queue: ['pending', 'held'],
    sent: ['sent'],
    rejected: ['rejected'],
}

const EMPTY = {
    queue: 'Niets dat op RME wacht.',
    sent: 'Niets dat bij RME op een verslag wacht.',
    rejected: 'Niets geweigerd.',
    accepted: 'Nog niets verwerkt door RME.',
}

const inGroup = (group) => props.submissions.filter(submission => GROUPS[group].includes(submission.status))
const count = (group) => inGroup(group).length

const tabs = computed(() => [
    { value: 'queue', label: 'Wachtrij', count: count('queue') },
    { value: 'sent', label: 'Bij RME', count: count('sent') },
    { value: 'rejected', label: 'Geweigerd', count: count('rejected') },
    { value: 'accepted', label: 'Verwerkt', count: props.accepted.total },
    { value: 'files', label: 'Bestanden', count: props.batches.total },
])

const query = new URLSearchParams(window.location.search)

function firstTab() {
    if (query.has('report') || query.has('bestanden')) return 'files'
    if (query.has('zoek') || query.has('verwerkt')) return 'accepted'
    return count('rejected') > 0 && count('queue') === 0 ? 'rejected' : 'queue'
}

const tab = ref(firstTab())

const shown = computed(() => {
    if (tab.value === 'files') return []
    if (tab.value === 'accepted') return props.accepted.data
    return inGroup(tab.value)
})

const search = ref(props.search)
let searchTimer = null

watch(search, (value) => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => {
        router.reload({ only: ['accepted', 'search'], data: { zoek: value || undefined, verwerkt: undefined } })
    }, 300)
})

/** The keuring or file whose history is open; the URL says which, so a link opens it too. */
const historyOpen = ref(props.history !== null)

function openHistory(which) {
    router.reload({
        only: ['history'],
        data: { keuring: which.keuring, bestand: which.bestand },
        onSuccess: () => { historyOpen.value = props.history !== null },
    })
}

function closeHistory() {
    if (historyOpen.value) return
    router.reload({ only: ['history'], data: { keuring: undefined, bestand: undefined } })
}

/** The file open in the spreadsheet viewer: what went, or what RME answered. */
const viewing = ref(null)

function viewBatch(batch) {
    const name = batch.filename.replace(/\.[^.]+$/, '')
    viewing.value = { url: `/rme/batches/${batch.id}/sheet`, title: `${batch.process} · ${batch.filename}`, filename: `${name}.xlsx` }
}

function viewReport(report) {
    viewing.value = { url: `/rme/reports/${report.id}/sheet`, title: `Verslag ${report.remote_name}`, filename: `${report.remote_name}.xlsx` }
}

/** A notification about a report arrives here with ?report=ID: show it. */
onMounted(() => {
    if (props.linkedReport) viewReport(props.linkedReport)
})

const exchanging = ref(false)

function exchange() {
    router.post('/rme/exchange', {}, {
        preserveScroll: true,
        onStart: () => { exchanging.value = true },
        onFinish: () => { exchanging.value = false },
    })
}

const manualForm = useForm({})

function manualExport() {
    if (!confirm('De wachtende keuringen in een bestand zetten om zelf in WEBREB te versturen? Lavoro stuurt ze dan niet meer zelf.')) return
    manualForm.post('/rme/manual', { preserveScroll: true })
}

function markSent(batch) {
    router.post(`/rme/batches/${batch.id}/sent`, {}, { preserveScroll: true })
}

const reportForm = useForm({ report: null })

function uploadReport(event) {
    reportForm.report = event.target.files[0] ?? null
    event.target.value = ''
    if (!reportForm.report) return
    reportForm.post('/rme/reports', { preserveScroll: true, onFinish: () => { reportForm.report = null } })
}
</script>
