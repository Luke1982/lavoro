<template>
    <!-- Breadcrumb + page-level actions -->
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center min-w-0">
            <Link :href="`/serviceorders/${servicejob.service_order.id}`"
                class="text-slate-400 text-sm font-medium shrink-0 hover:text-slate-600 dark:hover:text-slate-300">
                Werkbon #{{ servicejob.service_order.id }}
            </Link>
            <ChevronRightIcon class="size-4 text-gray-400 mx-2 shrink-0" />
            <span class="text-slate-800 dark:text-slate-200 font-bold text-sm truncate">
                Keuring voor {{ servicejob.asset.product.brand.name }} {{ servicejob.asset.product.model }}
            </span>
        </div>
        <div class="hidden md:flex items-center gap-2 ml-4 shrink-0">
            <button v-if="hasPermission('servicejob.export_pdf')" @click="openPdf"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-red-300 dark:border-red-700 text-red-600 dark:text-red-400 text-xs font-semibold rounded-md hover:bg-red-50 dark:hover:bg-red-900/20">
                <DocumentArrowDownIcon class="size-4" /> PDF Export
            </button>
            <button v-if="hasPermission('servicejob.mail_pdf')" @click="emailPdf" :disabled="emailing"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-green-300 dark:border-green-700 text-green-600 dark:text-green-400 text-xs font-semibold rounded-md hover:bg-green-50 dark:hover:bg-green-900/20 disabled:opacity-50">
                <EnvelopeIcon class="size-4" />
                <span v-if="!emailing">Mail PDF</span>
                <span v-else>Versturen...</span>
            </button>
        </div>
    </div>

    <MissingCertificationsNotice v-if="servicejob.completed_on === null && hasPermission('servicejob.update')"
        :missing="certifications.missing" :restricts="certifications.restricts" />

    <!-- ── HEADER CARD: title + meta info ── -->
    <BoxComponent class="mb-4">
        <div class="flex items-start gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-lavoro-lightblue dark:bg-blue-900/30 flex items-center justify-center flex-none mt-0.5">
                <ShieldCheckIcon class="w-5 h-5 text-lavoro-blue dark:text-blue-400" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-xl font-bold dark:text-slate-100">
                        Keuring voor {{ servicejob.asset.product.brand.name }} {{ servicejob.asset.product.model }}
                    </h1>
                    <BadgeComponent color="blue" :hasDot="false">
                        {{ servicejob.completed_on === null ? 'Open' : 'Gesloten' }}
                    </BadgeComponent>
                </div>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row sm:divide-x divide-gray-100 dark:divide-slate-700/60 border-t border-gray-100 dark:border-slate-700/60 pt-4 gap-3 sm:gap-0">
            <div class="sm:pr-6">
                <div class="text-xs text-gray-500 dark:text-slate-400 mb-0.5">Klant</div>
                <Link :href="`/customers/${servicejob.asset.customer.id}`"
                    class="text-sm font-medium text-lavoro-blue dark:text-blue-400 hover:opacity-80 underline">
                    {{ servicejob.asset.customer.name }}
                </Link>
            </div>
            <div class="sm:px-6">
                <div class="text-xs text-gray-500 dark:text-slate-400 mb-0.5">Serienummer</div>
                <div class="flex items-center gap-2">
                    <EditableTextField v-model="serialForm.serial_number" :readonly="!can_set_serial"
                        class="flex-1 min-w-0" :bordered="false"
                        :indicator="servicejob.asset.serial_number ? 'link' : ''"
                        :error="serialForm.errors.serial_number" @update="saveSerial"
                        @revert="serialForm.clearErrors('serial_number')">
                        <template #display>
                            <Link v-if="servicejob.asset.serial_number" :href="`/assets/${servicejob.asset.id}`"
                                class="text-sm font-medium text-lavoro-blue dark:text-blue-400 hover:opacity-80 underline">
                                {{ servicejob.asset.serial_number }}
                            </Link>
                            <span v-else class="text-sm font-normal text-gray-400 dark:text-slate-500">
                                {{ noSerialText }}
                            </span>
                        </template>
                    </EditableTextField>
                    <ScanSerialButton v-if="can_set_serial" @picked="saveSerial" />
                </div>
            </div>
            <div class="sm:px-6">
                <div class="text-xs text-gray-500 dark:text-slate-400 mb-0.5">Werkbon</div>
                <Link :href="`/serviceorders/${servicejob.service_order.id}`"
                    class="text-sm font-medium text-lavoro-blue dark:text-blue-400 hover:opacity-80 underline">
                    Nummer {{ servicejob.service_order.id }}<template
                        v-if="servicejob.service_order.order_date"> van {{
                            nlDate(servicejob.service_order.order_date) }}</template>
                </Link>
            </div>
            <div class="sm:pl-6">
                <div class="text-xs text-gray-500 dark:text-slate-400 mb-0.5">Soort product</div>
                <Link :href="`/producttypes?search=${servicejob.asset.product.product_type.name}`"
                    class="text-sm font-medium text-lavoro-blue dark:text-blue-400 hover:opacity-80 underline">
                    {{ servicejob.asset.product.product_type.name }}
                </Link>
            </div>
        </div>

        <div v-if="progress.total" class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3">
            <div class="min-w-64 flex-1 space-y-1.5">
                <div class="flex justify-between text-[13px]">
                    <span class="font-semibold text-slate-900 dark:text-slate-100">{{ progress.filled }} van {{ progress.total }} keurpunten ingevuld</span>
                    <span class="text-slate-500 tabular-nums dark:text-slate-400">{{ progress.percent }}%</span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                    <div class="h-full rounded-full bg-lavoro-blue transition-[width] duration-500 ease-[cubic-bezier(0.2,0.8,0.2,1)] motion-reduce:transition-none"
                        :style="{ width: progress.percent + '%' }" />
                </div>
            </div>
            <Transition enter-active-class="transition duration-300 motion-reduce:transition-none" enter-from-class="opacity-0 scale-95"
                leave-active-class="transition duration-200 motion-reduce:transition-none" leave-to-class="opacity-0 scale-95">
                <span v-if="hasFaults" :key="totalFaults ? 'fail' : 'ok'"
                    class="rounded-full px-3 py-1.5 text-[13px] font-semibold transition-colors duration-300"
                    :class="totalFaults ? 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300' : 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'">
                    {{ totalFaults
                        ? (totalFaults === 1 ? '1 meting buiten de afwijking' : `${totalFaults} metingen buiten de afwijking`)
                        : 'Alle metingen binnen de afwijking' }}
                </span>
            </Transition>
        </div>
    </BoxComponent>

    <!-- Alerts -->
    <div v-if="missing_checks_count > 0 && servicejob.completed_on === null"
        class="mb-4 p-3 border border-amber-300 dark:border-amber-700/50 bg-amber-50 dark:bg-amber-900/30 rounded text-sm text-amber-800 dark:text-amber-300 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex-1">
            <div class="font-semibold mb-1">{{ missing_checks_count }} ontbrekende keurpunt(en)</div>
            <ul class="list-disc ml-5 space-y-0.5">
                <li v-for="mc in missing_checks" :key="mc.id">{{ mc.name }}<span
                        class="text-gray-500 dark:text-slate-400 ml-1 text-xs">({{ mc.type }})</span></li>
            </ul>
        </div>
        <div v-if="can_update" class="flex items-start md:items-center gap-2 md:ml-4">
            <button @click="addMissing" :disabled="addingMissing"
                class="px-3 py-1.5 rounded bg-amber-600 text-white text-xs font-semibold hover:bg-amber-700 disabled:bg-gray-400 self-start md:self-auto">
                <span v-if="!addingMissing">Ontbrekende toevoegen</span>
                <span v-else>Bezig...</span>
            </button>
        </div>
    </div>

    <div v-if="parent_job"
        class="mb-4 p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-md">
        <p class="text-xs font-semibold text-blue-700 dark:text-blue-300 mb-1">Onderdeel van gecombineerde keuring:</p>
        <Link :href="`/servicejobs/${parent_job.id}`" class="text-lavoro-blue dark:text-blue-400 underline text-sm">{{ parent_job.asset_label }}</Link>
        <span class="text-xs text-gray-400 ml-2">{{ parent_job.outcome }}</span>
    </div>

    <div v-if="child_jobs.length && can_update"
        class="mb-4 p-4 bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-200 dark:border-indigo-700 rounded-md">
        <p class="text-sm font-semibold text-indigo-800 dark:text-indigo-200 mb-3">
            Gecombineerde keuring — sla alle assets tegelijk op met dezelfde uitkomst
        </p>
        <div class="flex flex-wrap gap-3 items-end">
            <OutcomeCards v-model="bulkOutcomeId" :options="possibleOutcomes" :blocked-outcomes="blocked_outcomes"
                :fault-count="totalFaults" compact class="w-full" label="Uitkomst voor alle onderdelen" />
            <div v-if="bulkOutcomeId === 'tijdelijk_goedkeur'" class="w-32">
                <TextInput v-model="bulkForm.days_temporary_approval" label="Dagen tijdelijk" type="number" />
            </div>
            <div class="flex flex-col">
                <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-slate-200">Afgerond op</label>
                <input type="date" v-model="bulkForm.completed_on" lang="nl"
                    class="border border-gray-300 dark:border-slate-600 rounded-md text-sm p-1.5 mt-1 bg-white dark:bg-slate-800 text-gray-900 dark:text-slate-100" />
            </div>
            <button @click="saveBulk" :disabled="bulkSaving"
                class="px-4 py-2 bg-lavoro-blue text-white text-sm rounded hover:opacity-90 disabled:bg-gray-400 self-end">
                <span v-if="!bulkSaving">Sla alle keuringen op</span>
                <span v-else>Bezig...</span>
            </button>
        </div>
    </div>

    <!-- ── PARENT ASSET SECTION ── -->
    <div :class="child_jobs.length ? 'border-l-4 border-blue-500 pl-4' : ''">
        <h2 v-if="child_jobs.length" class="text-base font-bold text-blue-700 dark:text-blue-300 mb-3">
            {{ servicejob.asset.product.brand.name }} {{ servicejob.asset.product.model }}
            <span class="font-normal text-gray-500 dark:text-slate-400 text-sm ml-1">({{ servicejob.asset.serial_number }})</span>
        </h2>

        <!-- Keurpunten heading -->
        <div class="flex items-center gap-2 mb-3">
            <h2 class="text-lg font-bold dark:text-slate-100">Keurpunten</h2>
            <span class="inline-flex items-center justify-center min-w-[1.5rem] h-6 px-1.5 rounded-full bg-lavoro-blue text-white text-xs font-bold">
                {{ servicejob.check_instances?.length ?? 0 }}
            </span>
        </div>

        <!-- Check sections, one per keurpuntgroep -->
        <div class="flex flex-col gap-4">
            <CheckSection v-for="group in groupedChecks" :key="group.key" :name="group.name"
                :filled="group.items.filter(isCheckFilled).length" :total="group.items.length"
                :faults="faultsIn(group.items, faults)">
                <div class="flex flex-wrap -mx-2">
                    <ServiceCheckInstanceComponent v-for="check in group.items" :key="check.id"
                        :service-check-instance="check" :check-types-with-options="checkTypesWithOptions"
                        :fault="faults.checks?.[check.service_check_id] ?? null"
                        :comparison-failures="failedComparisonsOf(faults, check.service_check_id)"
                        class="w-full md:w-1/2 xle:w-1/3 px-2 mb-4" :readonly="servicejob.completed_on !== null || !can_update" />
                </div>
            </CheckSection>
        </div>

        <!-- ── AFRONDING CARD ── -->
        <BoxComponent class="mt-2">
            <h2 class="text-lg font-bold mb-4 dark:text-slate-100">Afronding</h2>
            <OutcomeCards v-model="currentOutcomeId" :options="possibleOutcomes" :blocked-outcomes="blocked_outcomes"
                :fault-count="faults.fault_count" :disabled="servicejob.completed_on !== null || !can_update" class="mb-4" />
            <div class="flex flex-col sm:flex-row gap-4 items-end flex-wrap" v-auto-animate>
                <TextInput v-model="form.days_temporary_approval" :label="'Aantal dagen tijdelijk goedgekeurd'"
                    class="w-40" type="number"
                    :disabled="servicejob.completed_on !== null || !can_update"
                    v-if="currentOutcomeId === 'tijdelijk_goedkeur'" />
                <div class="flex flex-col w-full sm:w-auto">
                    <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-slate-200">Afgerond op:</label>
                    <div class="flex mt-1">
                        <input type="date" v-model="form.completed_on" lang="nl"
                            class="min-w-0 flex-1 border border-gray-300 dark:border-slate-600 text-sm p-1.5 disabled:bg-gray-100 dark:disabled:bg-slate-800/40 bg-white dark:bg-slate-800 text-gray-900 dark:text-slate-100"
                            :class="saveable ? 'rounded-l-md border-r-0' : 'rounded-md'"
                            :disabled="!saveable" />
                        <button v-if="saveable" @click="updating = true; updateJob()" :disabled="updating"
                            class="inline-flex shrink-0 items-center justify-center gap-2 bg-lavoro-blue text-white text-sm font-medium px-4 rounded-r-md hover:opacity-90 disabled:bg-gray-500 transition-opacity cursor-pointer">
                            <span>Opslaan</span>
                            <Cog6ToothIcon v-if="updating" class="size-4 animate-spin" />
                        </button>
                    </div>
                </div>
                <div v-if="can_update && servicejob.completed_on !== null" class="flex items-center gap-1.5 self-end pb-0.5">
                    <InformationCircleIcon class="size-5 text-gray-400 dark:text-slate-500 cursor-pointer hover:text-gray-600 dark:hover:text-slate-300"
                        v-tooltip="{ html: true, content: `<span class='block w-100'>Deze keuring is afgerond op <strong>${nlDate(servicejob.completed_on)}</strong>. Klik op het slot om opnieuw te kunnen opslaan.</span>` }" />
                    <LockClosedIcon class="size-5 text-gray-400 dark:text-slate-500 cursor-pointer hover:text-gray-600 dark:hover:text-slate-300"
                        @click="clearCompletedOn" />
                </div>
            </div>
            <div class="mt-4">
                <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-slate-200 mb-1">Opmerkingen (optioneel)</label>
                <textarea v-model="form.description" rows="3"
                    class="w-full border border-gray-300 dark:border-slate-600 rounded-md p-2 disabled:bg-gray-100 dark:disabled:bg-slate-800/40 bg-white dark:bg-slate-800 text-gray-900 dark:text-slate-100 placeholder:text-gray-400 dark:placeholder:text-slate-500"
                    placeholder="Eventuele opmerkingen over de keuring..."
                    :disabled="servicejob.completed_on !== null || !can_update"></textarea>
            </div>
        </BoxComponent>
    </div>

    <!-- ── CHILD ASSET SECTIONS ── -->
    <div v-for="cj in child_jobs" :key="cj.id" class="mt-8 border-l-4 border-emerald-500 pl-4">
        <h2 class="text-base font-bold text-emerald-700 dark:text-emerald-300 mb-3">
            {{ cj.asset_label }}
            <Link :href="`/assets/${cj.asset_id}`" class="text-xs font-normal text-lavoro-blue dark:text-blue-400 underline ml-2">machine</Link>
            <Link :href="`/servicejobs/${cj.id}`" class="text-xs font-normal text-lavoro-blue dark:text-blue-400 underline ml-2">volledige keuring</Link>
        </h2>
        <div class="flex flex-col gap-4">
            <CheckSection v-for="group in groupsForChildJob(cj)" :key="group.key" :name="group.name"
                :filled="group.items.filter(isCheckFilled).length" :total="group.items.length"
                :faults="faultsIn(group.items, cj.faults)">
                <div class="flex flex-wrap -mx-2">
                    <ServiceCheckInstanceComponent v-for="check in group.items" :key="check.id"
                        :service-check-instance="check" :check-types-with-options="checkTypesWithOptions"
                        :fault="cj.faults?.checks?.[check.service_check_id] ?? null"
                        :comparison-failures="failedComparisonsOf(cj.faults, check.service_check_id)"
                        class="w-full md:w-1/2 xle:w-1/3 px-2 mb-4" :readonly="cj.completed_on !== null || !can_update" />
                </div>
            </CheckSection>
        </div>
        <BoxComponent class="mt-2">
            <div class="flex flex-wrap gap-3 items-end">
                <OutcomeCards v-model="childForms[cj.id].outcomeId" :options="possibleOutcomes"
                    :blocked-outcomes="blocked_outcomes" :fault-count="cj.faults?.fault_count ?? 0" compact class="w-full"
                    :disabled="cj.completed_on !== null || !can_update" :label="`Uitkomst voor ${cj.asset_label}`" />
                <div v-if="childForms[cj.id].outcomeId === 'tijdelijk_goedkeur'" class="w-32">
                    <TextInput v-model="childForms[cj.id].days_temporary_approval" label="Dagen tijdelijk" type="number"
                        :disabled="cj.completed_on !== null || !can_update" />
                </div>
                <div class="flex flex-col">
                    <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-slate-200">Afgerond op</label>
                    <input type="date" v-model="childForms[cj.id].completed_on" lang="nl"
                        class="border border-gray-300 dark:border-slate-600 rounded-md text-sm p-1.5 mt-1 bg-white dark:bg-slate-800 text-gray-900 dark:text-slate-100 disabled:bg-gray-100 dark:disabled:bg-slate-900"
                        :disabled="cj.completed_on !== null || !can_update" />
                </div>
                <button v-if="can_update && cj.completed_on === null" @click="saveChildJob(cj.id)" :disabled="childSaving[cj.id]"
                    class="px-4 py-2 bg-emerald-600 text-white text-sm rounded hover:bg-emerald-700 disabled:bg-gray-400 self-end">
                    <span v-if="!childSaving[cj.id]">Opslaan</span>
                    <span v-else>Bezig...</span>
                </button>
                <span v-else-if="cj.completed_on !== null" class="text-xs text-gray-400 self-end pb-1">Afgerond op {{ nlDate(cj.completed_on) }}</span>
            </div>
            <div class="mt-3">
                <label class="block text-xs font-medium text-gray-600 dark:text-slate-300 mb-1">Opmerkingen</label>
                <textarea v-model="childForms[cj.id].description" rows="2"
                    class="w-full border border-gray-300 dark:border-slate-600 rounded p-1.5 text-sm disabled:bg-gray-100 dark:disabled:bg-slate-900 bg-white dark:bg-slate-800 text-gray-900 dark:text-slate-100"
                    :disabled="cj.completed_on !== null || !can_update"></textarea>
            </div>
        </BoxComponent>
    </div>

    <!-- Bottom navigation -->
    <div class="mt-6 flex flex-col-reverse gap-4 sm:flex-row sm:items-center sm:justify-between">
        <Link :href="`/serviceorders/${servicejob.service_order.id}`"
            class="inline-flex items-center gap-2 text-sm font-medium text-gray-600 dark:text-slate-400 hover:text-gray-900 dark:hover:text-slate-200 transition-colors">
            <ArrowLeftIcon class="size-4" /> Terug naar de werkbon
        </Link>
        <div class="flex items-center gap-2">
            <button v-if="hasPermission('servicejob.export_pdf')" @click="openPdf"
                class="flex-1 sm:flex-none inline-flex items-center justify-center px-4 py-2.5 bg-[#FF0000] text-white rounded text-sm font-semibold hover:opacity-90 cursor-pointer">
                <span class="bg-white dark:bg-slate-900 text-[#FF0000] font-bold text-[10px] leading-none px-1 py-0.5 rounded mr-2">PDF</span>
                Genereer
            </button>
            <button v-if="hasPermission('servicejob.mail_pdf')" @click="emailPdf" :disabled="emailing"
                class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 text-white rounded text-sm font-semibold hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer">
                <EnvelopeIcon class="size-4" />
                {{ emailing ? 'Versturen...' : 'E-mail PDF' }}
            </button>
        </div>
    </div>
