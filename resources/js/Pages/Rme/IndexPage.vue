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

    <BoxComponent v-if="tab !== 'files'" padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="shown.length" v-auto-animate>
            <div v-for="submission in shown" :key="submission.id"
                class="grid grid-cols-12 items-start gap-x-4 gap-y-2 p-4 text-sm border-b-2 border-b-lavoro-gray-150 dark:border-b-slate-800">
                <div class="col-span-12 md:col-span-4">
                    <Link v-if="submission.asset" :href="`/assets/${submission.asset.id}`" class="font-semibold hover:underline">{{ submission.asset.label }}</Link>
                    <span v-else class="italic text-gray-400">Machine verwijderd</span>
                    <div class="text-xs text-gray-500 dark:text-slate-400">
                        <Link v-if="submission.customer" :href="`/customers/${submission.customer.id}`" class="hover:underline">{{ submission.customer.name }}</Link>
                        <span v-if="submission.customer?.rdw_numbers"> · {{ submission.customer.rdw_numbers }}</span>
                        <span v-if="submission.service_order"> · <Link :href="`/serviceorders/${submission.service_order.id}`" class="hover:underline">{{ submission.service_order.number }}</Link></span>
                    </div>
                </div>
                <div class="col-span-6 md:col-span-2">
                    <div>{{ nlDate(submission.inspected_on) }}</div>
                    <div class="text-xs text-gray-500 dark:text-slate-400">{{ submission.technician ?? '—' }}</div>
                </div>
                <div class="col-span-6 md:col-span-2">
                    <template v-if="['pending', 'held', 'rejected'].includes(submission.status)">
                        <span :class="dueClass(submission.due_on)">uiterlijk {{ nlDate(submission.due_on) }}</span>
                    </template>
                    <span v-else-if="submission.resolved_at" class="text-gray-500 dark:text-slate-400">{{ nlDate(submission.resolved_at) }}</span>
                    <div v-if="submission.process" class="text-xs text-gray-500 dark:text-slate-400">{{ submission.process }}</div>
                </div>
                <div class="col-span-12 md:col-span-4 space-y-2">
                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="STATUS[submission.status].classes">
                        {{ STATUS[submission.status].label }}
                    </span>
                    <p v-if="submission.held_reason" class="text-xs text-orange-700 dark:text-orange-400">{{ submission.held_reason }}</p>
                    <p v-if="submission.result_message" class="text-xs text-red-700 dark:text-red-400">RME: {{ submission.result_message }}</p>

                    <div v-if="canManage && ['pending', 'held', 'rejected'].includes(submission.status)" class="flex flex-wrap items-center gap-3 text-xs">
                        <Link v-if="submission.customer && submission.status !== 'pending'" :href="`/customers/${submission.customer.id}`"
                            class="font-semibold text-lavoro-blue hover:underline">
                            RME-gegevens van de klant
                        </Link>
                        <Link v-if="submission.asset && submission.status !== 'pending'" :href="`/assets/${submission.asset.id}`"
                            class="font-semibold text-lavoro-blue hover:underline">
                            RME-gegevens van de machine
                        </Link>
                        <button v-if="submission.status !== 'pending'" type="button" class="font-semibold text-lavoro-blue cursor-pointer" @click="retry(submission)">
                            Opnieuw aanbieden
                        </button>
                        <button type="button" class="font-semibold text-red-600 cursor-pointer" @click="drop(submission)">Niet versturen</button>
                    </div>
                </div>
            </div>
        </div>
        <div v-else class="p-6 text-center text-sm text-gray-400">
            <GaugeIcon class="h-12 w-12 mx-auto mb-3" />
            {{ EMPTY[tab] }}
        </div>
    </BoxComponent>

    <div v-else class="space-y-4" v-auto-animate>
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

        <BoxComponent v-for="batch in batches" :key="batch.id" v-auto-animate>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="font-semibold">{{ batch.process }} <span class="font-normal text-gray-500 dark:text-slate-400">· {{ batch.record_count }} {{ batch.record_count === 1 ? 'keuring' : 'keuringen' }}</span></div>
                    <div class="text-xs text-gray-500 dark:text-slate-400">
                        {{ batch.filename }} · verwerkingscode {{ batch.reference }} · gemaakt {{ nlDateTime(batch.created_at) }}
                        <span v-if="batch.sent_at"> · verstuurd {{ nlDateTime(batch.sent_at) }}<span v-if="batch.sent_by"> door {{ batch.sent_by }}</span></span>
                        <span v-if="batch.environment !== 'production'" class="font-semibold text-orange-600"> · acceptatie</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="BATCH_STATUS[batch.status].classes">{{ BATCH_STATUS[batch.status].label }}</span>
                    <button v-if="canManage && batch.status === 'ready'" type="button"
                        class="text-sm font-semibold text-lavoro-blue hover:underline cursor-pointer" @click="markSent(batch)">
                        Verstuurd in WEBREB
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

        <div v-if="!batches.length && !unmatchedReports.length" class="p-6 text-center text-sm text-gray-400">
            <FileTextIcon class="h-12 w-12 mx-auto mb-3" />
            Nog geen bestanden naar RME.
        </div>
    </div>

    <SpreadsheetViewerOverlay :open="viewing !== null" :url="viewing?.url ?? ''" :title="viewing?.title ?? ''"
        :filename="viewing?.filename ?? ''" @update:open="viewing = null" />
