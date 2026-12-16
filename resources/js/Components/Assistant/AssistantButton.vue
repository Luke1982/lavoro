<template>
    <button v-if="allowed && bar" type="button" :title="title" aria-label="Vraag de assistent"
        class="p-2 text-sidebar-muted hover:text-lavoro-green" @click="openAssistant">
        <SparklesIcon class="size-6" />
    </button>
    <PillButton v-else-if="allowed" @click="openAssistant" :title="title"
        class="text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-slate-700">
        <SparklesIcon class="size-5" />
        <span class="hidden sm:inline whitespace-nowrap text-xs text-slate-400 font-normal">{{ shortcut }}</span>
    </PillButton>
</template>

<script setup>
import { computed } from 'vue'
import { SparklesIcon } from '@heroicons/vue/24/outline'
import { usePage } from '@inertiajs/vue3'
import PillButton from '@/Components/UI/PillButton.vue'
import { assistantShortcutLabel, openAssistant } from '@/Composables/useAssistant.js'

/** With `bar` it is drawn for the blue bar at the top of a phone, like the search and the bell. */
defineProps({
    bar: { type: Boolean, default: false },
})

/**
 * The verdict comes from the backend. The rule has an exception in it — being an
 * admin does not grant the assistant — and deciding that here as well would be a
 * second implementation, free to drift from the policy that actually guards the
 * endpoint.
 */
const allowed = computed(() => usePage().props?.auth?.can?.use_assistant === true)
const shortcut = assistantShortcutLabel()
const title = `Vraag de assistent (${shortcut})`
</script>