</template>

<script setup>
import BoxComponent from '@/Components/BoxComponent.vue';
import BadgeComponent from '@/Components/UI/BadgeComponent.vue';
import ServiceCheckInstanceComponent from '@/Components/ServiceCheckInstanceComponent.vue';
import CheckSection from '@/Components/ServiceJob/CheckSection.vue';
import OutcomeCards from '@/Components/ServiceJob/OutcomeCards.vue';
import { failedComparisonsOf, isCheckFilled } from '@/Utilities/serviceChecks';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import ScanSerialButton from '@/Components/UI/ScanSerialButton.vue';
import TextInput from '@/Components/UI/TextInput.vue';
import { nlDate, hasPermission, formatLocalDateAsISO } from '@/Utilities/Utilities';
import { openInNewTab } from '@/Utilities/download.js';
import { Link, useForm, usePage, router } from '@inertiajs/vue3';
import MissingCertificationsNotice from '@/Components/Certifications/MissingCertificationsNotice.vue';
import { watch, ref, computed, reactive } from 'vue';
import { debounce } from 'lodash';
import {
    Cog6ToothIcon, InformationCircleIcon, LockClosedIcon,
    ShieldCheckIcon, ChevronRightIcon, ArrowLeftIcon,
    DocumentArrowDownIcon, EnvelopeIcon,
} from '@heroicons/vue/24/outline';

