<template>
    <header class="mb-6 flex items-center gap-4">
        <div class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-blue-50 dark:bg-blue-900/30">
            <Settings class="size-7 text-lavoro-blue" />
        </div>
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-slate-100">Instellingen</h1>
            <p class="text-sm text-gray-500 dark:text-slate-400">Wat voor het hele bedrijf geldt, per onderdeel van Lavoro.</p>
        </div>
    </header>

    <ChaptersComponent v-model="chapter">
        <ChapterHeaders>
            <ChapterHeader v-for="(item, index) in CHAPTERS" :key="item.label" :index="index">
                <span class="inline-flex items-center gap-2"><component :is="item.icon" class="size-4" /> {{ item.label }}</span>
            </ChapterHeader>
        </ChapterHeaders>
        <ChapterContents>
            <template #chapter-0>
                <div class="max-w-5xl space-y-4">
                    <SettingRow title="Opmerkingen en foto's">
                        <template #description>
                            Voor iedereen, op een werkbon in de standaardweergave en in de monteursweergave. Losse
                            blokken: interne en externe opmerkingen en foto's elk in een eigen blok. Tabbladen: één blok
                            opmerkingen en één blok foto's, elk met een schakelaar tussen Intern en Extern (klant). Eén
                            lijst: alle opmerkingen onder elkaar, bij elke opmerking staat of ze intern of extern is en
                            dat kies je bij het plaatsen; de foto's staan dan met tabbladen.
                        </template>
                        <SegmentedToggle v-model="layoutForm.value" :options="LAYOUT_OPTIONS"
                            @update:model-value="save(layoutForm, 'serviceorder-remarks-photos-layout')" />
                        <template #illustration>
                            <IllustrationRemarksLayout :layout="layoutForm.value" />
                        </template>
                    </SettingRow>

                    <SettingRow title="Minimum om een werkbon te sluiten">
                        <template #description>
                            Hoeveel foto's en opmerkingen er op een werkbon moeten staan voordat hij gesloten kan worden,
                            voor de klant en intern apart geteld. Met een aantal tekens tellen alleen opmerkingen die zo
                            lang zijn mee; opmerkingen boven het minimum mogen korter. Zet een veld op 0 voor geen minimum.
                        </template>
                        <form class="space-y-4" @submit.prevent="save(minimumsForm, 'serviceorder-minimums')">
                            <div class="grid grid-cols-2 gap-4">
                                <div v-for="field in MINIMUM_FIELDS" :key="field.key">
                                    <label :for="'minimum-' + field.key"
                                        class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1">{{ field.label }}</label>
                                    <input :id="'minimum-' + field.key" v-model.number="minimumsForm[field.key]" type="number"
                                        :class="[INPUT, 'w-24']" />
                                    <p v-if="minimumsForm.errors[field.key]" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                        {{ minimumsForm.errors[field.key] }}
                                    </p>
                                </div>
                            </div>
                            <button type="submit" :disabled="minimumsForm.processing" :class="BUTTON">Opslaan</button>
                        </form>
                        <template #illustration>
                            <IllustrationMinimums :minimums="minimumsForm.data()" />
                        </template>
                    </SettingRow>

                    <SettingRow title="Foto's per plandag op een werkbon">
                        <template #description>
                            Op elke dag dat een werkbon gepland is, moeten er minstens zoveel foto's bij de werkbon komen
                            voordat de monteurs van die dag hun tijden kunnen afronden. Foto's voor de klant en interne
                            foto's tellen allebei mee, en ze tellen ook gewoon mee voor het minimum om te sluiten hierboven.
                            Een foto vult altijd de oudste plandag aan die er nog te weinig heeft, dus vergeten foto's kun
                            je later nog toevoegen.
                            Kies of de ontbrekende foto's iedereen op de afspraak tegenhouden, of alleen de
                            hoofdverantwoordelijke van de werkbon. 0 is geen minimum.
                        </template>
                        <form class="space-y-4" @submit.prevent="save(dailyPhotosForm, 'daily-photos')">
                            <div>
                                <div class="flex items-center gap-2">
                                    <input id="daily-photo-minimum" v-model.number="dailyPhotosForm.minimum" type="number"
                                        aria-label="Foto's per plandag" :class="[INPUT, 'w-24']" />
                                    <span class="text-sm text-gray-700 dark:text-slate-300">foto's per plandag</span>
                                </div>
                                <p v-if="dailyPhotosForm.errors.minimum" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                    {{ dailyPhotosForm.errors.minimum }}
                                </p>
                            </div>
                            <div>
                                <p class="mb-1 text-sm text-gray-700 dark:text-slate-300">Wie kan zonder foto's niet afronden</p>
                                <SegmentedToggle v-model="dailyPhotosForm.enforcement" :options="ENFORCEMENT_OPTIONS"
                                    @update:model-value="save(dailyPhotosForm, 'daily-photos')" />
                                <p v-if="dailyPhotosForm.errors.enforcement" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                    {{ dailyPhotosForm.errors.enforcement }}
                                </p>
                            </div>
                            <button type="submit" :disabled="dailyPhotosForm.processing" :class="BUTTON">Opslaan</button>
                        </form>
                        <template #illustration>
                            <IllustrationDailyPhotos :minimum="dailyPhotosForm.minimum" :enforcement="dailyPhotosForm.enforcement" />
                        </template>
                    </SettingRow>

                    <SettingRow title="Afsluitende tekst">
                        <template #description>
                            Deze tekst wordt onderaan de werkbon-PDF getoond, direct boven de voettekst.
                        </template>
                        <form class="space-y-4" @submit.prevent="save(closingTextForm, 'serviceorder-closing-text')">
                            <TipTapEditor v-model="closingTextForm.serviceorder_closing_text"
                                :has-error="Boolean(closingTextForm.errors.serviceorder_closing_text)" />
                            <p v-if="closingTextForm.errors.serviceorder_closing_text" class="text-xs text-red-600 dark:text-red-400">
                                {{ closingTextForm.errors.serviceorder_closing_text }}
                            </p>
                            <button type="submit" :disabled="closingTextForm.processing" :class="BUTTON">Opslaan</button>
                        </form>
                        <template #illustration>
                            <IllustrationClosingText :html="closingTextForm.serviceorder_closing_text ?? ''" />
                        </template>
                    </SettingRow>
                </div>
            </template>

            <template #chapter-1>
                <div class="max-w-5xl space-y-4">
                    <SettingRow title="Onbeschikbaarheid overschrijven toestaan">
                        <template #description>
                            Wanneer ingeschakeld kunnen planners een afspraak inplannen op een geblokkeerd tijdslot na
                            bevestiging.
                        </template>
                        <template #switch>
                            <SwitchComponent v-model="overrideForm.value" @update="save(overrideForm, 'allow-override-unavailability')" />
                        </template>
                        <template #illustration>
                            <IllustrationOverride :allowed="overrideForm.value" />
                        </template>
                    </SettingRow>

                    <SettingRow title="Afspraakherinnering">
                        <template #description>
                            Hoeveel minuten voor het begin van een afspraak de monteurs die erop staan een herinnering
                            krijgen, met de route en het nummer van de klant. Iedereen kan de herinnering voor zichzelf
                            uitzetten onder Meldingen.
                        </template>
                        <form class="space-y-4" @submit.prevent="save(reminderForm, 'appointment-reminder')">
                            <div>
                                <div class="flex items-center gap-2">
                                    <input id="appointment-reminder-minutes" v-model.number="reminderForm.minutes" type="number"
                                        aria-label="Minuten van tevoren" :class="[INPUT, 'w-24']" />
                                    <span class="text-sm text-gray-700 dark:text-slate-300">minuten van tevoren</span>
                                </div>
                                <p v-if="reminderForm.errors.minutes" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                    {{ reminderForm.errors.minutes }}
                                </p>
                            </div>
                            <button type="submit" :disabled="reminderForm.processing" :class="BUTTON">Opslaan</button>
                        </form>
                        <template #illustration>
                            <IllustrationReminder :minutes="reminderForm.minutes" />
                        </template>
                    </SettingRow>
                </div>
            </template>

            <template #chapter-2>
                <div class="max-w-5xl space-y-4">
                    <SettingRow title="Machines onder een onderhoudscontract verbergen">
                        <template #description>
                            Voor iedereen, in de lijst en op de kaart; een lopend contract maakt zijn werkbonnen zelf aan.
                            Staat dit uit, dan kiest ieder die onderhoudscontracten mag inzien het zelf, met de knoppen
                            Contractmachines boven de lijst.
                        </template>
                        <template #switch>
                            <SwitchComponent v-model="contractAssetsForm.value" @update="save(contractAssetsForm, 'upcoming-contract-assets')" />
                        </template>
                        <template #illustration>
                            <IllustrationContractAssets :hidden="contractAssetsForm.value" />
                        </template>
                    </SettingRow>

                    <SettingRow title="Kleuren op de kaart">
                        <template #description>
                            De kleuren van de spelden en de legenda. Een adres krijgt de kleur van de eerste groep
                            waarbinnen zijn eerstvolgende keuring valt; wat na de laatste groep komt, krijgt de kleur van
                            Later.
                        </template>
                        <form class="space-y-3" @submit.prevent="submitMapDueColors">
                            <div class="flex items-center gap-3">
                                <input type="color" v-model="mapDueForm.expired" :class="COLOR_INPUT" aria-label="Kleur voor verlopen" />
                                <span class="text-sm text-gray-700 dark:text-slate-300">Verlopen</span>
                            </div>
                            <p v-if="mapDueForm.errors.expired" class="text-xs text-red-600 dark:text-red-400">{{ mapDueForm.errors.expired }}</p>

                            <div v-for="(band, index) in mapDueForm.bands" :key="index">
                                <div class="flex items-center gap-3">
                                    <input type="color" v-model="band.color" :class="COLOR_INPUT" aria-label="Kleur van de groep" />
                                    <span class="text-sm text-gray-700 dark:text-slate-300">Binnen</span>
                                    <input type="number" v-model.number="band.days" aria-label="Dagen" :class="[INPUT, 'w-20']" />
                                    <span class="text-sm text-gray-700 dark:text-slate-300">{{ band.days === 1 ? 'dag' : 'dagen' }}</span>
                                    <button type="button" title="Groep verwijderen" class="text-gray-400 hover:text-red-600 dark:hover:text-red-400"
                                        @click="removeDueBand(index)">
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                                <p v-if="mapDueForm.errors[`bands.${index}.days`]" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                    {{ mapDueForm.errors[`bands.${index}.days`] }}
                                </p>
                                <p v-if="mapDueForm.errors[`bands.${index}.color`]" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                    {{ mapDueForm.errors[`bands.${index}.color`] }}
                                </p>
                            </div>

                            <button type="button" class="flex items-center gap-1 text-sm text-lavoro-blue dark:text-blue-400 hover:underline"
                                @click="addDueBand">
                                <Plus class="size-4" />
                                Groep toevoegen
                            </button>
                            <p v-if="mapDueForm.errors.bands" class="text-xs text-red-600 dark:text-red-400">{{ mapDueForm.errors.bands }}</p>

                            <div class="flex items-center gap-3">
                                <input type="color" v-model="mapDueForm.later" :class="COLOR_INPUT" aria-label="Kleur voor later" />
                                <span class="text-sm text-gray-700 dark:text-slate-300">Later</span>
                            </div>
                            <p v-if="mapDueForm.errors.later" class="text-xs text-red-600 dark:text-red-400">{{ mapDueForm.errors.later }}</p>

                            <div class="flex items-center gap-4 pt-2">
                                <button type="submit" :disabled="mapDueForm.processing" :class="BUTTON">Opslaan</button>
                                <button type="button" class="text-sm text-gray-600 dark:text-slate-400 hover:underline"
                                    @click="loadDueColors(mapDueColorsDefaults)">
                                    Standaardkleuren terugzetten
                                </button>
                            </div>
                        </form>
                        <template #illustration>
                            <IllustrationMapColors :expired="mapDueForm.expired" :bands="mapDueForm.bands" :later="mapDueForm.later" />
                        </template>
                    </SettingRow>
                </div>
            </template>

            <template #chapter-3>
                <div class="max-w-5xl space-y-4">
                    <SettingRow title="Meting buiten de maximale afwijking blokkeert een uitkomst">
                        <template #description>
                            Valt een aflezing buiten de maximale afwijking van zijn keurpunt, of verschillen twee vergeleken
                            metingen te veel, dan kan niemand op die keuring de uitkomsten kiezen die je hieronder aanzet.
                            Staat dit uit, dan wordt de afwijking alleen gemarkeerd. Afkeur blijft altijd mogelijk.
                        </template>
                        <template #switch>
                            <SwitchComponent v-model="faultBlockingForm.enabled" @update="save(faultBlockingForm, 'fault-blocking')" />
                        </template>
                        <div class="grid transition-[grid-template-rows] duration-300 ease-out motion-reduce:transition-none"
                            :class="faultBlockingForm.enabled ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                            <div class="overflow-hidden">
                                <p class="mb-2 text-sm font-medium text-gray-700 dark:text-slate-300">Geblokkeerde uitkomsten</p>
                                <div role="group" aria-label="Geblokkeerde uitkomsten" class="flex flex-wrap gap-2">
                                    <button v-for="option in faultBlocking.options" :key="option.id" type="button"
                                        :aria-pressed="faultBlockingForm.outcomes.includes(option.id)"
                                        class="flex h-9 items-center gap-1.5 rounded-full border-[1.5px] px-3 text-sm font-semibold transition-colors duration-200"
                                        :class="faultBlockingForm.outcomes.includes(option.id)
                                            ? 'border-red-300 bg-red-50 text-red-700 dark:border-red-700 dark:bg-red-900/30 dark:text-red-300'
                                            : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-300'"
                                        @click="toggleBlockedOutcome(option.id)">
                                        <Lock v-if="faultBlockingForm.outcomes.includes(option.id)" class="size-3.5" />
                                        {{ option.name }}
                                    </button>
                                </div>
                                <p v-if="faultBlockingForm.errors.outcomes" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                    {{ faultBlockingForm.errors.outcomes }}
                                </p>
                            </div>
                        </div>
                        <template #illustration>
                            <IllustrationFaultBlocking :enabled="faultBlockingForm.enabled" :outcomes="faultBlockingForm.outcomes" />
                        </template>
                    </SettingRow>

                    <SettingRow title="Alleen wie gecertificeerd is vult een keuring in">
                        <template #description>
                            Een keuring vraagt de certificeringen van zijn product en producttype (Gebruikers →
                            Certificeringen, Vereist voor). Staat dit aan, dan kan wie er een mist of een verlopen heeft
                            de keuring alleen bekijken. Staat het uit, dan krijgt hij een waarschuwing en vult hij hem
                            gewoon in.
                        </template>
                        <template #switch>
                            <SwitchComponent v-model="certificationsForm.value" @update="save(certificationsForm, 'certifications-restrict')" />
                        </template>
                        <template #illustration>
                            <IllustrationCertifications :restricts="certificationsForm.value" />
                        </template>
                    </SettingRow>
                </div>
            </template>

            <template #chapter-4>
                <div class="max-w-5xl space-y-4">
                    <SettingRow title="Locatie van monteurs volgen">
                        <template #description>
                            Alleen binnen deze tijden en op deze dagen deelt de app de locatie van monteurs, voor de
                            monteurkaart in de planner. Daarbuiten staat er "Locatie gepauzeerd buiten werktijd" op hun
                            telefoon.
                        </template>
                        <form class="space-y-5" @submit.prevent="save(locationForm, 'location-tracking')">
                            <div class="flex gap-4">
                                <div>
                                    <label for="tracking-start" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1">Starttijd</label>
                                    <input id="tracking-start" type="time" v-model="locationForm.start" :class="INPUT" />
                                    <p v-if="locationForm.errors.start" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ locationForm.errors.start }}</p>
                                </div>
                                <div>
                                    <label for="tracking-end" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1">Eindtijd</label>
                                    <input id="tracking-end" type="time" v-model="locationForm.end" :class="INPUT" />
                                    <p v-if="locationForm.errors.end" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ locationForm.errors.end }}</p>
                                </div>
                            </div>

                            <div>
                                <span class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">Dagen</span>
                                <div class="flex gap-2 flex-wrap">
                                    <button v-for="day in WEEKDAYS" :key="day.value" type="button" @click="toggleDay(day.value)" :class="[
                                        'px-3 py-1.5 rounded-md text-sm font-medium border transition-colors',
                                        locationForm.days.includes(day.value)
                                            ? 'bg-lavoro-blue border-lavoro-blue text-white'
                                            : 'bg-white dark:bg-slate-900 border-gray-300 dark:border-slate-600 text-gray-700 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-800/50',
                                    ]">
                                        {{ day.label }}
                                    </button>
                                </div>
                                <p v-if="locationForm.errors.days" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ locationForm.errors.days }}</p>
                            </div>

                            <button type="submit" :disabled="locationForm.processing" :class="BUTTON">Opslaan</button>
                        </form>
                        <template #illustration>
                            <IllustrationLocationTracking :start="locationForm.start" :end="locationForm.end" :days="locationForm.days" />
                        </template>
                    </SettingRow>
                </div>
            </template>
        </ChapterContents>
    </ChaptersComponent>
