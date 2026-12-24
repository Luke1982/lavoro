<template>
    <div class="p-6 max-w-2xl">
        <h1 class="text-xl font-semibold text-gray-900 dark:text-white">Standaard bijlagen</h1>
        <p class="mt-1 mb-6 text-sm text-gray-500 dark:text-gray-400">
            De bestanden die met standaard e-mails meegaan. Je uploadt ze bij een standaard e-mail, en kiest ze daar ook
            bij andere. Staat een bestand bij geen e-mail, dan kies je het daar alsnog, of verwijder je het hier.
        </p>

        <ul class="divide-y divide-gray-100 dark:divide-slate-700 rounded-lg border border-gray-100 dark:border-slate-700">
            <li v-for="attachment in attachments" :key="attachment.id" class="px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <EditableTextField v-if="mayUpdate" :modelValue="attachment.title" placeholder="Geen titel"
                        @update="(title) => rename(attachment, title)" />
                    <p v-else class="text-sm font-medium text-gray-800 dark:text-gray-200 truncate">
                        {{ attachment.title || attachment.name }}
                    </p>
                    <a :href="`/documents/${attachment.id}/preview`" target="_blank" rel="noopener"
                        class="block text-xs text-gray-500 dark:text-gray-400 truncate hover:underline">
                        {{ attachment.name }}<template v-if="attachment.size"> · {{ formatFileSize(attachment.size) }}</template>
                    </a>
                    <div class="flex gap-1 mt-1 flex-wrap">
                        <span v-for="email in attachment.standard_emails" :key="email.id"
                            class="inline-flex items-center rounded-full bg-lavoro-green/20 text-gray-800 dark:text-gray-100 px-2 py-0.5 text-[0.65rem] font-medium">
                            {{ email.name }}
                        </span>
                        <span v-if="!attachment.standard_emails.length"
                            class="inline-flex items-center rounded-full bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 px-2 py-0.5 text-[0.65rem] font-medium">
                            Bij geen e-mail
                        </span>
                    </div>
                </div>
                <button v-if="mayDelete" type="button" @click="remove(attachment)"
                    class="text-sm text-red-600 dark:text-red-400 hover:underline shrink-0">
                    Verwijderen
                </button>
            </li>
            <li v-if="attachments.length === 0" class="px-4 py-3 text-sm text-gray-400">
                {{ maySee ? 'Nog geen bestanden bij standaard e-mails.' : 'Je mag geen documenten zien, en dus ook deze bestanden niet.' }}
            </li>
        </ul>
    </div>
</template>

<script setup>
import { router } from '@inertiajs/vue3'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import { formatFileSize, hasPermission } from '@/Utilities/Utilities'

defineProps({
    attachments: { type: Array, required: true },
})

const maySee = hasPermission('document.see')
const mayUpdate = hasPermission('document.update')
const mayDelete = hasPermission('document.delete')

function rename(attachment, title) {
    router.put(`/documents/${attachment.id}`, { title }, { preserveScroll: true, preserveState: true })
}

function remove(attachment) {
    const consequence = attachment.standard_emails.length ? ' Hij gaat dan van alle standaard e-mails af.' : ''
    if (!confirm(`Bijlage "${attachment.title || attachment.name}" verwijderen?${consequence}`)) return
    router.delete(`/documents/${attachment.id}`, { preserveScroll: true })
}
</script>