const {
    servicejob, possibleOutcomes, missing_checks_count, missing_checks, parent_job, child_jobs, can_set_serial, can_update, certifications,
    faults, blocked_outcomes,
} = defineProps({
    servicejob: {
        type: Object,
        required: true
    },
    checkTypesWithOptions: {
        type: Array,
        required: true
    },
    possibleOutcomes: {
        type: Object,
        required: true
    },
    missing_checks_count: {
        type: Number,
        required: true
    },
    missing_checks: {
        type: Array,
        required: true
    },
    parent_job: {
        type: Object,
        default: null
    },
    child_jobs: {
        type: Array,
        default: () => []
    },
    can_set_serial: {
        type: Boolean,
        default: false
    },
    can_update: {
        type: Boolean,
        default: false
    },
    /** What this keuring asks for that the person does not hold, and whether that keeps them out. */
    certifications: {
        type: Object,
        default: () => ({ missing: [], restricts: false })
    },
    /** The judged readings of this keuring (ServiceJobFaults). */
    faults: {
        type: Object,
        default: () => ({ checks: {}, comparisons: [], fault_count: 0 })
    },
    /** The outcomes a reading outside its fault holds back, by their Dutch value. */
    blocked_outcomes: {
        type: Array,
        default: () => []
    },
});

