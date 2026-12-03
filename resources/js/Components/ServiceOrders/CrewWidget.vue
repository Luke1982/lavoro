<template>
    <BoxComponent data-tour="werkbon.crew">
        <SectionHeader :icon="UsersRound" title="Monteurs"
            subtitle="Wie hier ingepland is. Klik op wie hoofdverantwoordelijke is." chapter="crew" />
        <p v-if="!crew.members.length" class="text-sm text-gray-400 dark:text-slate-500">
            Er is nog niemand ingepland.
        </p>
        <ul v-else class="-mx-2 space-y-1">
            <li v-for="member in crew.members" :key="member.id">
                <button type="button" :disabled="form.processing" @click="choose(member)"
                    class="w-full flex items-center gap-3 rounded-lavoro-sm px-2 py-2 text-left transition-colors duration-200 cursor-pointer disabled:cursor-wait"
                    :class="isLead(member)
                        ? 'bg-amber-50 dark:bg-amber-900/20'
                        : 'hover:bg-gray-50 dark:hover:bg-slate-700/50'"
                    :aria-pressed="isLead(member)">
                    <span class="relative flex-none">
                        <span
                            class="flex size-10 items-center justify-center overflow-hidden rounded-full bg-lavoro-lightblue text-sm font-semibold text-lavoro-blue ring-2 transition-shadow duration-200 dark:bg-blue-900/40 dark:text-blue-300"
                            :class="[
                                isLead(member) ? 'ring-amber-400 dark:ring-amber-500' : 'ring-white dark:ring-slate-800',
                                member.planned ? '' : 'opacity-60',
                            ]">
                            <img v-if="member.avatar" :src="member.avatar" :alt="member.name"
                                class="h-full w-full object-cover" />
                            <span v-else>{{ initials(member.name) }}</span>
                        </span>
                        <Transition enter-active-class="transition duration-200 ease-out"
                            enter-from-class="opacity-0 scale-50 -translate-y-1"
                            leave-active-class="transition duration-150 ease-in" leave-to-class="opacity-0 scale-50">
                            <span v-if="isLead(member)"
                                class="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-amber-400 text-white ring-2 ring-white dark:ring-slate-800">
                                <Crown class="size-3" />
                            </span>
                        </Transition>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-slate-100">
                            {{ member.name }}
                        </span>
                        <span class="block truncate text-xs"
                            :class="isLead(member) ? 'text-amber-700 dark:text-amber-300' : 'text-gray-500 dark:text-slate-400'">
                            {{ caption(member) }}
                        </span>
                    </span>
                </button>
            </li>
        </ul>
        <p v-if="form.errors.user_id" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ form.errors.user_id }}</p>
    </BoxComponent>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { Crown, UsersRound } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import { initials } from '@/Utilities/Utilities'

/**
 * Iedereen die op de werkbon of een van zijn afspraken staat, elk één keer,
 * met foto. Wie een monteur aanklikt maakt hem hoofdverantwoordelijke; nog eens
 * klikken haalt dat weer weg. De kroon staat meteen goed en gaat terug als de
 * server nee zegt.
 *
 * Wie hoofdverantwoordelijke is maar niet meer ingepland, blijft in de lijst
 * staan tot iemand anders gekozen wordt: dat moet iemand besluiten.
 */
const props = defineProps({
    serviceOrderId: { type: Number, required: true },
    crew: { type: Object, required: true },
})

const leadId = ref(props.crew.lead_id)

watch(() => props.crew.lead_id, (id) => { leadId.value = id })

const form = useForm({ user_id: null })

const isLead = member => leadId.value === member.id

function caption(member) {
    if (isLead(member)) {
        return member.planned ? 'Hoofdverantwoordelijke' : 'Hoofdverantwoordelijke, niet meer ingepland'
    }

    return member.planned ? 'Ingepland' : 'Niet meer ingepland'
}

function choose(member) {
    const previous = leadId.value
    const next = previous === member.id ? null : member.id

    leadId.value = next
    form.user_id = next
    form.put(`/serviceorders/${props.serviceOrderId}/lead`, {
        preserveScroll: true,
        preserveState: true,
        only: ['crew', 'serviceOrder'],
        onError: () => { leadId.value = previous },
    })
}
</script>
