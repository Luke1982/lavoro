<template>
    <DashCard fill class="@container overflow-hidden">
        <WidgetHeader title="Aankomende keuringen" link-href="/servicejobs" />
        <ul v-if="data.length" class="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-slate-800">
            <li v-for="item in data" :key="item.id" class="flex items-center gap-3 px-5 py-3">
                <span class="flex size-9 flex-none items-center justify-center rounded-lg" :style="tint('--dash-series-1')">
                    <CalendarDaysIcon class="size-4.5" :style="{ color: 'var(--dash-series-1)' }" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <Link :href="`/assets/${item.id}`"
                        class="block truncate text-[13px] font-semibold text-gray-900 hover:underline dark:text-slate-100">
                    {{ item.title }}
                    </Link>
                    <p class="truncate text-xs text-gray-500 dark:text-slate-400">{{ item.subtitle || '—' }}</p>
                </div>
                <span class="hidden flex-none whitespace-nowrap text-xs text-gray-400 @sm:block dark:text-slate-500">
                    {{ nlDate(item.date) }}
                </span>
                <span :class="['flex-none rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset', dueClasses(item.days)]">
                    {{ dueLabel(item.days) }}
                </span>
            </li>
        </ul>
        <p v-else class="flex flex-1 items-center px-5 pb-6 text-sm text-gray-500 dark:text-slate-400">Geen geplande keuringen</p>
    </DashCard>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { CalendarDaysIcon } from '@lucide/vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';
import { dueClasses, dueLabel, tint } from '@/Components/Dashboard/dashboardStyle';
import { nlDate } from '@/Utilities/Utilities';

defineProps({
    data: { type: Array, required: true },
});
</script>