</template>

<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { WEEKDAYS } from '@/Utilities/Utilities'
import { CalendarDays, ClipboardCheck, ClipboardList, Gauge, Lock, MapPin, Plus, Settings, Trash2 } from '@lucide/vue'
import ChaptersComponent from '@/Components/Chapters/ChaptersComponent.vue'
import ChapterHeaders from '@/Components/Chapters/ChapterHeaders.vue'
import ChapterHeader from '@/Components/Chapters/ChapterHeader.vue'
import ChapterContents from '@/Components/Chapters/ChapterContents.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import TipTapEditor from '@/Components/UI/TipTapEditor.vue'
import SettingRow from '@/Components/Settings/SettingRow.vue'
import IllustrationRemarksLayout from '@/Components/Settings/Illustrations/IllustrationRemarksLayout.vue'
import IllustrationMinimums from '@/Components/Settings/Illustrations/IllustrationMinimums.vue'
import IllustrationClosingText from '@/Components/Settings/Illustrations/IllustrationClosingText.vue'
import IllustrationOverride from '@/Components/Settings/Illustrations/IllustrationOverride.vue'
import IllustrationReminder from '@/Components/Settings/Illustrations/IllustrationReminder.vue'
import IllustrationDailyPhotos from '@/Components/Settings/Illustrations/IllustrationDailyPhotos.vue'
import IllustrationContractAssets from '@/Components/Settings/Illustrations/IllustrationContractAssets.vue'
import IllustrationCertifications from '@/Components/Settings/Illustrations/IllustrationCertifications.vue'
import IllustrationMapColors from '@/Components/Settings/Illustrations/IllustrationMapColors.vue'
import IllustrationLocationTracking from '@/Components/Settings/Illustrations/IllustrationLocationTracking.vue'
import IllustrationFaultBlocking from '@/Components/Settings/Illustrations/IllustrationFaultBlocking.vue'

