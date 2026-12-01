<template>
    <div v-if="isMine || showsCancellation || canRelease || executeOthersTarget" class="flex items-center gap-1"
        :data-tour="isMine ? 'planner.execution' : null" @click.stop @pointerdown.stop>
        <template v-if="isMine">
            <template v-if="status === 'Afgerond'">
                <Check v-if="!labelled" class="size-4 text-green-600 dark:text-green-400" v-tooltip="'Tijden geregistreerd'" />
            </template>

            <template v-else-if="status === 'Geannuleerd'">
                <Ban v-if="!labelled" class="size-4 text-gray-400" v-tooltip="'Geannuleerd'" />
            </template>

            <template v-else>
                <button type="button" v-tooltip="labelled ? null : 'Tijden en handtekening registreren'" data-tour="planner.execution.times"
                    :class="labelled
                        ? 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-lavoro-sm bg-lavoro-blue px-3 py-2 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-40'
                        : 'p-1 rounded text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-900/20 disabled:opacity-40'"
                    :disabled="busy" @click="openModal">
                    <Clock class="size-4" />
                    <template v-if="labelled">Tijden invullen</template>
                </button>
                <button type="button" v-tooltip="labelled ? null : 'Annuleren'" data-tour="planner.execution.cancel"
                    :class="labelled
                        ? 'whitespace-nowrap rounded-lavoro-sm px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-40 dark:text-red-400 dark:hover:bg-red-900/20'
                        : 'p-1 rounded text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 disabled:opacity-40'"
                    :disabled="busy" @click="cancel">
                    <template v-if="labelled">Annuleren</template>
                    <X v-else class="size-4" />
                </button>
            </template>
        </template>

        <Ban v-if="showsCancellation" class="size-4 text-gray-400"
            v-tooltip="`Geannuleerd door ${rowExecution.name}`" />

        <button v-if="canRelease" type="button" v-tooltip="releaseCopy.tooltip" data-tour="planner.execution.release"
            class="p-1 rounded text-amber-600 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-900/20 disabled:opacity-40"
            :disabled="busy" @click="release">
            <RotateCcw class="size-4" />
        </button>

        <button v-if="executeOthersTarget" type="button" data-tour="planner.execution.others"
            v-tooltip="`Tijden invullen namens ${executeOthersTarget.name}`"
            class="p-1 rounded text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-900/20 disabled:opacity-40"
            :disabled="busy" @click="openModalForOther">
            <UserPen class="size-4" />
        </button>

        <ExecutionModal v-if="modalOpen" :open="modalOpen"
            :initial-signature="editSignature" :busy="busy"
            @update:open="modalOpen = $event" @confirm="onModalConfirm">
            <div class="grid grid-cols-2 gap-3">
                <p v-if="targetUserName" class="col-span-2 text-xs text-gray-500 dark:text-slate-400">
                    Namens: {{ targetUserName }}
                </p>
                <TextInput v-model="editStart" type="time" label="Starttijd"
                    :has-error="!!errors.actual_start" :error-message="errors.actual_start" />
                <TextInput v-model="editEnd" type="time" label="Eindtijd"
                    :has-error="!!errors.actual_end" :error-message="errors.actual_end" />
                <TextInput v-model="editTravelTime" type="number" min="0" max="1440" label="Reistijd (min)"
                    :has-error="!!errors.travel_time_minutes" :error-message="errors.travel_time_minutes" />
                <TextInput v-model="editBreaktime" type="number" min="0" max="1440" label="Pauze (min)"
                    :has-error="!!errors.actual_breaktime_minutes" :error-message="errors.actual_breaktime_minutes" />
            </div>
            <ImageUploadComponent v-if="photosEnabled && !targetUserId" :existing="photos" imageable-type="App\Models\Event"
                :imageable-id="event.id" api-mode can-manage title="Jouw foto's" :subtitle="photosSubtitle"
                @images-uploaded="onPhotosUploaded" @image-updated="onPhotoUpdated" @image-deleted="onPhotoDeleted" />
        </ExecutionModal>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { usePage, router } from '@inertiajs/vue3'
