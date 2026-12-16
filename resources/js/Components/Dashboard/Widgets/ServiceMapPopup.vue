<template>
    <div class="min-w-60 text-sm">
        <p class="font-semibold text-gray-900 dark:text-slate-100">
            {{ [point.name, point.city].filter(Boolean).join(' — ') }}
        </p>

        <template v-for="group in groups" :key="group.title">
            <p class="mt-2 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-slate-400">{{ group.title }}</p>
            <ul class="space-y-0.5">
                <li v-for="row in group.rows.slice(0, ROWS)" :key="row.href">
                    <Link :href="row.href" class="font-medium !text-lavoro-blue hover:underline dark:!text-blue-400">
                    {{ row.label }}
                    </Link>
                    <span :class="row.late ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-slate-400'">
                        · {{ row.note }}
                    </span>
                </li>
                <li v-if="group.rows.length > ROWS" class="text-gray-500 dark:text-slate-400">
                    en {{ group.rows.length - ROWS }} meer
                </li>
            </ul>
        </template>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { dueLabel } from '@/Components/Dashboard/dashboardStyle';
import { nlDate } from '@/Utilities/Utilities';

const props = defineProps({
    /** One address of the kaart: { name, city, tickets: [...], inspections: [...] }. */
    point: { type: Object, required: true },
});

const ROWS = 5;

/** Storingen first: there somebody is waiting for a monteur. */
const groups = computed(() => [
    {
        title: 'Storingen',
        rows: props.point.tickets.map((ticket) => ({
            href: `/tickets/${ticket.id}`,
            label: ticket.subject || `Storing #${ticket.id}`,
            note: ticket.priority || 'geen prioriteit',
            late: false,
        })),
    },
    {
        title: 'Keuringen',
        rows: props.point.inspections.map((inspection) => ({
            href: `/assets/${inspection.id}`,
            label: [inspection.title, inspection.serial_number].filter(Boolean).join(' '),
            note: `${nlDate(inspection.date)}, ${dueLabel(inspection.days).toLowerCase()}`,
            late: inspection.days < 0,
        })),
    },
].filter((group) => group.rows.length));
</script>
