<template>
    <div :class="['mx-auto py-6', hasTimeline ? 'max-w-7xl' : 'max-w-5xl']">
        <div class="mb-8 flex items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-gray-900 dark:text-slate-100">{{ isEdit ? 'Gebruiker' : 'Nieuwe gebruiker' }}</h1>
                <p v-if="!isEdit" class="mt-1 text-sm text-gray-500 dark:text-slate-400">Voer de gegevens in om een
                    gebruiker toe te voegen.</p>
            </div>
            <TourButton v-if="!isEdit" tour="nieuwe-gebruiker" />
        </div>

        <TwoThirdsOneThird>
            <template #main>
                <div class="space-y-6">
                    <form class="space-y-6" @submit.prevent="submit">
                        <FormSection title="Profiel" subtitle="Deze informatie kan door anderen worden gezien.">
                            <div class="flex items-center gap-4">
                                <div
                                    class="h-14 w-14 rounded-full bg-gray-200 dark:bg-slate-800 flex items-center justify-center overflow-hidden text-base font-semibold text-gray-600 dark:text-slate-300 ring-1 ring-gray-300 dark:ring-slate-700">
                                    <img v-if="avatarPreview" :src="avatarPreview" class="object-cover w-full h-full" />
                                    <img v-else-if="isEdit && user?.avatar" :src="user.avatar"
                                        class="object-cover w-full h-full" />
                                    <span v-else>{{ initials(form.name) }}</span>
                                </div>
                                <div class="space-y-2">
                                    <div class="flex items-center gap-3">
                                        <label
                                            class="cursor-pointer inline-flex items-center rounded-md border border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-slate-200 shadow-sm hover:bg-gray-50 dark:hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-600">Wijzig
                                            <input @change="onAvatarChange" ref="avatarInput" type="file" accept="image/*"
                                                class="hidden" />
                                        </label>
                                        <button v-if="avatarFile" type="button" @click="clearAvatar"
                                            class="text-xs text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300">Reset</button>
                                    </div>
                                    <p class="text-[11px] text-gray-400 dark:text-slate-500">PNG, JPG tot 3MB.</p>
                                </div>
                            </div>
                            <TextInput v-model="form.name" label="Naam" data-tour="user.form.name"
                                :has-error="!!form.errors.name" :error-message="form.errors.name" />
                            <TextInput v-model="form.email" type="email" label="Email" data-tour="user.form.email"
                                :has-error="!!form.errors.email" :error-message="form.errors.email" />
                            <TextInput v-model="form.password" type="password" data-tour="user.form.password"
                                :label="isEdit ? 'Nieuw wachtwoord (optioneel)' : 'Wachtwoord'"
                                :has-error="!!form.errors.password" :error-message="form.errors.password" />
                            <div v-if="occupiesSeat" data-tour="user.form.seat">
                                <label class="block text-xs font-medium text-gray-700 dark:text-slate-300 mb-1">Soort plaats</label>
                                <div class="rounded-md ring-1 ring-inset ring-gray-300 dark:ring-slate-600 overflow-hidden bg-white dark:bg-slate-800">
                                    <label v-for="option in seatOptions" :key="option.value"
                                        class="flex items-center gap-3 px-3 py-2 cursor-pointer border-b border-gray-200 dark:border-slate-700 last:border-b-0"
                                        :class="form.seat_type === option.value ? 'bg-blue-50 dark:bg-slate-700/50' : ''">
                                        <input type="radio" v-model="form.seat_type" :value="option.value"
                                            class="text-indigo-600 dark:text-indigo-400 focus:ring-indigo-600" />
                                        <span class="text-sm text-gray-900 dark:text-white">{{ option.label }}</span>
                                        <span v-if="option.limit !== null" class="text-xs ml-auto" data-tour="user.form.seat.count"
                                            :class="option.full ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-slate-400'">
                                            {{ option.used }} van {{ option.limit }} bezet
                                        </span>
                                    </label>
                                </div>
                                <div v-if="form.errors.seat_type" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ form.errors.seat_type }}</div>
                            </div>
                            <div v-if="canAssignRoles" data-tour="user.form.roles">
                                <label class="block text-xs font-medium text-gray-700 dark:text-slate-300 mb-1">Rollen</label>
                                <ComboBox v-model="form.role_ids" :options="allRoles" multiple />
                                <div v-if="form.errors.role_ids" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ form.errors.role_ids }}
                                </div>
                                <p v-if="refusedBySeat.length" class="text-xs text-amber-700 dark:text-amber-400 mt-1">
                                    Op een {{ seatPlace(form.seat_type) }} vervalt uit deze rollen: {{ refusedBySeat.join(', ') }}.
                                </p>
                            </div>
                            <div v-if="isAdmin" data-tour="user.form.plannable">
                                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                    <input v-model="form.plannable" type="checkbox"
                                        class="h-4 w-4 rounded border-gray-300 dark:border-slate-700 text-indigo-600 dark:text-indigo-400 focus:ring-indigo-600 bg-white dark:bg-slate-800" />
                                    <span class="text-xs font-medium text-gray-700 dark:text-slate-300">Inplanbaar (zichtbaar als
                                        rij in de planner)</span>
                                </label>
                                <div v-if="form.errors.plannable" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ form.errors.plannable }}
                                </div>
                            </div>
                        </FormSection>

                        <FormSection v-if="seesHomeAddress" title="Thuisadres"
                            subtitle="Een route op de kaart kan hier beginnen en eindigen. Alleen deze persoon en wie gebruikers beheert zien het adres; wie de route plant ziet alleen het huisje op de kaart."
                            body-class="p-6 space-y-4">
                            <AddressSearch label="Zoeken" placeholder="Typ straat, huisnummer en plaats…"
                                @pick="fillHomeAddress" />
                            <div class="grid gap-4 sm:grid-cols-6">
                                <div class="sm:col-span-3">
                                    <TextInput v-model="form.home_address" label="Straat en huisnummer"
                                        :has-error="!!form.errors.home_address" :error-message="form.errors.home_address" />
                                </div>
                                <div class="sm:col-span-1">
                                    <TextInput v-model="form.home_postal_code" label="Postcode"
                                        :has-error="!!form.errors.home_postal_code"
                                        :error-message="form.errors.home_postal_code" />
                                </div>
                                <div class="sm:col-span-2">
                                    <TextInput v-model="form.home_city" label="Plaats" :has-error="!!form.errors.home_city"
                                        :error-message="form.errors.home_city" />
                                </div>
                            </div>
                        </FormSection>

                        <div class="flex items-center gap-3">
                            <button type="submit" :disabled="form.processing || !canSubmit" data-tour="user.form.submit"
                                class="inline-flex items-center gap-2 rounded-md bg-lavoro-blue px-4 py-2 text-sm font-medium text-white shadow hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed">
                                <svg v-if="form.processing" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="4">
                                    <circle cx="12" cy="12" r="10" class="opacity-25" />
                                    <path d="M4 12a8 8 0 018-8" class="opacity-75" />
                                </svg>
                                <span>{{ isEdit ? 'Opslaan' : 'Aanmaken' }}</span>
                            </button>
                            <Link :href="cancelHref"
                                class="text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300">
                            Annuleren</Link>
                        </div>
                    </form>

                    <GoogleCalendarSection v-if="isSelfEdit" :returned-from-google="props.returnedFromGoogle" />
                    <TwoFactorSection v-if="props.user && props.twoFactor" :user="props.user" :two-factor="props.twoFactor" />
                    <UserRosterWidget v-if="props.user" :user="props.user" :unavailabilities="props.unavailabilities" />
                    <UserCertificationsWidget v-if="props.user && props.certifications" :user="props.user"
                        :certifications="props.certifications" :all-certifications="props.allCertifications"
                        :can-assign="props.canAssignCertifications" />
                </div>
            </template>

            <template v-if="hasTimeline" #sidebar>
                <FormSection title="Tijdlijn" :subtitle="timelineSubtitle" body-class="p-6">
                    <TimelineComponent :activities="props.activities" subject-type="App\Models\User" />
                </FormSection>
            </template>
        </TwoThirdsOneThird>
    </div>