import ExecutionModal from '@/Components/Planner/ExecutionModal.vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import { requestFailureMessage } from '@/Utilities/requestFailure.js'
import TextInput from '@/Components/UI/TextInput.vue'
import { Clock, Check, X, Ban, RotateCcw, UserPen } from '@lucide/vue'
import { nlTime, formatLocalDateAsISO, localToUtcDatetime, hasPermission } from '@/Utilities/Utilities'
import { isCancelledForUser, isClosedForUser } from '@/Utilities/plannerOverlaps'

const props = defineProps({
    event: { type: Object, required: true },
    userId: { type: Number, default: null },
    /**
     * Buttons that say in words what they do, for a screen with room for it rather than a
     * planner cell. The state itself (times registered, cancelled) is left to that screen.
     */
    labelled: { type: Boolean, default: false },
})

const emit = defineEmits(['changed'])

const page = usePage()
const authUserId = computed(() => page.props.auth?.user?.id ?? null)
const rowUserId = computed(() => props.userId ?? authUserId.value)

const busy = ref(false)
const modalOpen = ref(false)
const editSignature = ref('')
const editStart = ref('')
const editEnd = ref('')
const editTravelTime = ref(0)
const editBreaktime = ref(0)
const errors = ref({})
const targetUserId = ref(null)
const targetUserName = ref('')
const photosEnabled = ref(false)
const photos = ref([])
const minimumPhotos = ref(0)

/**
 * The photos this technician took on this appointment, and how many signing off asks for.
 * Only on one's own times, and only while the administrator has not switched them off:
 * whoever fills them in for a colleague is not held to theirs.
 */
const photosSubtitle = computed(() => {
    if (minimumPhotos.value === 0) return "Foto's van jouw werk bij deze afspraak. Ze komen ook bij de werkbon."
    const asked = minimumPhotos.value === 1 ? 'minimaal 1 foto' : `minimaal ${minimumPhotos.value} foto's`
    return `Maak ${asked} voordat je afrondt; je hebt er ${photos.value.length}. Ze komen ook bij de werkbon.`
})

let photosChanged = false

function onPhotosUploaded(uploaded) {
    photos.value = [...photos.value, ...uploaded]
    photosChanged = true
}

function onPhotoUpdated(updated) {
    photos.value = photos.value.map((photo) => (photo.id === updated.id ? { ...photo, ...updated } : photo))
    photosChanged = true
}

function onPhotoDeleted(id) {
    photos.value = photos.value.filter((photo) => photo.id !== id)
    photosChanged = true
}

/**
 * On a werkbon these photos also stand among its own, so the werkbon is read again once
 * the window closes after they changed. Elsewhere, the planner, nothing shows them.
 */
watch(modalOpen, (open) => {
    if (open || !photosChanged) return
    photosChanged = false
    if (page.props.serviceOrder) router.reload({ only: ['serviceOrder'] })
})

const rowExecution = computed(() =>
    props.event.executing_users?.find(u => u.id === rowUserId.value) ?? null
)
const isOwnRow = computed(() => rowUserId.value === authUserId.value)
const isMine = computed(() => isOwnRow.value && !!rowExecution.value && hasPermission('event.execute'))
const status = computed(() => rowExecution.value?.completion_status ?? 'Gepland')
const isRowCancelled = computed(() => isCancelledForUser(props.event, rowUserId.value))
const showsCancellation = computed(() => isRowCancelled.value && !isMine.value)
const canRelease = computed(() => {
    if (!hasPermission('event.release_times')) return false
    if (isRowCancelled.value) return true
    const execution = rowExecution.value
    return execution?.completion_status === 'Afgerond' && !!execution.actual_start && !!execution.actual_end
})
const releaseCopy = computed(() => isRowCancelled.value
    ? {
        label: 'Annulering intrekken…',
        tooltip: 'Annulering intrekken zodat de tijden alsnog ingevuld kunnen worden',
        confirmation: `Weet je zeker dat je de annulering van ${rowExecution.value.name} wilt intrekken, zodat de tijden alsnog ingevuld kunnen worden?`,
    }
    : {
        label: 'Tijden vrijgeven…',
        tooltip: 'Geregistreerde tijden vrijgeven om opnieuw in te vullen',
        confirmation: `Weet je zeker dat je de geregistreerde tijden van ${rowExecution.value.name} wilt vrijgeven, zodat deze opnieuw ingevuld kunnen worden?`,
    })
