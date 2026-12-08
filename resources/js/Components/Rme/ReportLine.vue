<template>
    <div class="flex flex-wrap items-center gap-2">
        <component :is="report.has_errors ? TriangleAlertIcon : FileTextIcon" class="size-4" :class="report.has_errors ? 'text-red-500' : 'text-gray-400'" />
        <a :href="`/rme/reports/${report.id}/download`" class="font-semibold hover:underline">{{ report.remote_name }}</a>
        <span class="text-gray-500 dark:text-slate-400">{{ nlDateTime(report.created_at) }}</span>
        <span :class="report.has_errors ? 'text-red-700 dark:text-red-400' : ''">{{ report.summary }}</span>
        <button type="button" class="font-semibold text-lavoro-blue hover:underline cursor-pointer" @click="emit('view')">Bekijken</button>
    </div>
</template>
<script setup>
import { nlDateTime } from '@/Utilities/Utilities'
import { FileTextIcon, TriangleAlertIcon } from '@lucide/vue'

defineProps({
    report: { type: Object, required: true },
})

const emit = defineEmits(['view'])
</script>
