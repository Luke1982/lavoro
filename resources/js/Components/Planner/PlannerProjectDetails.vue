<template>
    <div data-tour="planner.project.details" class="w-80 p-3 text-gray-900 dark:text-slate-100">
        <div class="flex items-center justify-between gap-2 text-xs">
            <span class="text-gray-500 dark:text-slate-400">{{ project.number }}</span>
            <span :class="projectStatusClass(status)" class="font-medium">{{ status }}</span>
        </div>
        <div class="text-sm font-semibold leading-tight">{{ project.title }}</div>
        <div v-if="project.customer" class="text-xs font-medium text-lavoro-blue dark:text-blue-400 truncate">
            {{ project.customer.name }}
        </div>

        <div class="mt-2 space-y-0.5 text-xs text-gray-600 dark:text-slate-300">
            <div class="flex items-center gap-1.5">
                <CalendarIcon class="size-3.5 shrink-0 text-gray-400" />
                {{ nlDate(project.start_date) }} – {{ nlDate(project.end_date) }}
            </div>
            <div v-if="overview?.project.project_leader" class="flex items-center gap-1.5">
                <UserIcon class="size-3.5 shrink-0 text-gray-400" />
                {{ overview.project.project_leader }}
            </div>
            <div v-if="overview?.project.location" class="flex items-center gap-1.5">
                <MapPinIcon class="size-3.5 shrink-0 text-gray-400" />
                <span class="truncate">{{ overview.project.location }}</span>
            </div>
        </div>

        <p v-if="overview?.project.description"
            class="mt-2 text-xs text-gray-600 dark:text-slate-400 line-clamp-3 whitespace-pre-line">
            {{ overview.project.description }}
        </p>

        <div v-if="loading" class="mt-3 text-xs text-gray-400 dark:text-slate-500">Project laden…</div>
        <div v-else-if="failed" class="mt-3 text-xs text-red-600 dark:text-red-400">Kon het project niet laden.</div>

        <template v-else-if="overview">
            <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded bg-gray-50 dark:bg-slate-800 px-1 py-1.5">
                    <dt class="text-[10px] text-gray-500 dark:text-slate-400">Werkbonnen</dt>
                    <dd class="text-xs font-semibold">{{ figures.orders.closed }} / {{ figures.orders.total }} klaar</dd>
                </div>
                <div class="rounded bg-gray-50 dark:bg-slate-800 px-1 py-1.5">
                    <dt class="text-[10px] text-gray-500 dark:text-slate-400">Mijlpalen</dt>
                    <dd class="text-xs font-semibold"
                        :class="figures.milestones.overdue ? 'text-red-600 dark:text-red-400' : ''">
                        {{ figures.milestones.reached }} / {{ figures.milestones.total }} behaald
                    </dd>
                </div>
                <div class="rounded bg-gray-50 dark:bg-slate-800 px-1 py-1.5">
                    <dt class="text-[10px] text-gray-500 dark:text-slate-400">Uren</dt>
                    <dd class="text-xs font-semibold" :class="overBudget ? 'text-red-600 dark:text-red-400' : ''">
                        {{ hours(figures.hours.worked) }} / {{ hours(figures.hours.budget ?? figures.hours.planned) }}
                    </dd>
                </div>
            </dl>

            <div v-if="openMilestones.length" class="mt-3">
                <div class="text-[11px] font-semibold text-gray-500 dark:text-slate-400">Volgende mijlpalen</div>
                <ul class="mt-0.5 space-y-0.5">
                    <li v-for="milestone in openMilestones" :key="milestone.milestone_id"
                        class="flex items-center justify-between gap-2 text-xs">
                        <span class="truncate">{{ milestone.title }}</span>
                        <span class="shrink-0"
                            :class="milestone.state === 'overdue' ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-slate-400'">
                            {{ milestone.state === 'overdue' ? lateBy(milestone.days_late) : nlDate(milestone.projected_date) }}
                        </span>
                    </li>
                </ul>
            </div>

            <div v-if="overview.service_orders.length" class="mt-3">
                <div class="text-[11px] font-semibold text-gray-500 dark:text-slate-400">
                    Werkbonnen ({{ overview.total_orders }})
                </div>
                <ul class="mt-0.5 divide-y divide-gray-100 dark:divide-slate-800">
                    <li v-for="order in overview.service_orders" :key="order.service_order_id">
                        <component :is="canOpenOrders ? Link : 'div'"
                            :href="canOpenOrders ? `/serviceorders/${order.service_order_id}` : undefined"
                            :draggable="order.awaits_planning ? 'true' : undefined"
                            class="flex items-center gap-2 py-1 text-xs bg-white dark:bg-slate-900"
                            :class="[
                                canOpenOrders ? 'hover:text-lavoro-blue dark:hover:text-blue-400' : '',
                                order.awaits_planning ? 'cursor-grab active:cursor-grabbing' : '',
                            ]"
                            @dragstart="onDragStart($event, order)">
                            <ArrowsRightLeftIcon v-if="order.awaits_planning"
                                class="size-3 shrink-0 text-gray-400 dark:text-slate-500" />
                            <span class="font-semibold shrink-0">#{{ order.service_order_id }}</span>
                            <span class="truncate flex-1 text-gray-600 dark:text-slate-400">{{ order.description || order.stage }}</span>
                            <span class="shrink-0 text-[11px]" :class="orderStateClass(order)">{{ orderState(order) }}</span>
                        </component>
                    </li>
                </ul>
                <div v-if="overview.total_orders > overview.service_orders.length"
                    class="mt-0.5 text-[11px] text-gray-400 dark:text-slate-500">
                    +{{ overview.total_orders - overview.service_orders.length }} meer op de projectpagina
                </div>
                <div v-if="overview.service_orders.some(order => order.awaits_planning)"
                    class="mt-1 flex items-center gap-1 text-[10px] text-gray-400 dark:text-slate-500">
                    <ArrowsRightLeftIcon class="size-3" />
                    <span>Sleep een werkbon met dit teken naar de planning</span>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { hideAllPoppers } from 'floating-vue'
