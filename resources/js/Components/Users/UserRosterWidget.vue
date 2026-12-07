<script setup>
import { ref, computed, nextTick, watch } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { hasPermission, nlDateMedium } from '@/Utilities/Utilities.js'
import FoldPanel from '@/Components/UI/FoldPanel.vue'
import FormSection from '@/Components/UI/FormSection.vue'
import SelectMenuComponent from '@/Components/UI/SelectMenuComponent.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { useTour } from '@/Composables/useTour'

const props = defineProps({
    user: { type: Object, required: true },
    unavailabilities: { type: Array, default: () => [] },
})

const page = usePage()

const canManage = computed(() =>
    hasPermission('roster.manage_all') ||
    (hasPermission('roster.manage_own') && props.user.id === page.props.auth.user.id)
)

const DAY_OPTIONS = [
    { value: 0, title: 'Maandag' },
    { value: 1, title: 'Dinsdag' },
    { value: 2, title: 'Woensdag' },
    { value: 3, title: 'Donderdag' },
    { value: 4, title: 'Vrijdag' },
    { value: 5, title: 'Zaterdag' },
    { value: 6, title: 'Zondag' },
]

const REPEAT_OPTIONS = [
    { value: 'weekly',   title: 'Wekelijks' },
    { value: 'biweekly', title: 'Om de week' },
]

const showRecurringForm = ref(false)
const showHolidayForm   = ref(false)
const recurringFormRef  = ref(null)
const holidayFormRef    = ref(null)

const recurringForm = useForm({
    type:           'recurring',
    day_of_week:    null,
    start_time:     '',
    end_time:       '',
    repeat:         'weekly',
    reference_date: '',
    label:          '',
})

const holidayForm = useForm({
    type:       'holiday',
    date:       '',
    end_date:   '',
    start_time: '',
    end_time:   '',
    label:      '',
})

/** On by default: most time off is whole days; unticking it folds the times open. */
const wholeDay = ref(true)

watch(wholeDay, (whole) => {
    if (whole) {
        holidayForm.start_time = ''
        holidayForm.end_time = ''
    }
})

const recurringEntries = computed(() => props.unavailabilities.filter(u => u.type === 'recurring'))
const holidayEntries   = computed(() => props.unavailabilities.filter(u => u.type === 'holiday'))

function timeRange(entry) {
    return `${entry.start_time.slice(0, 5)} – ${entry.end_time.slice(0, 5)}`
}

function spansDays(entry) {
    return !!entry.end_date && entry.end_date !== entry.date
}

/** "7 apr 2027", "7 apr 2027, 08:00 – 12:00" or "1 dec 2026 – 5 dec 2026, elke dag 13:00 – 17:00". */
function holidayWhen(entry) {
    const days = spansDays(entry)
        ? `${nlDateMedium(entry.date)} – ${nlDateMedium(entry.end_date)}`
        : nlDateMedium(entry.date)

    return entry.start_time
        ? `${days}, ${spansDays(entry) ? 'elke dag ' : ''}${timeRange(entry)}`
        : days
}

function dayLabel(dow) {
    return DAY_OPTIONS.find(d => d.value === dow)?.title ?? String(dow)
}

function closeRecurringForm() {
    showRecurringForm.value = false
    recurringForm.reset()
    recurringForm.clearErrors()
}

function closeHolidayForm() {
    showHolidayForm.value = false
    holidayForm.reset()
    holidayForm.clearErrors()
    wholeDay.value = true
}

function submitRecurring() {
    recurringForm.post(`/users/${props.user.id}/unavailabilities`, {
        preserveScroll: true,
        only: ['unavailabilities'],
        onSuccess: closeRecurringForm,
    })
}

function submitHoliday() {
    holidayForm.post(`/users/${props.user.id}/unavailabilities`, {
        preserveScroll: true,
        only: ['unavailabilities'],
        onSuccess: closeHolidayForm,
    })
}

function destroy(id) {
    router.delete(
        `/users/${props.user.id}/unavailabilities/${id}`,
        { preserveScroll: true, only: ['unavailabilities'] }
    )
}

/** Een formulier onderaan de pagina valt half buiten beeld; de rondleiding schuift het er helemaal in. */
async function bringIntoView(element) {
    await nextTick()
    element.value?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}

