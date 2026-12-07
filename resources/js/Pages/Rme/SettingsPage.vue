<template>
    <BreadcrumbComponent :items="[{ label: 'RME', href: '/rme' }, { label: 'Instellingen' }]" />

    <header class="mt-4 mb-6 flex items-center gap-4">
        <div class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-blue-50 dark:bg-blue-900/30">
            <SettingsIcon class="size-7 text-lavoro-blue" />
        </div>
        <div>
            <h1 class="text-2xl font-bold">RME-instellingen</h1>
            <p class="text-sm text-gray-500 dark:text-slate-400">Wat Lavoro naar het register meetmiddelen van de RDW stuurt, en hoe.</p>
        </div>
    </header>

    <ChaptersComponent>
        <ChapterHeaders>
            <ChapterHeader v-for="(chapter, index) in CHAPTERS" :key="chapter.label" :index="index">
                <span class="inline-flex items-center gap-2"><component :is="chapter.icon" class="size-4" /> {{ chapter.label }}</span>
            </ChapterHeader>
        </ChapterHeaders>
        <ChapterContents>
            <template #chapter-0>
                <div class="grid gap-6 xl:grid-cols-2">
                    <BoxComponent>
                        <SectionHeader :icon="PlugIcon" title="Verbinding" chapter="details"
                            subtitle="Elke werkdag om 9:15 wisselt Lavoro met RME uit, met het RDW-certificaat." />
                        <div class="space-y-4">
                            <div>
                                <span class="text-xs font-bold text-slate-400">Via</span>
                                <SegmentedToggle v-model="form.gateway" :options="gatewayOptions" class="mt-1" @update:model-value="save" />
                                <p v-if="form.errors.gateway" class="mt-1 text-xs text-red-600">{{ form.errors.gateway }}</p>
                                <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">{{ gatewayHelp }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-bold text-slate-400">Omgeving</span>
                                <SegmentedToggle v-model="form.environment" :options="environmentOptions" class="mt-1" @update:model-value="save" />
                                <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">Acceptatie is de testomgeving van de RDW: wat daar binnenkomt telt niet.</p>
                            </div>
                            <div>
                                <span class="text-xs font-bold text-slate-400">Naar RME bij de uitkomst</span>
                                <div class="mt-1 grid gap-2 sm:grid-cols-3">
                                    <label v-for="outcome in outcomes" :key="outcome.id" class="flex items-center gap-2 text-sm">
                                        <input v-model="form.trigger_outcomes" type="checkbox" :value="outcome.id"
                                            class="rounded border-gray-300 text-lavoro-blue" @change="save" />
                                        {{ outcome.name }}
                                    </label>
                                </div>
                                <p v-if="form.errors['trigger_outcomes.0'] || form.errors.trigger_outcomes" class="mt-1 text-xs text-red-600">
                                    {{ form.errors['trigger_outcomes.0'] || form.errors.trigger_outcomes }}
                                </p>
                            </div>
                        </div>
                    </BoxComponent>

                    <BoxComponent>
                        <SectionHeader :icon="KeyRoundIcon" title="RDW-certificaat" chapter="details"
                            subtitle="Het certificaat waarmee Lavoro bij RME inlogt, met het wachtwoord dat de RDW per post stuurde. Het blijft versleuteld op de server en gaat nooit meer terug naar een browser.">
                            <template #actions>
                                <button type="button" class="text-sm font-semibold text-lavoro-blue hover:underline cursor-pointer" @click="showCertificate = true">
                                    {{ certificate ? 'Vervangen' : 'Uploaden' }}
                                </button>
                            </template>
                        </SectionHeader>
                        <dl v-if="certificate" class="grid grid-cols-3 gap-x-4 gap-y-2 text-sm">
                            <dt class="text-gray-500 dark:text-slate-400">Bestand</dt>
                            <dd class="col-span-2">{{ certificate.filename }}</dd>
                            <dt class="text-gray-500 dark:text-slate-400">Op naam van</dt>
                            <dd class="col-span-2 break-words">{{ certificate.subject }}</dd>
                            <dt class="text-gray-500 dark:text-slate-400">Uitgegeven door</dt>
                            <dd class="col-span-2 break-words">{{ certificate.issuer }}</dd>
                            <dt class="text-gray-500 dark:text-slate-400">Geldig</dt>
                            <dd class="col-span-2" :class="expiresSoon ? 'text-orange-600 font-semibold' : ''">
                                {{ nlDate(certificate.valid_from) }} t/m {{ nlDate(certificate.valid_until) }}
                            </dd>
                            <dt class="text-gray-500 dark:text-slate-400">Geüpload</dt>
                            <dd class="col-span-2">{{ nlDate(certificate.uploaded_at) }}<span v-if="certificate.uploaded_by"> door {{ certificate.uploaded_by }}</span></dd>
                        </dl>
                        <p v-else class="text-sm italic text-gray-500 dark:text-slate-400">Nog geen certificaat. Zonder certificaat gaat er niets naar RME.</p>
                        <div class="mt-4 flex flex-wrap gap-3">
                            <button type="button" :disabled="checking"
                                class="rounded-md bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white disabled:opacity-50 cursor-pointer"
                                @click="check">
                                Verbinding testen
                            </button>
                            <button v-if="certificate" type="button" class="rounded-md px-3 py-2 text-sm font-semibold text-red-600 ring-1 ring-red-200 cursor-pointer"
                                @click="removeCertificate">
                                Verwijderen
                            </button>
                        </div>
                    </BoxComponent>
                </div>
            </template>

            <template #chapter-1>
                <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
                    <p class="p-4 text-sm text-gray-500 dark:text-slate-400">
                        Via WEBREB gaat de naam van de keurmeester zoals die in jullie NMi-erkenning staat, hoogstens 30 tekens; leeg betekent de naam in Lavoro.
                        Via de RME-API gaat het keurmeester-ID dat de RDW gaf, hoogstens 7 tekens; zonder ID blijft een keuring liggen.
                    </p>
                    <div class="hidden md:grid grid-cols-12 gap-x-4 px-4 pb-2 text-xs font-bold text-slate-400">
                        <div class="col-span-4">In Lavoro</div>
                        <div class="col-span-5">Naam in de NMi-erkenning</div>
                        <div class="col-span-3">Keurmeester-ID</div>
                    </div>
                    <div v-for="technician in technicians" :key="technician.id"
                        class="grid grid-cols-12 items-center gap-x-4 gap-y-2 p-4 text-sm border-b-2 border-b-lavoro-gray-150 dark:border-b-slate-800">
                        <div class="col-span-12 md:col-span-4 font-semibold">{{ technician.name }}</div>
                        <div class="col-span-12 md:col-span-5">
                            <EditableTextField type="input" :decoration="false" :model-value="technician.rme_name ?? ''"
                                :error="technicianErrors[technician.id]?.name" @revert="forgetError(technician, 'name')"
                                @update="(value) => saveTechnician(technician, 'name', value)">
                                <template #display>
                                    <span v-if="technician.rme_name">{{ technician.rme_name }}</span>
                                    <span v-else class="italic text-gray-400 dark:text-slate-500">Zoals in Lavoro</span>
                                </template>
                            </EditableTextField>
                        </div>
                        <div class="col-span-12 md:col-span-3">
                            <EditableTextField type="input" :decoration="false" :model-value="technician.rme_code ?? ''"
                                :error="technicianErrors[technician.id]?.code" @revert="forgetError(technician, 'code')"
                                @update="(value) => saveTechnician(technician, 'code', value)">
                                <template #display>
                                    <span v-if="technician.rme_code">{{ technician.rme_code }}</span>
                                    <span v-else class="italic text-gray-400 dark:text-slate-500">Geen ID</span>
                                </template>
                            </EditableTextField>
                        </div>
                    </div>
                </BoxComponent>
            </template>

            <template #chapter-2>
                <BoxComponent>
                    <SectionHeader :icon="TimelineIcon" title="Tijdlijn" chapter="timeline"
                        subtitle="Wie de verbinding, het certificaat of een keurmeester veranderde, en wanneer." />
                    <TimelineComponent v-if="activities.length" :activities="activities" subject-type="App\Models\Rme\RmeSetting" />
                    <p v-else class="text-sm text-gray-400 dark:text-slate-500">Nog niets gebeurd.</p>
                </BoxComponent>
            </template>
        </ChapterContents>
    </ChaptersComponent>

    <DrawerComponent v-model="showCertificate" title="RDW-certificaat"
        subtitle="Een .p12 of .pfx met het wachtwoord van de RDW, of een .pem met certificaat en sleutel. Het vervangt het huidige certificaat."
        @closed="resetForm(certificateForm)">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <DrawerField label="Bestand">
                <input type="file" accept=".p12,.pfx,.pem,.crt,.key" class="block w-full text-sm"
                    @change="certificateForm.certificate = $event.target.files[0] ?? null" />
                <DrawerFieldError :message="certificateForm.errors.certificate" />
            </DrawerField>
            <DrawerField label="Wachtwoord">
                <TextInput v-model="certificateForm.password" type="password" autocomplete="new-password"
                    :hasError="Boolean(certificateForm.errors.password)" :errorMessage="certificateForm.errors.password" />
            </DrawerField>
        </div>
        <template #footer>
            <DrawerFooter label="Opslaan" :processing="certificateForm.processing" @cancel="showCertificate = false" @submit="submitCertificate" />
        </template>
    </DrawerComponent>

