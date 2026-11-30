<template>
    <AudienceBox title="Opmerkingen" :icon="MessageSquare" chapter="remarks"
        :internal-count="serviceOrder.internal_remarks.length" :external-count="serviceOrder.remarks.length">
        <template #default="{ internal }">
            <RemarksComponent :key="internal ? 'internal' : 'external'" bare remarkable-type="App\Models\ServiceOrder"
                :remarkable-id="serviceOrder.id" :disabled="serviceOrder.is_closed && !internal" :internal="internal"
                :comments="internal ? serviceOrder.internal_remarks : serviceOrder.remarks" />
            <p v-if="serviceOrder.is_closed && !internal && !serviceOrder.remarks.length"
                class="text-sm text-gray-400 dark:text-slate-500">Geen opmerkingen.</p>
        </template>
    </AudienceBox>
</template>

<script setup>
import { MessageSquare } from '@lucide/vue'
import RemarksComponent from '@/Components/RemarksComponent.vue'
import AudienceBox from '@/Components/ServiceOrders/AudienceBox.vue'

/**
 * De opmerkingen van een werkbon in één blok, intern en extern achter een
 * schakelaar. Wat de klant ziet ligt vast zodra de werkbon gesloten is; een
 * interne opmerking plaats je ook daarna nog.
 *
 * Elke kant wordt bij het omschakelen opnieuw opgebouwd: een opmerking legt bij
 * haar ontstaan vast aan welke kant ze komt.
 */
defineProps({
    serviceOrder: { type: Object, required: true },
})
</script>