/** De rondleiding klapt de formulieren open om ze te laten zien, en daarna weer dicht en leeg. */
function opensForm(shown, close, element) {
    return async () => {
        if (!canManage.value || shown.value) return null
        shown.value = true
        await bringIntoView(element)

        return close
    }
}

useTour('rooster', {
    openRecurringForm: opensForm(showRecurringForm, closeRecurringForm, recurringFormRef),
    openHolidayForm: opensForm(showHolidayForm, closeHolidayForm, holidayFormRef),
    chooseBiweekly: async () => {
        if (!showRecurringForm.value || recurringForm.repeat === 'biweekly') return null
        const previous = recurringForm.repeat
        recurringForm.repeat = 'biweekly'
        await bringIntoView(recurringFormRef)

        return () => { recurringForm.repeat = previous }
    },
})
</script>

<template>
    <FormSection v-if="canManage" title="Rooster" subtitle="Wanneer deze persoon niet ingepland kan worden."
        data-tour="roster.section">
        <template #actions>
            <TourButton tour="rooster" label="Uitleg" data-tour="roster.tour" />
        </template>

        <div>
            <h3 class="text-sm font-semibold text-gray-900 dark:text-slate-100 mb-2">Vaste vrije momenten</h3>

            <div v-if="recurringEntries.length"
                 class="divide-y divide-gray-100 dark:divide-slate-700 border border-gray-200 dark:border-slate-700 rounded mb-3">
                <div v-for="entry in recurringEntries" :key="entry.id"
                     class="flex items-center justify-between px-3 py-2 text-sm text-gray-700 dark:text-gray-300">
                    <span>
                        {{ dayLabel(entry.day_of_week) }},
                        {{ timeRange(entry) }}
                        <span class="text-gray-400 ml-1">
                            ({{ entry.repeat === 'weekly' ? 'wekelijks' : 'om de week' }})
                        </span>
                        <span v-if="entry.label" class="text-gray-400 ml-1">— {{ entry.label }}</span>
                    </span>
                    <button type="button" @click="destroy(entry.id)" data-tour="roster.remove"
                            class="ml-3 text-red-400 hover:text-red-600 dark:hover:text-red-400 text-base leading-none">×</button>
                </div>
            </div>
            <p v-else class="text-sm text-gray-400 mb-3">Geen vaste vrije momenten.</p>

            <button v-if="!showRecurringForm" type="button"
                    @click="showRecurringForm = true"
                    class="text-sm text-blue-600 dark:text-blue-400 hover:underline">+ Toevoegen</button>

            <form v-else ref="recurringFormRef" @submit.prevent="submitRecurring" data-tour="roster.recurring.form"
                  class="mt-3 space-y-4 rounded-md border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800/50 p-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div data-tour="roster.recurring.day">
                        <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-gray-300 mb-2">Dag</label>
                        <SelectMenuComponent v-model="recurringForm.day_of_week" :options="DAY_OPTIONS" label="Kies dag" compact />
                        <p v-if="recurringForm.errors.day_of_week" class="mt-2 text-sm text-red-600 dark:text-red-400">
                            {{ recurringForm.errors.day_of_week }}
                        </p>
                    </div>
                    <div data-tour="roster.recurring.repeat">
                        <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-gray-300 mb-2">Herhaling</label>
                        <SelectMenuComponent v-model="recurringForm.repeat" :options="REPEAT_OPTIONS" compact />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2" data-tour="roster.recurring.times">
                    <TextInput v-model="recurringForm.start_time" type="time" label="Begintijd"
                               :has-error="!!recurringForm.errors.start_time" :error-message="recurringForm.errors.start_time" />
                    <TextInput v-model="recurringForm.end_time" type="time" label="Eindtijd"
                               :has-error="!!recurringForm.errors.end_time" :error-message="recurringForm.errors.end_time" />
                </div>

                <TextInput v-if="recurringForm.repeat === 'biweekly'" v-model="recurringForm.reference_date" type="date"
                           label="Eerste keer" data-tour="roster.recurring.first"
                           :has-error="!!recurringForm.errors.reference_date" :error-message="recurringForm.errors.reference_date" />

                <TextInput v-model="recurringForm.label" label="Label (optioneel)" placeholder="bijv. Parttime dag"
                           data-tour="roster.recurring.label"
                           :has-error="!!recurringForm.errors.label" :error-message="recurringForm.errors.label" />

                <div class="flex gap-2">
                    <button type="submit" :disabled="recurringForm.processing" data-tour="roster.save"
                            class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded">
                        Opslaan
                    </button>
                    <button type="button" @click="closeRecurringForm"
                            class="px-3 py-1.5 text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300">
                        Annuleren
                    </button>
                </div>
            </form>
        </div>

        <div>
            <h3 class="text-sm font-semibold text-gray-900 dark:text-slate-100 mb-2">Vrije dagen</h3>

            <div v-if="holidayEntries.length"
                 class="divide-y divide-gray-100 dark:divide-slate-700 border border-gray-200 dark:border-slate-700 rounded mb-3">
                <div v-for="entry in holidayEntries" :key="entry.id"
                     class="flex items-center justify-between px-3 py-2 text-sm text-gray-700 dark:text-gray-300">
                    <span>
                        {{ holidayWhen(entry) }}
                        <span v-if="entry.label" class="text-gray-400 ml-1">— {{ entry.label }}</span>
                    </span>
                    <button type="button" @click="destroy(entry.id)" data-tour="roster.remove"
                            class="ml-3 text-red-400 hover:text-red-600 dark:hover:text-red-400 text-base leading-none">×</button>
                </div>
            </div>
            <p v-else class="text-sm text-gray-400 mb-3">Geen vrije dagen.</p>

            <button v-if="!showHolidayForm" type="button"
                    @click="showHolidayForm = true"
                    class="text-sm text-blue-600 dark:text-blue-400 hover:underline">+ Toevoegen</button>

            <form v-else ref="holidayFormRef" @submit.prevent="submitHoliday" data-tour="roster.holidays.form"
                  class="mt-3 space-y-4 rounded-md border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800/50 p-4">
                <div class="grid gap-4 sm:grid-cols-2" data-tour="roster.holidays.period">
                    <TextInput v-model="holidayForm.date" type="date" label="Van" data-tour="roster.holidays.from"
                               :has-error="!!holidayForm.errors.date" :error-message="holidayForm.errors.date" />
                    <TextInput v-model="holidayForm.end_date" type="date" label="Tot en met (optioneel)"
                               :min="holidayForm.date"
                               :has-error="!!holidayForm.errors.end_date" :error-message="holidayForm.errors.end_date" />
                </div>

                <div>
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input v-model="wholeDay" type="checkbox"
                               class="h-4 w-4 rounded border-gray-300 dark:border-slate-700 text-indigo-600 dark:text-indigo-400 focus:ring-indigo-600 bg-white dark:bg-slate-800" />
                        <span class="text-sm font-medium text-gray-900 dark:text-gray-300">Hele dag</span>
                    </label>
                    <FoldPanel :open="!wholeDay">
                        <div class="grid gap-4 pt-4 sm:grid-cols-2">
                            <TextInput v-model="holidayForm.start_time" type="time" label="Begintijd"
                                       :has-error="!!holidayForm.errors.start_time" :error-message="holidayForm.errors.start_time" />
                            <TextInput v-model="holidayForm.end_time" type="time" label="Eindtijd"
                                       :has-error="!!holidayForm.errors.end_time" :error-message="holidayForm.errors.end_time" />
                        </div>
                        <p v-if="spansDays(holidayForm)" class="mt-2 text-xs text-gray-500 dark:text-slate-400">
                            Deze tijden gelden op elke dag van de periode.
                        </p>
                    </FoldPanel>
                </div>

                <TextInput v-model="holidayForm.label" label="Label (optioneel)" placeholder="bijv. Vakantie"
                           data-tour="roster.holidays.label"
                           :has-error="!!holidayForm.errors.label" :error-message="holidayForm.errors.label" />

                <div class="flex gap-2">
                    <button type="submit" :disabled="holidayForm.processing" data-tour="roster.save"
                            class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded">
                        Opslaan
                    </button>
                    <button type="button" @click="closeHolidayForm"
                            class="px-3 py-1.5 text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300">
                        Annuleren
                    </button>
                </div>
            </form>
        </div>
    </FormSection>
</template>