const executeOthersTarget = computed(() => {
    if (!hasPermission('event.execute_others') || isOwnRow.value) return null
    if (isClosedForUser(props.event, rowUserId.value)) return null
    return rowExecution.value
})

const isOwnRowOpen = computed(() => isMine.value && !isClosedForUser(props.event, rowUserId.value))

/**
 * The same actions as the buttons, for the right-click menu of the card they sit on.
 */
const menuItems = computed(() => [
    isOwnRowOpen.value && { label: 'Tijden invullen…', onClick: openModal },
    executeOthersTarget.value && { label: `Tijden invullen namens ${executeOthersTarget.value.name}…`, onClick: openModalForOther },
    canRelease.value && { label: releaseCopy.value.label, onClick: release },
].filter(Boolean))

defineExpose({ menuItems })

async function postTransition(payload) {
    if (busy.value) return
    busy.value = true
    try {
        await axios.get('/sanctum/csrf-cookie')
        await axios.post(`/api/events/${props.event.id}/execution/transition`, payload)
        emit('changed')
    } finally {
        busy.value = false
    }
}

function cancel() {
    if (!window.confirm('Weet je zeker dat je deze afspraak wilt annuleren?')) return
    postTransition({ status: 'Geannuleerd' })
}

async function release() {
    if (busy.value) return
    if (!window.confirm(releaseCopy.value.confirmation)) return
    busy.value = true
    try {
        await axios.get('/sanctum/csrf-cookie')
        await axios.post(`/api/events/${props.event.id}/users/${rowUserId.value}/execution/release`)
        emit('changed')
    } finally {
        busy.value = false
    }
}

function fillModal(data) {
    errors.value = {}
    editSignature.value = data.signature_base64 ?? ''
    editStart.value = nlTime(data.actual_start ?? data.planned_start)
    editEnd.value = nlTime(data.actual_end ?? data.planned_end)
    editTravelTime.value = data.travel_time_minutes ?? 0
    editBreaktime.value = data.actual_breaktime_minutes ?? data.planned_breaktime_minutes
    photosEnabled.value = data.photos_enabled ?? false
    photos.value = data.images ?? []
    minimumPhotos.value = data.minimum_photos ?? 0
    modalOpen.value = true
}

async function openModal() {
    if (busy.value) return
    busy.value = true
    try {
        const { data } = await axios.get(`/api/events/${props.event.id}/execution`)
        targetUserId.value = null
        targetUserName.value = ''
        fillModal(data)
    } finally {
        busy.value = false
    }
}

async function openModalForOther() {
    if (busy.value) return
    const target = executeOthersTarget.value
    if (!target) return
    busy.value = true
    try {
        const { data } = await axios.get(`/api/events/${props.event.id}/users/${target.id}/execution`)
        targetUserId.value = target.id
        targetUserName.value = target.name
        fillModal(data)
    } finally {
        busy.value = false
    }
}

async function onModalConfirm(signature) {
    if (busy.value) return
    busy.value = true
    try {
        const date_iso = formatLocalDateAsISO(props.event.start)
        await axios.get('/sanctum/csrf-cookie')
        const url = targetUserId.value
            ? `/api/events/${props.event.id}/users/${targetUserId.value}/execution`
            : `/api/events/${props.event.id}/execution`
        await axios.patch(url, {
            actual_start: localToUtcDatetime(date_iso, editStart.value),
            actual_end: localToUtcDatetime(date_iso, editEnd.value),
            travel_time_minutes: Number(editTravelTime.value) || 0,
            actual_breaktime_minutes: Number(editBreaktime.value) || 0,
            signature_base64: signature,
        })
        emit('changed')
        modalOpen.value = false
    } catch (error) {
        const fieldErrors = error.response?.status === 422 ? error.response.data.errors : null
        if (fieldErrors) {
            errors.value = Object.fromEntries(Object.entries(fieldErrors).map(([field, messages]) => [field, messages[0]]))
        } else {
            page.props.flash.success = null
            page.props.flash.error = requestFailureMessage(error, 'Opslaan is mislukt')
        }
    } finally {
        busy.value = false
    }
}
</script>