/**
 * De instellingen die voor het hele bedrijf gelden, een tabblad per onderdeel.
 * Elke instelling heeft een kleine schets van wat ze doet, die meebeweegt met
 * wat er is ingevuld, ook voordat het is opgeslagen.
 */
const props = defineProps({
    locationTracking: { type: Object, required: true },
    serviceOrderClosingText: { type: String, default: '' },
    allowOverrideUnavailability: { type: Boolean, default: false },
    serviceOrderMinimums: { type: Object, required: true },
    remarksAndPhotosLayout: { type: String, required: true },
    remarksAndPhotosLayouts: { type: Array, required: true },
    mapDueColors: { type: Object, required: true },
    mapDueColorsDefaults: { type: Object, required: true },
    appointmentReminderMinutes: { type: Number, required: true },
    dailyPhotos: { type: Object, required: true },
    dailyPhotosEnforcements: { type: Array, required: true },
    upcomingHideContractAssets: { type: Boolean, default: false },
    certificationsRestrict: { type: Boolean, default: false },
    faultBlocking: { type: Object, required: true },
})

const CHAPTERS = [
    { label: 'Werkbonnen', icon: ClipboardList },
    { label: 'Planning', icon: CalendarDays },
    { label: 'Aankomende keuringen', icon: ClipboardCheck },
    { id: 'periodieke-controles', label: 'Periodieke controles', icon: Gauge },
    { label: 'Locatie', icon: MapPin },
]

