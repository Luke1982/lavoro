<template>
    <DashCard fill class="overflow-hidden">
        <WidgetHeader title="Agenda (vandaag)" link-href="/planner" link-label="Bekijk planner" />
        <ol v-if="data.length" class="min-h-0 flex-1 overflow-y-auto px-5">
            <li v-for="(item, index) in data" :key="item.id" class="flex gap-2.5">
                <span class="w-10 flex-none pt-0.5 text-xs font-semibold tabular-nums text-gray-500 dark:text-slate-400">
                    {{ nlTime(item.start) }}
                </span>
                <span class="flex flex-none flex-col items-center" aria-hidden="true">
                    <span class="mt-1 size-2.5 rounded-full" :style="{ backgroundColor: eventStatusColor(item.status) }" />
                    <span v-if="index < data.length - 1" class="mt-1 w-0.5 flex-1 rounded-full"
                        :style="{ backgroundColor: eventStatusColor(item.status), opacity: 0.3 }" />
                </span>
                <div class="min-w-0 flex-1 pb-4">
                    <div class="flex items-start justify-between gap-2">
                        <Link v-if="item.service_order_id" :href="`/serviceorders/${item.service_order_id}`"
                            class="truncate text-[13px] font-semibold text-gray-900 hover:underline dark:text-slate-100">
                        {{ formatWbNumber(item.service_order_id) }}
                        </Link>
                        <span v-else class="truncate text-[13px] font-semibold text-gray-900 dark:text-slate-100">
                            {{ item.type || 'Afspraak' }}
                        </span>
                        <span :class="eventStatusBadgeClass(item.status)">{{ item.status }}</span>
                    </div>
                    <p class="truncate text-sm text-gray-700 dark:text-slate-300">{{ item.name || '—' }}</p>
                    <p v-if="item.customer" class="truncate text-xs text-gray-400 dark:text-slate-500">
                        {{ item.customer }}
                    </p>
                </div>
            </li>
        </ol>
        <p v-else class="flex flex-1 items-center justify-center px-5 pb-8 text-sm text-gray-500 dark:text-slate-400">
            Vandaag staat er niets gepland
        </p>
        <div class="border-t border-gray-100 px-5 py-3 dark:border-slate-800">
            <Link href="/planner"
                class="inline-flex items-center gap-1 text-sm font-medium text-lavoro-blue hover:underline dark:text-blue-400">
            Bekijk volledige agenda
            <ArrowRightIcon class="size-4" aria-hidden="true" />
            </Link>
        </div>
    </DashCard>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { ArrowRightIcon } from '@lucide/vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';
import { eventStatusBadgeClass, formatWbNumber, nlTime } from '@/Utilities/Utilities';

defineProps({
    data: { type: Array, required: true },
});

const eventStatusColors = {
    Gepland: '#3b82f6',
    Gaande: '#f59e0b',
    Afgerond: '#22c55e',
    Geannuleerd: '#ef4444',
};

const eventStatusColor = (status) => eventStatusColors[status] ?? '#94a3b8';
</script>