</template>
<script setup>
import BoxComponent from '@/Components/BoxComponent.vue'
import ChapterContents from '@/Components/Chapters/ChapterContents.vue'
import ChapterHeader from '@/Components/Chapters/ChapterHeader.vue'
import ChapterHeaders from '@/Components/Chapters/ChapterHeaders.vue'
import ChaptersComponent from '@/Components/Chapters/ChaptersComponent.vue'
import BreadcrumbComponent from '@/Components/UI/BreadcrumbComponent.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import DrawerField from '@/Components/UI/DrawerField.vue'
import DrawerFieldError from '@/Components/UI/DrawerFieldError.vue'
import DrawerFooter from '@/Components/UI/DrawerFooter.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue'
import { nlDate } from '@/Utilities/Utilities'
import { router, useForm } from '@inertiajs/vue3'
import { KeyRoundIcon, PlugIcon, SettingsIcon, TimelineIcon, UsersIcon } from '@lucide/vue'
import { computed, reactive, ref } from 'vue'

const props = defineProps({
    settings: { type: Object, required: true },
    gateways: { type: Array, required: true },
    environments: { type: Array, required: true },
    outcomes: { type: Array, required: true },
    certificate: { type: Object, default: null },
    technicians: { type: Array, default: () => [] },
    activities: { type: Array, default: () => [] },
})