</template>
<script setup>
import { computed, ref } from 'vue'
import { initials, hasPermission, seatPlace } from '@/Utilities/Utilities'
import { useForm, Link, usePage } from '@inertiajs/vue3'
import TextInput from '@/Components/UI/TextInput.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import AddressSearch from '@/Components/UI/AddressSearch.vue'
import GoogleCalendarSection from '@/Components/GoogleCalendarSection.vue'
import UserRosterWidget from '@/Components/Users/UserRosterWidget.vue'
import UserCertificationsWidget from '@/Components/Users/UserCertificationsWidget.vue'
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue'
import TwoFactorSection from '@/Components/Users/TwoFactorSection.vue'
import FormSection from '@/Components/UI/FormSection.vue'
import TwoThirdsOneThird from '@/Layouts/TwoThirdsOneThird.vue'
import TourButton from '@/Components/Tour/TourButton.vue'

const props = defineProps({ user: Object, allRoles: { type: Array, default: () => [] }, unavailabilities: { type: Array, default: () => [] }, seats: { type: Object, default: () => ({}) }, occupiesSeat: { type: Boolean, default: true }, seesHomeAddress: { type: Boolean, default: false }, activities: { type: Array, default: () => [] }, historyShown: { type: Number, default: 100 }, returnedFromGoogle: { type: Boolean, default: false }, certifications: { type: Array, default: null }, allCertifications: { type: Array, default: () => [] }, canAssignCertifications: { type: Boolean, default: false }, twoFactor: { type: Object, default: null } })

