<template>
    <div class="flex flex-col gap-4">
        <div class="flex items-center gap-3">
            <BoxIcon class="size-6 shrink-0 text-lavoro-blue" />
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-gray-900 dark:text-slate-100">{{ product.name }}</p>
                <p class="text-xs text-gray-500 dark:text-slate-400">{{ product.matched_on }}</p>
            </div>
        </div>

        <p class="text-sm text-gray-700 dark:text-slate-200">{{ question }}</p>

        <div class="grid grid-cols-2 gap-3">
            <ScanTile v-for="delivery in product.deliveries" :key="delivery.task_id" :label="delivery.task"
                :detail="[delivery.service_order, delivery.customer].filter(Boolean).join(' · ')" @click="emit('go', taskAddress(delivery))">
                <ClipboardListIcon class="size-7" />
            </ScanTile>
            <ScanTile v-if="product.can_open" label="Productpagina" detail="Het product zelf bekijken"
                @click="emit('go', '/products/' + product.id)">
                <BoxIcon class="size-7" />
            </ScanTile>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { Box as BoxIcon, ClipboardList as ClipboardListIcon } from '@lucide/vue'
import ScanTile from '@/Components/Scanner/ScanTile.vue'

/**
 * A scanned product that one of your open tasks delivers: go to that task on
 * its werkbon, or to the product itself. With several tasks you pick which.
 * The werkbon opens the task named after the # in its address
 * (TaskInstancesWidget), also from the copy kept for working without internet.
 */
const props = defineProps({
    product: { type: Object, required: true },
})

const emit = defineEmits(['go'])

const taskAddress = (delivery) => '/serviceorders/' + delivery.service_order_id + '#taak-' + delivery.task_id

const question = computed(() => {
    const [only] = props.product.deliveries

    return props.product.deliveries.length === 1
        ? 'Je levert dit op ' + only.service_order + '. Wil je daarheen en de taak openen?'
        : 'Je levert dit op ' + props.product.deliveries.length + ' taken. Welke wil je openen?'
})
</script>
