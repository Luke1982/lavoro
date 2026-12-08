<template>
    <DrawerComponent v-model="open" max-width-class="max-w-2xl" :title="title" :subtitle="subtitle">
        <div v-if="history" class="space-y-6 px-4 py-4 text-sm sm:px-6">
            <dl class="grid grid-cols-3 gap-x-4 gap-y-2">
                <template v-for="fact in facts" :key="fact.label">
                    <dt class="text-gray-500 dark:text-slate-400">{{ fact.label }}</dt>
                    <dd class="col-span-2">
                        <span v-if="fact.pill" class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="fact.pill">{{ fact.value }}</span>
                        <button v-else-if="fact.batch" type="button" class="font-semibold text-lavoro-blue hover:underline cursor-pointer"
                            @click="emit('open', { bestand: fact.batch })">{{ fact.value }}</button>
                        <Link v-else-if="fact.href" :href="fact.href" class="font-semibold hover:underline">{{ fact.value }}</Link>
                        <span v-else :class="fact.classes">{{ fact.value }}</span>
                    </dd>
                </template>
            </dl>

            <section v-if="history.kind === 'bestand' && history.batch.reports.length">
                <h3 class="mb-2 font-semibold">Verslagen van RME</h3>
                <ul class="space-y-2 text-xs">
                    <li v-for="report in history.batch.reports" :key="report.id">
                        <ReportLine :report="report" @view="emit('view-report', report)" />
                    </li>
                </ul>
            </section>

            <section v-if="history.kind === 'bestand'">
                <h3 class="mb-2 font-semibold">Keuringen in dit bestand</h3>
                <ul class="divide-y divide-gray-100 dark:divide-slate-800">
                    <li v-for="submission in history.submissions" :key="submission.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ submission.asset?.label ?? 'Machine verwijderd' }}</div>
                            <div class="text-xs text-gray-500 dark:text-slate-400">
                                {{ submission.customer?.name }}<span v-if="submission.service_order"> · {{ submission.service_order.number }}</span>
                            </div>
                            <p v-if="submission.result_message" class="text-xs text-red-700 dark:text-red-400">RME: {{ submission.result_message }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="SUBMISSION_CLASSES[submission.status]">{{ submission.status_label }}</span>
                            <button type="button" class="text-xs font-semibold text-lavoro-blue hover:underline cursor-pointer"
                                @click="emit('open', { keuring: submission.id })">Geschiedenis</button>
                        </div>
                    </li>
                </ul>
            </section>

            <section>
                <h3 class="mb-2 font-semibold">Wat er gebeurde</h3>
                <TimelineComponent v-if="history.activities.length" :activities="history.activities" :limit="50" :subject-type="subjectType" />
                <p v-else class="text-gray-400 dark:text-slate-500">Nog niets vastgelegd.</p>
            </section>
        </div>
    </DrawerComponent>
</template>
<script setup>
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import ReportLine from '@/Components/Rme/ReportLine.vue'
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue'
import { BATCH_CLASSES, SUBMISSION_CLASSES } from '@/Components/Rme/rmeStatus'
import { nlDate, nlDateTime } from '@/Utilities/Utilities'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({
    /** What the server sent for ?keuring= or ?bestand=; kept while the drawer slides shut. */
    history: { type: Object, default: null },
})

const open = defineModel({ type: Boolean, default: false })

const emit = defineEmits(['open', 'view-report'])

const subjectType = computed(() => props.history?.kind === 'bestand' ? 'App\\Models\\Rme\\RmeBatch' : 'App\\Models\\Rme\\RmeSubmission')

const title = computed(() => {
    if (!props.history) return ''
    return props.history.kind === 'bestand'
        ? `Bestand ${props.history.batch.filename}`
        : `Keuring van ${props.history.submission.asset?.label ?? 'een verwijderde machine'}`
})

const subtitle = computed(() => props.history?.kind === 'bestand'
    ? `${props.history.batch.process} · ${props.history.batch.records}`
    : props.history?.submission.process ?? '')

/** The facts in the order someone asks them: where is it, since when, what did RME say. */
const facts = computed(() => {
    if (!props.history) return []
    return (props.history.kind === 'bestand' ? batchFacts(props.history.batch) : submissionFacts(props.history.submission, props.history.batch))
        .filter(fact => fact.value !== null && fact.value !== undefined && fact.value !== '')
})

function submissionFacts(submission, batch) {
    return [
        { label: 'Status', value: submission.status_label, pill: SUBMISSION_CLASSES[submission.status] },
        { label: 'Reden', value: submission.held_reason, classes: 'text-orange-700 dark:text-orange-400' },
        { label: 'Antwoord van RME', value: submission.result_message, classes: 'text-red-700 dark:text-red-400' },
        { label: 'Machine', value: submission.asset?.label, href: submission.asset ? `/assets/${submission.asset.id}` : null },
        { label: 'Klant', value: submission.customer?.name, href: submission.customer ? `/customers/${submission.customer.id}` : null },
        { label: 'KI- en bedrijfsnummer', value: submission.customer?.rdw_numbers },
        { label: 'Werkbon', value: submission.service_order?.number, href: submission.service_order ? `/serviceorders/${submission.service_order.id}` : null },
        { label: 'Gekeurd op', value: submission.inspected_on ? nlDate(submission.inspected_on) : null },
        { label: 'Gekeurd door', value: submission.technician },
        { label: 'Uiterlijk bij RME', value: submission.due_on ? nlDate(submission.due_on) : null },
        { label: 'In bestand', value: batch?.filename, batch: batch?.id },
        { label: 'Bestand gemaakt', value: batch ? nlDateTime(batch.created_at) : null },
        { label: 'Verstuurd', value: batch ? sent(batch) : null },
        { label: 'Antwoord ontvangen', value: submission.resolved_at ? nlDateTime(submission.resolved_at) : null },
    ]
}

/** "12-05-2026 11:30 door Piet", or nothing while the file has not gone. */
function sent(batch) {
    if (!batch.sent_at) return null
    return nlDateTime(batch.sent_at) + (batch.sent_by ? ` door ${batch.sent_by}` : '')
}

function batchFacts(batch) {
    return [
        { label: 'Status', value: batch.status_label, pill: BATCH_CLASSES[batch.status] },
        { label: 'Fout', value: batch.error, classes: 'text-red-700 dark:text-red-400' },
        { label: 'Omgeving', value: batch.environment === 'production' ? null : 'Acceptatie (test)', classes: 'font-semibold text-orange-600' },
        { label: 'Verwerkingscode', value: batch.reference },
        { label: 'Gemaakt', value: nlDateTime(batch.created_at) },
        { label: 'Verstuurd', value: sent(batch) ?? 'Nog niet' },
        { label: 'Uitkomst', value: ['processed', 'rejected'].includes(batch.status) ? `${batch.accepted_count} verwerkt, ${batch.rejected_count} geweigerd` : null },
    ]
}
</script>