import { ArrowsRightLeftIcon, CalendarIcon, MapPinIcon, UserIcon } from '@heroicons/vue/24/outline'
import { nlDate, nlDecimal, projectStatusClass } from '@/Utilities/Utilities'
import { canReadServiceOrders } from '@/Utilities/serviceOrders'
import { loadProjectOverview } from '@/Utilities/projectOverviews'
import { setServiceOrderDragData } from '@/Utilities/plannerDnd'
import { startFlyingDragImage } from '@/Utilities/flyingDragImage'

/**
 * Het hele project in een ballon naast zijn balk in de planner: looptijd,
 * projectleider, voortgang, de mijlpalen die nog komen en al zijn werkbonnen,
 * ook die al ingepland zijn. Wat er niet in de balk staat komt van de server,
 * pas als iemand de balk aanwijst.
 */
const props = defineProps({
    project: { type: Object, required: true },
})

const SHOWN_MILESTONES = 3

const overview = ref(null)
const failed = ref(false)
const loading = computed(() => !overview.value && !failed.value)

const status = computed(() => overview.value?.project.status ?? props.project.status)
const figures = computed(() => overview.value?.figures)
const canOpenOrders = canReadServiceOrders()

const openMilestones = computed(() =>
    overview.value.milestones
        .filter(milestone => milestone.state === 'open' || milestone.state === 'overdue')
        .slice(0, SHOWN_MILESTONES)
)

const overBudget = computed(() => {
    const budget = figures.value?.hours.budget
    return budget != null && figures.value.hours.worked > budget
})

function hours(value) {
    return value == null ? '–' : `${nlDecimal(value)} u`
}

function lateBy(days) {
    return `${days} ${days === 1 ? 'dag' : 'dagen'} te laat`
}

function orderState(order) {
    if (order.is_closed) return order.stage
    if (order.first_appointment) return `gepland ${nlDate(order.first_appointment)}`
    return 'niet gepland'
}

function orderStateClass(order) {
    if (order.is_closed) return 'text-green-600 dark:text-green-400'
    if (order.first_appointment) return 'text-gray-500 dark:text-slate-400'
    return 'text-amber-600 dark:text-amber-400'
}

/**
 * Een werkbon die op een afspraak wacht sleep je uit de ballon net zo naar de
 * planning als uit de lijst rechts; die van een afgelopen project staan alleen
 * daar en niet onder de balk. Eenmaal onderweg gaat de ballon dicht, zodat hij
 * niet over de planning ligt.
 */
function onDragStart(e, order) {
    if (!order.awaits_planning) return

    setServiceOrderDragData(e, {
        id: order.service_order_id,
        description: order.description,
        customer_id: overview.value.project.customer_id,
    })
    startFlyingDragImage(e)
    requestAnimationFrame(() => hideAllPoppers())
}

onMounted(async () => {
    try {
        overview.value = await loadProjectOverview(props.project.id)
    } catch {
        failed.value = true
    }
})
</script>
