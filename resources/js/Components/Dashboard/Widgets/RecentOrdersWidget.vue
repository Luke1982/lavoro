<template>
    <DashCard fill class="@container overflow-hidden">
        <WidgetHeader title="Recente werkbonnen" link-href="/serviceorders" />
        <ul v-if="data.length" class="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-slate-800">
            <li v-for="order in data" :key="order.id" class="flex items-center gap-3 px-5 py-3">
                <span class="flex size-9 flex-none items-center justify-center rounded-lg"
                    :style="tint(order.is_closed ? '--dash-series-2' : '--dash-series-1')">
                    <FileTextIcon class="size-4.5"
                        :style="{ color: `var(${order.is_closed ? '--dash-series-2' : '--dash-series-1'})` }"
                        aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <Link :href="`/serviceorders/${order.id}`"
                        class="block truncate text-[13px] font-semibold text-gray-900 hover:underline dark:text-slate-100">
                    {{ formatWbNumber(order.id) }}
                    </Link>
                    <p class="truncate text-xs text-gray-500 dark:text-slate-400">
                        {{ order.description || order.customer || '—' }}
                    </p>
                </div>
                <span class="hidden flex-none whitespace-nowrap text-xs text-gray-400 @sm:block dark:text-slate-500">
                    {{ nlRelativeDateTime(order.updated_at) }}
                </span>
                <span
                    class="flex-none rounded-full bg-gray-100 px-2.5 py-1 text-[11px] font-medium text-gray-700 ring-1 ring-inset ring-gray-200 dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-700">
                    {{ order.stage || 'Geen fase' }}
                </span>
            </li>
        </ul>
        <p v-else class="flex flex-1 items-center px-5 pb-6 text-sm text-gray-500 dark:text-slate-400">Geen werkbonnen</p>
    </DashCard>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { FileTextIcon } from '@lucide/vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';
import { tint } from '@/Components/Dashboard/dashboardStyle';
import { formatWbNumber, nlRelativeDateTime } from '@/Utilities/Utilities';

defineProps({
    data: { type: Array, required: true },
});
</script>
