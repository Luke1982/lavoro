<template>
    <AudienceBox title="Foto's" :icon="Camera" chapter="photos" initial="external"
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
</template>

<script setup>
import { Camera } from '@lucide/vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import AudienceBox from '@/Components/ServiceOrders/AudienceBox.vue'

/**
 * De foto's van een werkbon in één blok, intern en extern achter een
 * schakelaar. Bij de interne staan ook de foto's die hierheen gedeeld zijn.
 * Wat de klant ziet ligt vast zodra de werkbon gesloten is; een interne foto
 * voeg je ook daarna nog toe.
 */
defineProps({
    serviceOrder: { type: Object, required: true },
})
</script>