const allInstances = computed(() => [
    ...(servicejob.check_instances ?? []),
    ...child_jobs.flatMap(cj => cj.check_instances ?? []),
]);

const progress = computed(() => {
    const total = allInstances.value.length;
    const filled = allInstances.value.filter(isCheckFilled).length;

    return { total, filled, percent: total ? Math.round(filled / total * 100) : 0 };
});

const totalFaults = computed(() => (faults.fault_count ?? 0)
    + child_jobs.reduce((sum, cj) => sum + (cj.faults?.fault_count ?? 0), 0));

/** Whether any reading on this keuring has a maximum fault at all; without one there is nothing to report. */
const hasFaults = computed(() => [faults, ...child_jobs.map(cj => cj.faults)]
    .flatMap(result => Object.values(result?.checks ?? {}))
    .some(check => check.tolerance !== null));

/** Readings in a section outside their fault, a failed comparison counting once for each of its two. */
function faultsIn(items, result) {
    return items.filter(item => result?.checks?.[item.service_check_id]?.status === 'fail'
        || failedComparisonsOf(result, item.service_check_id).length).length;
}

const saveable = computed(() => can_update && servicejob.completed_on === null);
const updating = ref(false);
const emailing = ref(false);
const addingMissing = ref(false);

const today = () => new Date().toISOString().slice(0, 10);

