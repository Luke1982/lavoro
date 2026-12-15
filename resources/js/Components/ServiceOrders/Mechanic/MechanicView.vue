<template>
    <div class="mx-auto flex max-w-3xl flex-col gap-4">
        <VisitCard data-tour="mechanic.visit" :service-order-id="serviceOrder.id" :customer="serviceOrder.customer"
            :initial-events="events" :fallback-location="mapLocation" @times-updated="$emit('times-updated', $event)" />

        <WorkToDo data-tour="mechanic.work" :service-order-id="serviceOrder.id" :servicejobs="serviceOrder.servicejobs"
            :tickets="serviceOrder.tickets" :task-instances="serviceOrder.task_instances"
            :hidden-task-count="hiddenTaskCount" :is-closed="serviceOrder.is_closed"
            :sent-to-administration="serviceOrder.sent_to_administration" :type="serviceOrder.type"
            :all-materials="allMaterials" :materials-use-ajax="materialsUseAjax"
            :material-categories="materialCategories" :material-usage-units="materialUsageUnits" />

        <MaterialsCompact data-tour="mechanic.materials" :service-order-id="serviceOrder.id" :materials="materials"
            :freeform-materials="freeformMaterials" :all-materials="allMaterials" :materials-use-ajax="materialsUseAjax"
            :categories="materialCategories" :usage-units="materialUsageUnits" :is-closed="serviceOrder.is_closed"
            :sent-to-administration="serviceOrder.sent_to_administration" :type="serviceOrder.type" />

        <ServiceOrderRemarksBox data-tour="mechanic.remarks" :service-order="serviceOrder" />

        <ServiceOrderPhotosBox data-tour="mechanic.photos" :service-order="serviceOrder" />

        <DocumentUploadComponent :existing="serviceOrder.documents" :shared="serviceOrder.shared_documents" :documentable-id="serviceOrder.id"
            documentable-type="\App\Models\ServiceOrder" />

        <div v-if="finish" class="h-20" aria-hidden="true" />

        <FinishBar v-if="finish" data-tour="mechanic.finish" :label="finish.label" :icon="finish.icon"
            :tone="finish.tone" @click="$emit(finish.emits)" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Check, Eye, Signature, TriangleAlert } from '@lucide/vue'
import { hasPermission } from '@/Utilities/Utilities'
import DocumentUploadComponent from '@/Components/DocumentUploadComponent.vue'
import VisitCard from '@/Components/ServiceOrders/Mechanic/VisitCard.vue'
import WorkToDo from '@/Components/ServiceOrders/Mechanic/WorkToDo.vue'
import MaterialsCompact from '@/Components/ServiceOrders/Mechanic/MaterialsCompact.vue'
import ServiceOrderRemarksBox from '@/Components/ServiceOrders/ServiceOrderRemarksBox.vue'
import ServiceOrderPhotosBox from '@/Components/ServiceOrders/ServiceOrderPhotosBox.vue'
import FinishBar from '@/Components/ServiceOrders/Mechanic/FinishBar.vue'

/**
 * De werkbon zoals een monteur hem op locatie gebruikt: waar en wanneer, wat er
 * moet gebeuren, wat er gebruikt is, opmerkingen en foto's, en onderin de knop
 * om af te ronden. Wat met beheer te maken heeft blijft in de standaardweergave.
 *
 * Afronden zelf gebeurt op de pagina eromheen, die het venster met het overzicht
 * en de handtekening ook voor de standaardweergave beheert. Een macro uitvoeren
 * is beheer: een monteur doet dat niet, dus die knop staat hier niet.
 */
const props = defineProps({
    serviceOrder: { type: Object, required: true },
    events: { type: Array, default: () => [] },
    mapLocation: { type: Object, default: () => ({ address: null, source: null }) },
    materials: { type: Array, default: () => [] },
    freeformMaterials: { type: Array, default: () => [] },
    allMaterials: { type: Array, default: () => [] },
    materialsUseAjax: { type: Boolean, default: false },
    materialCategories: { type: Array, default: () => [] },
    materialUsageUnits: { type: Array, default: () => [] },
    hiddenTaskCount: { type: Number, default: 0 },
    isSigned: { type: Boolean, default: false },
    closedStageId: { type: [Number, null], default: null },
    plannedAfterToday: { type: Boolean, default: false },
})

defineEmits(['times-updated', 'open-signoff', 'close-service-order'])

/**
 * Wat de knop onderin doet hangt af van hoe ver de werkbon is: eerst laten
 * tekenen, dan sluiten, en daarna alleen nog het overzicht bekijken. Staat de
 * werkbon op een latere dag nog ingepland, dan waarschuwt de knop om te laten
 * tekenen daar eerst voor; hij opent hetzelfde overzicht.
 */
const finish = computed(() => {
    if (props.serviceOrder.is_closed) {
        return { label: 'Bekijk overzicht', icon: Eye, tone: 'neutral', emits: 'open-signoff' }
    }

    if (!hasPermission('serviceorder.close')) return null

    if (!props.isSigned) {
        return props.plannedAfterToday
            ? { label: 'Vraag handtekening aan de klant', icon: TriangleAlert, tone: 'orange', emits: 'open-signoff' }
            : { label: 'Vraag handtekening aan de klant', icon: Signature, tone: 'blue', emits: 'open-signoff' }
    }

    if (props.closedStageId === null) {
        return { label: 'Bekijk overzicht', icon: Eye, tone: 'neutral', emits: 'open-signoff' }
    }

    return { label: 'Werkbon afronden', icon: Check, tone: 'green', emits: 'close-service-order' }
})
</script>