const page = usePage()
const isAdmin = computed(() => !!page.props.auth?.isAdmin)
const canAssignRoles = computed(() => hasPermission('user.assign_roles'))

const isEdit = computed(() => !!props.user)
/** Your own profile is served under /me, which saves to /me and cancels back to the dashboard. */
const onOwnProfile = window.location.pathname.startsWith('/me')
const hasTimeline = computed(() => isEdit.value && props.activities.length > 0)
const timelineSubtitle = computed(() => props.activities.length >= props.historyShown
    ? `De laatste ${props.historyShown} wijzigingen aan dit account.`
    : 'Alle wijzigingen aan dit account.')
const isSelfEdit = computed(() => onOwnProfile || (isEdit.value && props.user.id === page.props.auth?.user?.id))

const form = useForm({
    name: props.user?.name || '',
    email: props.user?.email || '',
    password: '',
    avatar: null,
    role_ids: (props.user?.roles || []).map(r => r.id),
    seat_type: props.occupiesSeat ? (props.user?.seat_type || 'office') : null,
    plannable: !!props.user?.plannable,
    /**
     * Only for whoever may see it: anyone else's form would load it empty, and
     * saving that back would wipe the real address.
     */
    ...(props.seesHomeAddress ? {
        home_address: props.user?.home_address ?? '',
        home_postal_code: props.user?.home_postal_code ?? '',
        home_city: props.user?.home_city ?? '',
    } : {}),
})

const fillHomeAddress = ({ address, postal_code, city }) => {
    form.home_address = address
    form.home_postal_code = postal_code
    form.home_city = city
}

/**
 * Buiten- of binnendienst bepaalt welke plaats uit het abonnement bezet wordt.
 * Het aantal staat erbij zodat je niet pas bij het opslaan hoort dat het vol
 * is; de validatie blijft wat het tegenhoudt.
 */
const seatOptions = computed(() => ['field', 'office'].map((value) => {
    const seat = props.seats?.[value]
    const own = props.user?.seat_type === value ? 1 : 0

    return {
        value,
        label: seat?.label || (value === 'field' ? 'Buitendienst' : 'Binnendienst'),
        used: seat?.used ?? null,
        limit: seat?.limit ?? null,
        full: seat ? seat.used - own >= seat.limit : false,
    }
}))

/**
 * Een buitendienstplaats is goedkoper en draagt daarom minder rechten; welke
 * dat zijn bepaalt MajorLabel. Hier staat wat de gekozen rollen op de gekozen
 * plaats niet meegeven, zodat dat niet pas in het gebruik blijkt.
 */
const refusedBySeat = computed(() => {
    if (!form.seat_type) {
        return []
    }

    const labels = props.allRoles
        .filter((role) => form.role_ids.includes(role.id))
        .flatMap((role) => role.refused?.[form.seat_type] ?? [])

    return [...new Set(labels)].sort((a, b) => a.localeCompare(b))
})

const canSubmit = computed(() => form.name && form.email && (!isEdit.value ? form.password.length >= 8 : true))

const avatarInput = ref(null)
const avatarFile = ref(null)
const avatarPreview = ref(null)

const onAvatarChange = () => {
    const file = avatarInput.value?.files?.[0]
    if (file) {
        avatarFile.value = file
        form.avatar = file
        const reader = new FileReader()
        reader.onload = (e) => avatarPreview.value = e.target.result
        reader.readAsDataURL(file)
    }
}

const clearAvatar = () => {
    avatarFile.value = null
    avatarPreview.value = null
    form.avatar = null
    avatarInput.value.value = ''
}

const submit = () => {
    if (!isEdit.value) {
        form.post('/users')
    } else {
        form.post(onOwnProfile ? '/me' : `/users/${props.user.id}`)
    }
}

const cancelHref = onOwnProfile ? '/' : '/users/'
</script>