const form = useForm({
    outcome: '',
    days_temporary_approval: servicejob.days_temporary_approval || 0,
    completed_on: servicejob.completed_on ? formatLocalDateAsISO(servicejob.completed_on) : today(),
    description: servicejob.description || ''
});

const serialForm = useForm({ serial_number: servicejob.asset.serial_number ?? '' });

/** The machine page's own wording: a bundle, a product that never has one, or not filled in yet. */
const noSerialText = computed(() => {
    if (servicejob.asset.product.bundle) {
        return 'Bundel';
    }

    return servicejob.asset.product.registable ? 'Nog geen serienummer' : 'Geen serienummer';
});

/**
 * Leaving the field saves it whether anything changed or not, and the keuring is
 * an expensive page to re-render, so an unchanged serial goes nowhere.
 */
const saveSerial = (value) => {
    const serial = (value ?? '').trim();
    serialForm.serial_number = serial;

    if (serial === (servicejob.asset.serial_number ?? '')) {
        return;
    }

    serialForm.patch(`/servicejobs/${servicejob.id}/serial`, { preserveScroll: true });
};

const currentOutcomeId = ref(possibleOutcomes.find(outcome => outcome.name === servicejob.outcome).id);
watch(currentOutcomeId, () => {
    form.outcome = possibleOutcomes.find(outcome => outcome.id === currentOutcomeId.value).name;
}, { immediate: true });

