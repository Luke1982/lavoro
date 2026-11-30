<template>
    <AudienceBox v-if="tabbed" v-bind="$attrs" title="Opmerkingen" :icon="MessageSquare" chapter="remarks"
        :internal-count="serviceOrder.internal_remarks.length" :external-count="serviceOrder.remarks.length">
        <template #default="{ internal }">
            <RemarksComponent :key="internal ? 'internal' : 'external'" bare remarkable-type="App\Models\ServiceOrder"
                :remarkable-id="serviceOrder.id" :disabled="serviceOrder.is_closed && !internal" :internal="internal"
                :comments="internal ? serviceOrder.internal_remarks : serviceOrder.remarks" />
            <p v-if="!internal && !showsExternal"
                class="text-sm text-gray-400 dark:text-slate-500">Geen opmerkingen.</p>
        </template>
    </AudienceBox>

    <template v-else>
        <BoxComponent v-if="showsExternal" v-bind="$attrs">
            <RemarksComponent remarkable-type="App\Models\ServiceOrder" :remarkable-id="serviceOrder.id"
                :disabled="serviceOrder.is_closed" :comments="serviceOrder.remarks" />
        </BoxComponent>
        <BoxComponent :class="$attrs.class" :data-tour="showsExternal ? internalTour : $attrs['data-tour']">
            <RemarksComponent remarkable-type="App\Models\ServiceOrder" :remarkable-id="serviceOrder.id"
                :comments="serviceOrder.internal_remarks" internal />
        </BoxComponent>
    </template>
</template>

<script setup>
import { computed } from 'vue'
import { MessageSquare } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import RemarksComponent from '@/Components/RemarksComponent.vue'
import AudienceBox from '@/Components/ServiceOrders/AudienceBox.vue'
import { useAudienceLayout } from '@/Composables/useAudienceLayout'

/**
 * De opmerkingen van een werkbon, intern en extern: in één blok achter een
 * schakelaar, of als twee losse blokken, zoals de beheerder het instelde. Wat
 * de klant ziet ligt vast zodra de werkbon gesloten is; een interne opmerking
 * plaats je ook daarna nog.
 *
 * Als losse blokken valt dat van de klant weg zodra de werkbon gesloten is en
 * er niets in staat; de plek voor de rondleiding schuift dan naar het interne.
 *
 * Elke kant wordt bij het omschakelen opnieuw opgebouwd: een opmerking legt bij
 * haar ontstaan vast aan welke kant ze komt.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
    serviceOrder: { type: Object, required: true },
})

const { tabbed, internalTour } = useAudienceLayout()

const showsExternal = computed(() => !props.serviceOrder.is_closed || props.serviceOrder.remarks.length > 0)
</script>