/** Another page links to its own setting with ?onderdeel=<id>; without one the first tab opens. */
const linked = new URLSearchParams(window.location.search).get('onderdeel')
const chapter = ref(Math.max(0, CHAPTERS.findIndex(item => linked !== null && item.id === linked)))

const MINIMUM_FIELDS = [
    { key: 'images', label: "Foto's voor de klant" },
    { key: 'internal_images', label: "Interne foto's" },
    { key: 'remarks', label: 'Opmerkingen voor de klant' },
    { key: 'internal_remarks', label: 'Interne opmerkingen' },
    { key: 'remarks_length', label: 'Tekens per opmerking voor de klant' },
    { key: 'internal_remarks_length', label: 'Tekens per interne opmerking' },
]

const INPUT = 'rounded-md border-gray-300 dark:border-slate-600 shadow-sm text-sm focus:border-lavoro-blue focus:ring-lavoro-blue bg-white dark:bg-slate-900'
const BUTTON = 'inline-flex items-center rounded-md bg-lavoro-blue px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-lavoro-blue disabled:opacity-50'
const COLOR_INPUT = 'h-8 w-8 shrink-0 cursor-pointer rounded border border-gray-300 dark:border-slate-600 bg-white dark:bg-slate-900 p-0.5'

/** Saves one setting, and stays on the open tab where it was scrolled to. */
const save = (form, setting, options = {}) => form.put('/admin/settings/' + setting, {
    preserveScroll: true,
    preserveState: true,
    ...options,
})