const updateJob = debounce(() => {
    updating.value = true;
    form.patch(`/servicejobs/${servicejob.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            updating.value = false;
        },
        onError: () => {
            updating.value = false;
            usePage().props.flash.error = usePage().props.errors;
        },
    });
}, 500);

const clearCompletedOn = () => {
    form.post(`/servicejobs/${servicejob.id}/clearcompletedon`, {
        preserveScroll: true,
        onSuccess: () => {
            form.completed_on = null;
        },
    });
};

const openPdf = () => {
    openInNewTab(`/servicejobs/${servicejob.id}/export/pdf`, `keuring-${servicejob.id}.pdf`);
};

const mailForm = useForm({});
const emailPdf = () => {
    emailing.value = true;
    mailForm.post(`/servicejobs/${servicejob.id}/email-pdf`, {
        preserveScroll: true,
        onFinish: () => { emailing.value = false; }
    });
};

const addMissing = () => {
    if (addingMissing.value) {
        return;
    };
    addingMissing.value = true;
    mailForm.post(`/servicejobs/${servicejob.id}/add-missing-instances`, {
        preserveScroll: true,
        onFinish: () => { addingMissing.value = false; },
    });
};

const bulkOutcomeId = ref(possibleOutcomes.find(o => o.name === servicejob.outcome)?.id ?? possibleOutcomes[0]?.id);
const bulkForm = reactive({
    completed_on: today(),
    days_temporary_approval: 0,
});
const bulkSaving = ref(false);

function saveBulk() {
    bulkSaving.value = true;
    const outcome = possibleOutcomes.find(o => o.id === bulkOutcomeId.value)?.name ?? '';
    router.post(`/servicejobs/${servicejob.id}/bulk-complete`, {
        outcome,
        completed_on:            bulkForm.completed_on,
        days_temporary_approval: bulkForm.days_temporary_approval,
        description:             form.description,
    }, {
        preserveScroll: true,
        onFinish: () => { bulkSaving.value = false; },
    });
}

const childForms = reactive(
    Object.fromEntries(child_jobs.map(cj => [
        cj.id,
        {
            outcomeId:               possibleOutcomes.find(o => o.name === cj.outcome)?.id ?? possibleOutcomes[0]?.id,
            completed_on:            cj.completed_on ? formatLocalDateAsISO(cj.completed_on) : today(),
            days_temporary_approval: cj.days_temporary_approval ?? 0,
            description:             cj.description ?? '',
        },
    ]))
);
const childSaving = reactive(Object.fromEntries(child_jobs.map(cj => [cj.id, false])));

function saveChildJob(jobId) {
    childSaving[jobId] = true;
    const f = childForms[jobId];
    const outcome = possibleOutcomes.find(o => o.id === f.outcomeId)?.name ?? '';
    router.patch(`/servicejobs/${jobId}`, {
        outcome,
        completed_on:            f.completed_on,
        days_temporary_approval: f.days_temporary_approval,
        description:             f.description,
    }, {
        preserveScroll: true,
        onFinish: () => { childSaving[jobId] = false; },
    });
}

function buildCheckGroups(instances, ptGroups) {
    const sorted = (instances || []).slice()
        .sort((a, b) => (a.service_check?.order ?? 0) - (b.service_check?.order ?? 0));

    const allowed = new Map(
        (ptGroups || [])
            .map(g => ({ id: g.id, name: g.name, order: g.order ?? Number.MAX_SAFE_INTEGER }))
            .map(g => [g.id, { key: g.id, name: g.name, order: g.order, items: [] }])
    );
    const other = { key: 'other', name: 'Overige keurpunten', order: Number.MAX_SAFE_INTEGER, items: [] };

    for (const ci of sorted) {
        const gid = ci.service_check?.group?.id ?? null;
        if (gid && allowed.has(gid)) {
            allowed.get(gid).items.push(ci);
        } else {
            other.items.push(ci);
        }
    }

    const result = Array.from(allowed.values())
        .filter(g => g.items.length > 0)
        .sort((a, b) => a.order - b.order);
    if (other.items.length > 0) {
        result.push(other);
    }
    return result;
}

const groupsForChildJob = (cj) => buildCheckGroups(cj.check_instances, cj.product_type?.service_check_groups);

const groupedChecks = computed(() => buildCheckGroups(
    servicejob.check_instances,
    servicejob.asset?.product?.product_type?.service_check_groups,
));
</script>
