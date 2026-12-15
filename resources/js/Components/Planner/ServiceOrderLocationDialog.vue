<template>
    <ModalDialog :open="open" :title="question.title" layer-class="z-[60]" @update:open="$emit('decline')">
        <p class="text-sm text-gray-600 dark:text-slate-300">{{ question.message }}</p>
        <template #footer>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" @click="$emit('decline')"
                    class="h-11 rounded-xl border border-gray-200 bg-white px-4 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 active:scale-95 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-800/50">
                    {{ question.decline }}
                </button>
                <button type="button" @click="$emit('confirm')"
                    class="h-11 min-w-0 truncate rounded-xl bg-lavoro-blue px-4 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95">
                    {{ question.confirm }}
                </button>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import ModalDialog from '@/Components/UI/ModalDialog.vue'

/**
 * Asks what should happen to the place of an appointment and its werkbon. The
 * question is the caller's: it knows which of the two moved. Closing it without
 * a choice is the same as declining: both keep the place they have. Above the
 * event modal's z-50, like CollisionConfirmDialog.
 */
defineProps({
    open: { type: Boolean, required: true },
    question: {
        type: Object,
        default: () => ({ title: '', message: '', confirm: '', decline: '' }),
    },
})

defineEmits(['confirm', 'decline'])
</script>
