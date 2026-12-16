<template>
    <DashCard fill class="@container overflow-hidden">
        <WidgetHeader title="Actieve storingen" link-href="/tickets" />
        <ul v-if="data.length" class="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-slate-800">
            <li v-for="ticket in data" :key="ticket.id" class="flex items-center gap-3 px-5 py-3">
                <span class="flex size-9 flex-none items-center justify-center rounded-lg" :style="tint('--dash-series-5')">
                    <PhoneCallIcon class="size-4.5" :style="{ color: 'var(--dash-series-5)' }" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <Link :href="`/tickets/${ticket.id}`"
                        class="block truncate text-[13px] font-semibold text-gray-900 hover:underline dark:text-slate-100">
                    {{ ticket.subject || `Storing #${ticket.id}` }}
                    </Link>
                    <p class="truncate text-xs text-gray-500 dark:text-slate-400">{{ ticket.customer || '—' }}</p>
                </div>
                <span class="hidden flex-none whitespace-nowrap text-xs text-gray-400 @sm:block dark:text-slate-500">
                    {{ nlRelativeDateTime(ticket.created_at) }}
                </span>
                <span
                    :class="['flex-none rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset', ticketPriorityClasses(ticket.priority)]">
                    {{ ticket.priority || 'Onbekend' }}
                </span>
            </li>
        </ul>
        <p v-else class="flex flex-1 items-center px-5 pb-6 text-sm text-gray-500 dark:text-slate-400">Geen openstaande storingen</p>
    </DashCard>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { PhoneCallIcon } from '@lucide/vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';
import { tint } from '@/Components/Dashboard/dashboardStyle';
import { nlRelativeDateTime, ticketPriorityClasses } from '@/Utilities/Utilities';

defineProps({
    data: { type: Array, required: true },
});
</script>