const LAYOUT_OPTIONS = props.remarksAndPhotosLayouts.map(({ id, name }) => ({ value: id, label: name }))
const ENFORCEMENT_OPTIONS = props.dailyPhotosEnforcements.map(({ id, name }) => ({ value: id, label: name }))

const layoutForm = useForm({ value: props.remarksAndPhotosLayout })
const minimumsForm = useForm({ ...props.serviceOrderMinimums })
const closingTextForm = useForm({ serviceorder_closing_text: props.serviceOrderClosingText })
const overrideForm = useForm({ value: props.allowOverrideUnavailability })
const reminderForm = useForm({ minutes: props.appointmentReminderMinutes })
const dailyPhotosForm = useForm({ ...props.dailyPhotos })
const faultBlockingForm = useForm({ enabled: props.faultBlocking.enabled, outcomes: [...props.faultBlocking.outcomes] })

/** Each outcome is held back or not by a tap on it, saved at once. */
function toggleBlockedOutcome(id) {
    const index = faultBlockingForm.outcomes.indexOf(id)
    if (index === -1) faultBlockingForm.outcomes.push(id)
    else faultBlockingForm.outcomes.splice(index, 1)
    save(faultBlockingForm, 'fault-blocking')
}

const contractAssetsForm = useForm({ value: props.upcomingHideContractAssets })
const certificationsForm = useForm({ value: props.certificationsRestrict })
const locationForm = useForm({
    start: props.locationTracking.start,
    end: props.locationTracking.end,
    days: [...props.locationTracking.days],
})

const copyDueColors = ({ expired, bands, later }) => ({
    expired,
    bands: bands.map((band) => ({ ...band })),
    later,
})

const mapDueForm = useForm(copyDueColors(props.mapDueColors))

const loadDueColors = (colors) => Object.assign(mapDueForm, copyDueColors(colors))

function addDueBand() {
    const lastDays = Number(mapDueForm.bands.at(-1)?.days) || 0
    mapDueForm.bands.push({ days: lastDays + 30, color: '#6b7280' })
}

function removeDueBand(index) {
    mapDueForm.bands.splice(index, 1)
    mapDueForm.clearErrors()
}

function toggleDay(value) {
    const index = locationForm.days.indexOf(value)
    if (index === -1) {
        locationForm.days.push(value)
    } else {
        locationForm.days.splice(index, 1)
    }
}

function submitMapDueColors() {
    save(mapDueForm, 'map-due-colors', { onSuccess: () => loadDueColors(props.mapDueColors) })
}
</script>