const CHAPTERS = [
    { label: 'Verbinding', icon: PlugIcon },
    { label: 'Keurmeesters', icon: UsersIcon },
    { label: 'Tijdlijn', icon: TimelineIcon },
]

const environmentOptions = computed(() => props.environments.map(environment => ({ value: environment.id, label: environment.name })))

const gatewayOptions = computed(() => props.gateways.map(gateway => ({ value: gateway.id, label: gateway.name })))

const form = useForm({
    gateway: props.settings.gateway,
    environment: props.settings.environment,
    trigger_outcomes: [...(props.settings.trigger_outcomes ?? [])],
})

const gatewayHelp = computed(() => props.gateways.find(gateway => gateway.id === form.gateway)?.description ?? '')

function save() {
    form.put('/rme/settings', { preserveScroll: true, preserveState: true })
}

const expiresSoon = computed(() => {
    if (!props.certificate?.valid_until) return false
    return new Date(props.certificate.valid_until) - new Date() < 60 * 24 * 3600 * 1000
})

function resetForm(drawerForm) {
    drawerForm.reset()
    drawerForm.clearErrors()
}

const showCertificate = ref(false)
const certificateForm = useForm({ certificate: null, password: '' })

function submitCertificate() {
    certificateForm.post('/rme/certificate', { preserveScroll: true, onSuccess: () => { showCertificate.value = false } })
}

function removeCertificate() {
    if (!confirm('Het certificaat verwijderen? Er gaat dan niets meer naar RME tot er een nieuw is.')) return
    router.delete('/rme/certificate', { preserveScroll: true })
}

const checking = ref(false)

function check() {
    router.post('/rme/certificate/check', {}, {
        preserveScroll: true,
        onStart: () => { checking.value = true },
        onFinish: () => { checking.value = false },
    })
}

const technicianErrors = reactive({})

function forgetError(technician, field) {
    if (technicianErrors[technician.id]) delete technicianErrors[technician.id][field]
}

function saveTechnician(technician, field, value) {
    router.put(`/rme/technicians/${technician.id}`, { [field]: value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => forgetError(technician, field),
        onError: (bag) => { technicianErrors[technician.id] = { ...technicianErrors[technician.id], [field]: bag[field] } },
    })
}
</script>
