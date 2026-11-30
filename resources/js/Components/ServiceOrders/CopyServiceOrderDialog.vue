<template>
    <ModalDialog :open="open" @update:open="$emit('update:open', $event)" title="Werkbon kopiëren"
        max-width-class="sm:max-w-lg">
        <div class="flex flex-col gap-5">
            <p class="text-sm text-gray-600 dark:text-slate-300">
                Je maakt een nieuwe werkbon voor {{ serviceOrder.customer?.name ?? 'dezelfde klant' }}, met dezelfde
                taken en keuringen. Afspraken, storingen, materialen en foto's gaan niet mee.
            </p>

            <div v-if="asksCancel" class="flex flex-col gap-2" data-tour="copy.tasks">
                <p class="text-sm font-medium text-gray-900 dark:text-white">
                    {{ openTaskSentence }} Wil je {{ openCount === 1 ? 'die' : 'ze' }} hier annuleren?
                </p>
                <p class="text-xs text-gray-500 dark:text-slate-400">
                    Dan wordt het werk niet twee keer gedaan, en kan deze werkbon gewoon dicht.
                </p>
                <SegmentedToggle v-model="cancelOpenTasks" :options="YES_NO" />
            </div>

            <div v-if="asksPlan" class="flex flex-col gap-2" data-tour="copy.plan">
                <p class="text-sm font-medium text-gray-900 dark:text-white">
                    Wil je de nieuwe werkbon meteen inplannen?
                </p>
                <p class="text-xs text-gray-500 dark:text-slate-400">
                    Bij ja ga je naar de planner, met de nieuwe werkbon klaar om in te slepen.
                </p>
                <SegmentedToggle v-model="plan" :options="YES_NO" />
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-3">
                <button type="button" @click="$emit('update:open', false)"
                    class="text-sm text-gray-500 hover:text-gray-700 dark:text-slate-400 dark:hover:text-slate-200">
                    Annuleren
                </button>
                <button type="button" :disabled="!ready || sending || example" @click="copy" data-tour="copy.submit"
                    class="px-4 py-1.5 rounded-lavoro-sm text-sm bg-lavoro-blue text-white hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed transition-opacity">
                    Kopiëren
                </button>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import { hasPermission } from '@/Utilities/Utilities'

const props = defineProps({
    open: { type: Boolean, default: false },
    serviceOrder: { type: Object, required: true },
    /** The rondleiding: the open-tasks question shows even without open tasks, and nothing is copied. */
    example: { type: Boolean, default: false },
})

const emit = defineEmits(['update:open'])

const YES_NO = [
    { value: true, label: 'Ja' },
    { value: false, label: 'Nee' },
]

/** The tasks that come along to the new werkbon and are not done yet: they would then stand on both. */
const openCount = computed(() => {
    if (!hasPermission('serviceordertaskinstance.create')) return 0

    return (props.serviceOrder.task_instances ?? [])
        .filter(task => task.id > 0 && !task.is_complete && !task.is_cancelled)
        .length
})

const mayCancel = computed(() => hasPermission('serviceordertaskinstance.cancel') && !props.serviceOrder.is_closed)
const asksCancel = computed(() => mayCancel.value && (props.example || openCount.value > 0))
const asksPlan = computed(() => hasPermission('serviceorder.plan'))

/** The rondleiding on a werkbon without open tasks asks the general question rather than make up a number. */
const openTaskSentence = computed(() => {
    if (openCount.value === 0) return 'Staan er op deze werkbon nog taken open? Die komen ook op de nieuwe werkbon.'

    return openCount.value === 1
        ? 'Op deze werkbon staat nog 1 taak open. Die komt ook op de nieuwe werkbon.'
        : `Op deze werkbon staan nog ${openCount.value} taken open. Die komen ook op de nieuwe werkbon.`
})

const cancelOpenTasks = ref(null)
const plan = ref(null)
const sending = ref(false)

watch(() => props.open, () => {
    cancelOpenTasks.value = null
    plan.value = null
})

const ready = computed(() => (!asksCancel.value || cancelOpenTasks.value !== null)
    && (!asksPlan.value || plan.value !== null))

function copy() {
    sending.value = true

    router.post(`/serviceorders/${props.serviceOrder.id}/copy`, {
        cancel_open_tasks: asksCancel.value && cancelOpenTasks.value === true,
        plan: asksPlan.value && plan.value === true,
    }, {
        onSuccess: () => emit('update:open', false),
        onFinish: () => { sending.value = false },
    })
}
</script>
