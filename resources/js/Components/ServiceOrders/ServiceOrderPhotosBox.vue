<template>
    <AudienceBox v-if="layout !== 'separate'" v-bind="$attrs" title="Foto's" :icon="Camera" chapter="photos" initial="external"
        :internal-count="serviceOrder.internal_images.length + serviceOrder.shared_images.length"
        :external-count="serviceOrder.images.length">
        <template #default="{ internal }">
            <ImageUploadComponent :key="internal ? 'internal' : 'external'" bare
                :existing="internal ? serviceOrder.internal_images : serviceOrder.images"
                :shared="internal ? serviceOrder.shared_images : []" :imageable-id="serviceOrder.id"
                imageable-type="App\Models\ServiceOrder" :internal="internal"
                :can-upload="internal || !serviceOrder.is_closed" />
        </template>
    </AudienceBox>

    <template v-else>
        <BoxComponent v-bind="$attrs">
            <ImageUploadComponent :existing="serviceOrder.images" :imageable-id="serviceOrder.id"
                imageable-type="App\Models\ServiceOrder" title="Foto's van het werk"
                :can-upload="!serviceOrder.is_closed" />
        </BoxComponent>
        <BoxComponent :class="$attrs.class" :data-tour="internalTour">
            <ImageUploadComponent :existing="serviceOrder.internal_images" :shared="serviceOrder.shared_images"
                :imageable-id="serviceOrder.id" imageable-type="App\Models\ServiceOrder" title="Foto's van het werk"
                internal />
        </BoxComponent>
    </template>
</template>

<script setup>
import { Camera } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import AudienceBox from '@/Components/ServiceOrders/AudienceBox.vue'
import { useAudienceLayout } from '@/Composables/useAudienceLayout'

/**
 * De foto's van een werkbon, intern en extern: in één blok achter een
 * schakelaar, of als twee losse blokken, zoals de beheerder het instelde. Bij
 * de interne staan ook de foto's die hierheen gedeeld zijn. Wat de klant ziet
 * ligt vast zodra de werkbon gesloten is; een interne foto voeg je ook daarna
 * nog toe.
 */
defineOptions({ inheritAttrs: false })

defineProps({
    serviceOrder: { type: Object, required: true },
})

const { layout, internalTour } = useAudienceLayout()
</script>
