<template>
    <div class="grid grid-cols-12 items-start gap-x-4 gap-y-2 p-4 text-sm border-b-2 border-b-lavoro-gray-150 dark:border-b-slate-800">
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
            <span v-if="open" :class="dueClass(submission.due_on)">uiterlijk {{ nlDate(submission.due_on) }}</span>
            <span v-else-if="submission.resolved_at" class="text-gray-500 dark:text-slate-400">{{ nlDate(submission.resolved_at) }}</span>
            <div v-if="submission.process" class="text-xs text-gray-500 dark:text-slate-400">{{ submission.process }}</div>
        </div>
        <div class="col-span-12 md:col-span-4 space-y-2">
            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="SUBMISSION_CLASSES[submission.status]">
                {{ submission.status_label }}
            </span>
            <p v-if="submission.held_reason" class="text-xs text-orange-700 dark:text-orange-400">{{ submission.held_reason }}</p>
            <p v-if="submission.result_message" class="text-xs text-red-700 dark:text-red-400">RME: {{ submission.result_message }}</p>

            <div class="flex flex-wrap items-center gap-3 text-xs">
                <button type="button" class="font-semibold text-lavoro-blue cursor-pointer" @click="emit('history')">Geschiedenis</button>
                <template v-if="canManage && open && submission.status !== 'pending'">
                    <Link v-if="submission.customer" :href="`/customers/${submission.customer.id}`" class="font-semibold text-lavoro-blue hover:underline">
                        RME-gegevens van de klant
                    </Link>
                    <Link v-if="submission.asset" :href="`/assets/${submission.asset.id}`" class="font-semibold text-lavoro-blue hover:underline">
                        RME-gegevens van de machine
                    </Link>
                    <button type="button" class="font-semibold text-lavoro-blue cursor-pointer" @click="retry">Opnieuw aanbieden</button>
                </template>
                <button v-if="canManage && open" type="button" class="font-semibold text-red-600 cursor-pointer" @click="drop">Niet versturen</button>
            </div>
        </div>
    </div>
</template>
<script setup>
import { SUBMISSION_CLASSES } from '@/Components/Rme/rmeStatus'
import { hasPermission, nlDate } from '@/Utilities/Utilities'
import { Link, router } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({
    submission: { type: Object, required: true },
})

const emit = defineEmits(['history'])

const canManage = hasPermission('rme.manage')

/** Not at RME yet, or refused by it: someone can still act on it. */
const open = computed(() => ['pending', 'held', 'rejected'].includes(props.submission.status))

/** Past the deadline red, within three days orange. */
function dueClass(due) {
    const days = (new Date(due) - new Date()) / (24 * 3600 * 1000)
    if (days < 0) return 'font-semibold text-red-600'
    if (days < 3) return 'font-semibold text-orange-600'
    return ''
}

function retry() {
    router.post(`/rme/submissions/${props.submission.id}/retry`, {}, { preserveScroll: true })
}

function drop() {
    if (!confirm('Deze keuring niet naar RME sturen? Hij verdwijnt uit de lijst.')) return
    router.delete(`/rme/submissions/${props.submission.id}`, { preserveScroll: true })
}
</script>
