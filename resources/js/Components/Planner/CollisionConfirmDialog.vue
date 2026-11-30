<template>
    <ModalDialog :open="!!state.question" title="Afspraak botst" layer-class="z-[60]" @update:open="onOpenChange">
        <div v-if="shown" class="flex flex-col gap-3">
            <CollisionList :collision="shown.collision" @alternative="answerCollision('alternative')" />
            <p class="text-sm text-gray-600 dark:text-slate-300">Toch doorgaan? Dan staan ze tegelijk in de planning.</p>
        </div>
        <template #footer>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" @click="answerCollision(null)"
                    class="h-11 rounded-xl border border-gray-200 bg-white px-4 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 active:scale-95 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-800/50">
                    Annuleren
                </button>
                <button type="button" @click="answerCollision('anyway')"
                    class="h-11 rounded-xl bg-lavoro-blue px-4 text-sm font-semibold text-white transition hover:opacity-90 active:scale-95">
                    {{ shown?.confirm || 'Toch doorgaan' }}
                </button>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import { ref, watch } from 'vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import CollisionList from '@/Components/Planner/CollisionList.vue'
import { useCollisionConfirm, answerCollision } from '@/Composables/useCollisionConfirm.js'

const { state } = useCollisionConfirm()

/** Kept while the dialog slides away, so it does not empty halfway through. */
const shown = ref(null)

watch(() => state.question, (question) => {
    if (question) shown.value = question
})

const onOpenChange = (open) => {
    if (!open) answerCollision(null)
}
</script>
