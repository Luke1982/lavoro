<template>
    <PanelSection title="Bezig" v-if="requests.length" class="mt-6">
        <template #description>
            Aanmaken en verwijderen doet de provisioner op de achtergrond. Blijft een
            regel hier staan, dan draait die worker niet.
        </template>


        <table class="w-full text-left">
            <tbody>
                <tr v-for="request in requests" :key="request.id" class="border-t border-slate-200 dark:border-slate-700">
                    <td class="w-28 px-3 py-2.5 align-top">
                        <span v-if="request.status === 'failed'" class="font-semibold text-red-700 dark:text-red-300">mislukt</span>
                        <span v-else class="text-slate-500 dark:text-slate-400">
                            {{ request.status === 'running' ? 'bezig' : 'in de wacht' }}
                        </span>
                    </td>
                    <td class="px-3 py-2.5">
                        {{ request.action === 'delete' ? 'Verwijderen' : 'Aanmaken' }}:
                        <strong>{{ request.name }}</strong>
                        <span v-if="request.error" class="block font-semibold text-red-700 dark:text-red-300">{{ request.error }}</span>
                    </td>
                    <td class="w-28 px-3 py-2.5 text-right align-top">
                        <button v-if="request.status === 'failed'" type="button"
                            class="text-blue-700 dark:text-blue-300 underline" @click="dismiss(request)">weghalen</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </PanelSection>
</template>

<script setup>
import PanelSection from '@/Components/Landlord/PanelSection.vue'
import { router } from '@inertiajs/vue3'

defineProps({ requests: { type: Array, required: true } })

/**
 * Een mislukte aanvraag blijft staan tot iemand hem weghaalt -- anders verdwijnt
 * de reden waarom het misging voordat iemand hem gelezen heeft.
 */
const dismiss = (request) => router.delete(`/beheer/aanvraag/${request.id}`, {
    preserveScroll: true,
})
</script>