</template>
<script setup>
import BoxComponent from '@/Components/BoxComponent.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import SpreadsheetViewerOverlay from '@/Components/UI/SpreadsheetViewerOverlay.vue'
import { hasPermission, nlDate, nlTime } from '@/Utilities/Utilities'
import { Link, router, useForm } from '@inertiajs/vue3'
import { FileQuestionIcon, FileTextIcon, GaugeIcon, HandIcon, TriangleAlertIcon } from '@lucide/vue'
import { computed, h, nextTick, onMounted, ref } from 'vue'

const props = defineProps({
    settings: { type: Object, required: true },
    submissions: { type: Array, default: () => [] },
    batches: { type: Array, default: () => [] },
    unmatchedReports: { type: Array, default: () => [] },
})

const canManage = hasPermission('rme.manage')

const STATUS = {
    pending: { label: 'Gaat mee met het volgende bestand', classes: 'bg-sky-50 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300' },
    held: { label: 'Tegengehouden', classes: 'bg-orange-50 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300' },
    sent: { label: 'Bij RME, wacht op verslag', classes: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' },
    accepted: { label: 'Verwerkt door RME', classes: 'bg-green-50 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    rejected: { label: 'Geweigerd door RME', classes: 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
}

const BATCH_STATUS = {
    ready: { label: 'Met de hand te versturen', classes: 'bg-amber-50 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
    sent: { label: 'Wacht op verslag', classes: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' },
    processed: { label: 'Verwerkt', classes: 'bg-green-50 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    rejected: { label: 'Afgekeurd', classes: 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
}

const GROUPS = {
    queue: ['pending', 'held'],
    sent: ['sent'],
    rejected: ['rejected'],
    accepted: ['accepted'],
}

const EMPTY = {
    queue: 'Niets dat op RME wacht.',
    sent: 'Niets dat bij RME op een verslag wacht.',
    rejected: 'Niets geweigerd.',
    accepted: 'De laatste 30 dagen niets verwerkt.',
}

const count = (group) => props.submissions.filter(submission => GROUPS[group].includes(submission.status)).length

const tabs = computed(() => [
    { value: 'queue', label: 'Wachtrij', count: count('queue') },
    { value: 'sent', label: 'Bij RME', count: count('sent') },
    { value: 'rejected', label: 'Geweigerd', count: count('rejected') },
    { value: 'accepted', label: 'Verwerkt', count: count('accepted') },
    { value: 'files', label: 'Bestanden', count: props.batches.length },
])

const linkedReport = Number(new URLSearchParams(window.location.search).get('report')) || null

const tab = ref(linkedReport ? 'files' : (count('rejected') > 0 && count('queue') === 0 ? 'rejected' : 'queue'))

/** The file open in the spreadsheet viewer: what went, or what RME answered. */
const viewing = ref(null)

function viewBatch(batch) {
    const name = batch.filename.replace(/\.[^.]+$/, '')
    viewing.value = { url: `/rme/batches/${batch.id}/sheet`, title: `${batch.process} · ${batch.filename}`, filename: `${name}.xlsx` }
}

function viewReport(report) {
    viewing.value = { url: `/rme/reports/${report.id}/sheet`, title: `Verslag ${report.remote_name}`, filename: `${report.remote_name}.xlsx` }
}

/** A notification about a report lands here with ?report=ID: show it, in view. */
onMounted(async () => {
    if (!linkedReport) return
    const report = [...props.batches.flatMap(batch => batch.reports), ...props.unmatchedReports].find(candidate => candidate.id === linkedReport)
    if (!report) return
    await nextTick()
    document.getElementById(`report-${linkedReport}`)?.scrollIntoView({ block: 'center' })
    viewReport(report)
})

const ReportLine = (properties, { emit }) => h('div', { class: 'flex flex-wrap items-center gap-2' }, [
    h(properties.report.has_errors ? TriangleAlertIcon : FileTextIcon, { class: ['size-4', properties.report.has_errors ? 'text-red-500' : 'text-gray-400'] }),
    h('a', { href: `/rme/reports/${properties.report.id}/download`, class: 'font-semibold hover:underline' }, properties.report.remote_name),
    h('span', { class: 'text-gray-500 dark:text-slate-400' }, nlDateTime(properties.report.created_at)),
    h('span', { class: properties.report.has_errors ? 'text-red-700 dark:text-red-400' : '' }, properties.report.summary),
    h('button', { type: 'button', class: 'font-semibold text-lavoro-blue hover:underline cursor-pointer', onClick: () => emit('view') }, 'Bekijken'),
])
ReportLine.props = ['report']
ReportLine.emits = ['view']

const shown = computed(() => tab.value === 'files' ? [] : props.submissions.filter(submission => GROUPS[tab.value].includes(submission.status)))

const nlDateTime = (value) => value ? `${nlDate(value)} ${nlTime(value)}` : ''

/** Past the deadline red, within three days orange. */
function dueClass(due) {
    const days = (new Date(due) - new Date()) / (24 * 3600 * 1000)
    if (days < 0) return 'font-semibold text-red-600'
    if (days < 3) return 'font-semibold text-orange-600'
    return ''
}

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

function retry(submission) {
    router.post(`/rme/submissions/${submission.id}/retry`, {}, { preserveScroll: true })
}

function drop(submission) {
    if (!confirm('Deze keuring niet naar RME sturen? Hij verdwijnt uit de lijst.')) return
    router.delete(`/rme/submissions/${submission.id}`, { preserveScroll: true })
}
</script>
