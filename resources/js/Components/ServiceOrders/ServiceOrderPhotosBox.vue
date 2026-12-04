<template>
    <AudienceBox v-if="layout !== 'separate'" v-bind="$attrs" title="Foto's" :icon="Camera" chapter="photos" initial="external"
        :internal-count="serviceOrder.internal_images.length + serviceOrder.shared_images.length"
        :external-count="customerImages.length">
        <template #default="{ internal }">
            <ImageUploadComponent :key="internal ? 'internal' : 'external'" bare
                :existing="internal ? serviceOrder.internal_images : customerImages"
                :shared="internal ? serviceOrder.shared_images : []" :imageable-id="serviceOrder.id"
                imageable-type="App\Models\ServiceOrder" :internal="internal"
                :can-upload="internal || !serviceOrder.is_closed" :photo-days="photoDays" />
        </template>
    </AudienceBox>

    <template v-else>
        <BoxComponent v-bind="$attrs">
            <ImageUploadComponent :existing="customerImages" :imageable-id="serviceOrder.id"
                imageable-type="App\Models\ServiceOrder" title="Foto's van het werk"
                :can-upload="!serviceOrder.is_closed" :photo-days="photoDays" />
        </BoxComponent>
        <BoxComponent :class="$attrs.class" :data-tour="internalTour">
            <ImageUploadComponent :existing="serviceOrder.internal_images" :shared="serviceOrder.shared_images"
                :imageable-id="serviceOrder.id" imageable-type="App\Models\ServiceOrder" title="Foto's van het werk"
                internal :photo-days="photoDays" />
        </BoxComponent>
    </template>
</template>

<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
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
 * Kwam de werkbon op een eerdere plandag foto's tekort, dan kies je bij elke
 * nieuwe foto voor welke dag hij is; de pagina van de werkbon weet welke dagen dat zijn.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
    serviceOrder: { type: Object, required: true },
})

const customerImages = computed(() => customerImagesOf(props.serviceOrder))

const page = usePage()
const photoDays = computed(() => page.props.photoDays ?? null)

const { layout, internalTour } = useAudienceLayout()
</script>
