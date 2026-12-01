<template>
    <AudienceBox v-if="layout !== 'separate'" v-bind="$attrs" title="Foto's" :icon="Camera" chapter="photos" initial="external"
        :internal-count="serviceOrder.internal_images.length + serviceOrder.shared_images.length"
        :external-count="customerImages.length">
        <template #default="{ internal }">
            <ImageUploadComponent :key="internal ? 'internal' : 'external'" bare
                :existing="internal ? serviceOrder.internal_images : customerImages"
                :shared="internal ? serviceOrder.shared_images : []" :imageable-id="serviceOrder.id"
                imageable-type="App\Models\ServiceOrder" :internal="internal"
                :can-upload="internal || !serviceOrder.is_closed" />
        </template>
    </AudienceBox>

    <template v-else>
        <BoxComponent v-bind="$attrs">
            <ImageUploadComponent :existing="customerImages" :imageable-id="serviceOrder.id"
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
import { computed } from 'vue'
import { Camera } from '@lucide/vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import { customerImagesOf } from '@/Utilities/imageFiles.js'
import AudienceBox from '@/Components/ServiceOrders/AudienceBox.vue'
import { useAudienceLayout } from '@/Composables/useAudienceLayout'

/**
 * De foto's van een werkbon, intern en extern: in één blok achter een
 * schakelaar, of als twee losse blokken, zoals de beheerder het instelde. Bij
 * de interne staan ook de foto's die hierheen gedeeld zijn. Wat de klant ziet
 * ligt vast zodra de werkbon gesloten is; een interne foto voeg je ook daarna
 * nog toe. Bij de foto's voor de klant staan ook de foto's die monteurs op de
 * afspraken van de werkbon maakten, met een merkje dat ze daarvandaan komen.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
    serviceOrder: { type: Object, required: true },
})

const customerImages = computed(() => customerImagesOf(props.serviceOrder))

const { layout, internalTour } = useAudienceLayout()
</script>
