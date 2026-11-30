<template>
    <div>
        <div v-if="serviceOrder.customer" class="text-xs font-medium text-lavoro-blue dark:text-blue-400 truncate">
            {{ serviceOrder.customer.name }}
        </div>
        <div v-if="serviceOrder.resolved_city" class="flex items-center gap-1 text-xs text-gray-500 dark:text-slate-400">
            <MapPinIcon class="size-3 shrink-0" />
            <span class="truncate">{{ serviceOrder.resolved_city }}</span>
        </div>
        <p v-if="serviceOrder.description" class="mt-1 text-xs text-gray-600 dark:text-slate-400 line-clamp-2">
            {{ serviceOrder.description }}
        </p>
        <ul v-if="serviceOrder.task_instances?.length" class="mt-1.5 space-y-0.5">
            <li v-for="ti in serviceOrder.task_instances.slice(0, maxTasks)" :key="ti.id"
                class="text-xs text-gray-600 dark:text-slate-400 flex items-start gap-1.5">
                <span class="size-1 rounded-full bg-gray-400 dark:bg-slate-500 shrink-0 mt-1.5"></span>
                <span class="min-w-0">
                    {{ taskInstanceTitle(ti) }}
                    <span v-if="ti.product" class="text-indigo-500 dark:text-indigo-400">
                        — {{ ti.quantity }}× {{ ti.product.brand.name }} {{ ti.product.model }}
                    </span>
                </span>
            </li>
            <li v-if="serviceOrder.task_instances.length > maxTasks"
                class="text-xs text-gray-400 dark:text-slate-500 pl-2.5">
                +{{ serviceOrder.task_instances.length - maxTasks }} meer
            </li>
        </ul>
        <div class="mt-1.5 flex items-center gap-1 text-[10px] text-gray-400 dark:text-slate-500">
            <ArrowsRightLeftIcon class="size-3" />
            <span>Sleep naar de planning (standaard min.)</span>
        </div>
    </div>
</template>

<script setup>
import { ArrowsRightLeftIcon, MapPinIcon } from '@heroicons/vue/24/outline'
import { taskInstanceTitle } from '@/Utilities/Utilities'

/**
 * Wat er op een werkbon staat zoals de planner het toont: klant, plaats,
 * omschrijving, taken en dat hij naar de planning te slepen is. De lijst met
 * ongeplande werkbonnen en de ballon bij een werkbon onder een projectbalk
 * tonen hetzelfde.
 */
defineProps({
    serviceOrder: { type: Object, required: true },
    maxTasks: { type: Number, default: 5 },
})
</script>
