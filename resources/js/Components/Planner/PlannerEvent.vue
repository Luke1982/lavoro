<template>
    <div ref="card" data-planner-event :data-event-id="event.id" :data-tour="isShared ? 'planner.event.shared' : 'planner.event'"
        class="absolute rounded-md shadow-sm cursor-grab select-none border-l-4 text-gray-900 dark:text-slate-100"
        :class="[
            isBeingDragged ? 'opacity-30' : '',
            isShared ? 'ring-1 ring-offset-1 ring-blue-300/60 dark:ring-blue-500/30' : '',
            isHighlighted ? 'ring-2 ring-offset-2 ring-lavoro-blue animate-pulse' : '',
        ]" :style="style" @pointerdown.stop="onPointerDown" @click.stop="$emit('click')"
        @contextmenu.prevent.stop="$emit('contextmenu', $event, executionControls.menuItems)">
        <VMenu class="h-full" placement="top" :distance="2" :delay="{ show: 200, hide: 300 }"
            :disabled="!hasPopover || isBeingDragged">
            <!-- Content sticks to the left visible grid edge (past the frozen sidebar) so it stays readable while scrolling horizontally. -->
            <div class="flex flex-col h-full w-fit max-w-full overflow-hidden sticky left-64"
                :class="[isCompact ? 'py-1' : 'py-2', isNarrow ? 'px-2' : 'px-3']">
                <div class="text-xs font-semibold leading-tight truncate flex items-center gap-1"
                    :class="isCancelled ? 'line-through text-gray-500 dark:text-slate-400' : ''">
                    <ExclamationTriangleIcon v-if="event.is_preliminary" class="size-3 shrink-0 text-amber-500" />
                    <ArrowsRightLeftIcon v-if="isSourceWithDivergingCompanions" class="size-3 shrink-0 text-lavoro-blue dark:text-blue-400"
                        v-tooltip="'Uitvoerende met afwijkende tijden'" />
                    <span class="truncate">#{{ event.id }} {{ event.name || event.title }}</span>
                </div>
                <div v-if="showsDetails && event.customer_name" class="text-[11px] text-gray-600 dark:text-slate-400 truncate">
                    {{ event.customer_name }}
                </div>
                <div v-if="!isCompact" class="text-[11px] text-gray-600 dark:text-slate-400 flex items-center gap-1">
                    <ClockIcon v-if="!isNarrow" class="size-3 shrink-0" />
                    <span class="truncate">{{ effectiveStartLabel }} – {{ effectiveEndLabel }}</span>
                    <template v-if="userBreaktime && !isNarrow">
                        <ClockFading class="size-3 shrink-0 ml-0.5 text-gray-400" />
                        <span class="text-gray-400">{{ userBreaktime }}m</span>
                    </template>
                    <span v-if="isShared" data-tour="planner.event.lock" class="ml-1" v-tooltip="'Gedeeld – meerdere monteurs staan hierop'">🔒</span>
                </div>
                <div v-if="!isCompact && event.location" class="text-[11px] text-gray-500 dark:text-slate-400 flex items-center gap-1 min-w-0">
                    <MapPinIcon class="size-3 shrink-0" />
                    <span class="truncate">{{ event.location }}</span>
                    <ExclamationTriangleIcon v-if="event.location_differs_from_service_order"
                        class="size-3 shrink-0 text-amber-500" v-tooltip="'Andere locatie dan de werkbon'" />
                </div>
                <div v-if="showsDetails && !event.eventable_id && event.description"
                    class="text-[11px] text-gray-600 dark:text-slate-400 mt-0.5 line-clamp-2 whitespace-pre-line">
                    {{ event.description }}
                </div>
                <button v-if="!isCompact && event.eventable_id"
                    class="mt-1 inline-flex items-center gap-1 max-w-full min-w-0 overflow-hidden self-start text-[10px] text-gray-600 dark:text-slate-400 bg-white/80 dark:bg-slate-900/80 border border-gray-200 dark:border-slate-700 rounded px-1.5 py-1.5 hover:border-gray-300 dark:hover:border-slate-600 transition leading-none"
                    @pointerdown.stop @click.stop="router.visit(serviceOrderUrl)">
                    <BuildingOfficeIcon class="size-3 shrink-0" />
                    <span class="truncate min-w-0">{{ formatWbNumber(event.eventable_id) }}</span>
                    <template v-if="event.project_name">
                        <ClipboardDocumentListIcon class="size-3 shrink-0 text-lavoro-blue dark:text-blue-400"
                            v-tooltip="event.project_name" />
                    </template>
                    <TriangleAlert v-if="event.is_incomplete" class="size-3 shrink-0 text-amber-500"
                        v-tooltip="'Werkbon gedeeltelijk afgerond'" />
                    <CircleCheck v-else-if="event.is_closed" class="size-3 shrink-0 text-green-600 dark:text-green-400"
                        v-tooltip="'Werkbon afgerond'" />
                    <Banknote v-if="event.is_invoiced" class="size-3 shrink-0 text-emerald-600 dark:text-emerald-400"
                        v-tooltip="'Werkbon gefactureerd'" />
                    <ArrowTopRightOnSquareIcon v-if="!isNarrow" class="size-3 shrink-0" />
                </button>
            </div>
            <template #popper>
                <div class="p-3 text-gray-900 dark:text-slate-100 max-w-xs min-w-[14rem]">
                    <div class="text-sm font-semibold leading-tight">
                        #{{ event.id }} {{ event.name || event.title }}
                    </div>
                    <div v-if="event.customer_name" class="text-xs mt-1 text-gray-700 dark:text-slate-200">
                        <span class="text-gray-500 dark:text-slate-400">Klant:</span> {{ event.customer_name }}
                    </div>
                    <div v-if="event.eventable_id" class="text-xs mt-0.5 text-gray-700 dark:text-slate-200">
                        <span class="text-gray-500 dark:text-slate-400">Werkbon:</span>
                        <Link :href="serviceOrderUrl"
                            class="ml-1 inline-flex items-center gap-1 font-medium text-lavoro-blue dark:text-blue-400 hover:underline">
                            {{ formatWbNumber(event.eventable_id) }}
                            <ArrowTopRightOnSquareIcon class="size-3 shrink-0" />
                        </Link>
                    </div>
                    <div v-if="event.lead" class="text-xs mt-0.5 flex items-center gap-1 text-gray-700 dark:text-slate-200">
                        <Crown class="size-3 shrink-0 text-amber-500" />
                        <span class="text-gray-500 dark:text-slate-400">Hoofdverantwoordelijke:</span> {{ event.lead.name }}
                    </div>
                    <div v-if="event.project_name" class="text-xs mt-0.5 text-gray-700 dark:text-slate-200">
                        <span class="text-gray-500 dark:text-slate-400">Project:</span> {{ event.project_name }}
                    </div>
                    <div class="text-xs mt-1 flex items-center gap-1 text-gray-600 dark:text-slate-300">
                        <ClockIcon class="size-3" />
                        {{ effectiveStartLabel }} – {{ effectiveEndLabel }}
                    </div>
                    <div v-if="event.location"
                        class="text-xs mt-1 flex items-center gap-1 text-gray-600 dark:text-slate-300">
                        <MapPinIcon class="size-3 shrink-0" />
                        {{ event.location }}
                    </div>
                    <div v-if="event.location_differs_from_service_order"
                        class="text-xs mt-1 flex items-center gap-1 text-amber-600 dark:text-amber-500">
                        <ExclamationTriangleIcon class="size-3 shrink-0" />
                        Andere locatie dan de werkbon
                    </div>
                    <div v-if="event.description" class="text-xs mt-2 whitespace-pre-line">
                        {{ event.description }}
                    </div>
                </div>
            </template>
        </VMenu>
        <div class="absolute right-1 flex items-center gap-1 pointer-events-none rounded bg-white dark:bg-slate-800 px-1 py-0.5 shadow-sm empty:hidden"
            :class="isNarrow && !isCompact ? 'bottom-1' : 'top-1'">
            <button v-if="hasPermission('event.provide_feedback') && !event.eventable_id" class="pointer-events-auto relative"
                @click.stop="$emit('open-feedback', event)" v-tooltip="'Terugkoppeling'">
                <MessageCircleReply class="size-3 text-gray-500 dark:text-slate-400 hover:text-lavoro-blue dark:hover:text-blue-400" />
                <span v-if="feedbackCount > 0"
                    class="absolute -top-1.5 -right-1.5 min-w-[13px] h-[13px] px-0.5 rounded-full bg-lavoro-blue text-white text-[8px] leading-[13px] text-center font-semibold">
                    {{ feedbackCount }}
                </span>
            </button>
            <EventExecutionControls ref="executionControls" :event="event" :user-id="userId" class="pointer-events-auto"
                @changed="$emit('changed')" />
            <span v-if="isLead" v-tooltip="'Hoofdverantwoordelijke van deze werkbon'"
                class="pointer-events-auto inline-flex items-center rounded bg-amber-100 dark:bg-amber-900/40 px-1 py-px text-amber-600 dark:text-amber-300">
                <Crown class="size-2.5" />
            </span>
            <span v-if="userTravelTime > 0" v-tooltip="`Reistijd: ${userTravelTime} min`"
                class="pointer-events-auto inline-flex items-center gap-0.5 rounded bg-gray-100 dark:bg-slate-700 px-1 py-px text-[9px] font-semibold leading-none text-gray-600 dark:text-slate-300">
                <Car class="size-2.5" />
                {{ userTravelTime }}m
            </span>
            <span v-for="role in currentUserRoles" :key="role.id"
                class="inline-flex items-center rounded px-1 py-px text-[9px] font-semibold leading-none text-white"
                :style="{ backgroundColor: role.color }" v-tooltip="role.name">
                {{ roleInitials(role.name) }}
            </span>
            <div v-if="event.from_google" v-tooltip="'Afkomstig uit Google Calendar'">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="size-3">
                    <path
                        d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
                        fill="#4285F4" />
                    <path
                        d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                        fill="#34A853" />
                    <path
                        d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"
                        fill="#FBBC05" />
                    <path
                        d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"
                        fill="#EA4335" />
                </svg>
            </div>

        </div>
        <div class="absolute top-0 bottom-0 left-0 w-1.5 cursor-ew-resize"
            @pointerdown.stop="onResize($event, 'start')"></div>
        <div class="absolute top-0 bottom-0 right-0 w-1.5 cursor-ew-resize" @pointerdown.stop="onResize($event, 'end')">
        </div>
    </div>
</template>

<script setup>
import { computed, useTemplateRef } from 'vue'
import { useElementSize } from '@vueuse/core'
import { ClockIcon, ExclamationTriangleIcon, BuildingOfficeIcon, ArrowTopRightOnSquareIcon, MapPinIcon, ClipboardDocumentListIcon, ArrowsRightLeftIcon } from '@heroicons/vue/24/outline'
import EventExecutionControls from '@/Components/Planner/EventExecutionControls.vue'
import { ClockFading, TriangleAlert, CircleCheck, Banknote, MessageCircleReply, Car, Crown } from '@lucide/vue'
import { router, Link } from '@inertiajs/vue3'
import { nlTime, hasPermission, roleInitials, formatWbNumber } from '@/Utilities/Utilities'
import { useEventLeadingColor, COMPLETED_PATTERN } from '@/Composables/useEventLeadingColor'
import { effectiveMinutesFor, isCancelledForUser } from '@/Utilities/plannerOverlaps'

const { rolesForUser, resolveLeadingColor } = useEventLeadingColor()

const props = defineProps({
    event: { type: Object, required: true },
    userId: { type: Number, required: true },
    day: { type: Object, required: true },
    slotMinutes: { type: Number, default: 30 },
    dayStartHour: { type: Number, default: 7 },
    dayEndHour: { type: Number, default: 18 },
    rowHeight: { type: Number, default: 120 },
    eventPaddingY: { type: Number, default: 14 },
    isShared: { type: Boolean, default: false },
    isBeingDragged: { type: Boolean, default: false },
    isHighlighted: { type: Boolean, default: false },
    userRoles: { type: Array, default: () => [] },
    leadingColor: { type: String, default: 'event' },
    renderStartMin: { type: Number, default: null },
    renderEndMin: { type: Number, default: null },
    stackSlot: { type: Number, default: 0 },
    stackTotal: { type: Number, default: 1 },
})

const emit = defineEmits(['click', 'contextmenu', 'pointerdown-on-event', 'pointerdown-on-resize', 'changed', 'open-feedback'])

const card = useTemplateRef('card')
const executionControls = useTemplateRef('executionControls')

const totalMin = computed(() => (props.dayEndHour - props.dayStartHour) * 60)
const isLead = computed(() => props.event.lead?.id === props.userId)
const feedbackCount = computed(() => (props.event.remarks_count || 0) + (props.event.images_count || 0))
const serviceOrderUrl = computed(() => '/serviceorders/' + props.event.eventable_id)

const currentUserRoles = computed(() => rolesForUser(
    props.event.executing_users?.find(u => u.id === props.userId)?.user_role_ids,
    props.userRoles
))

const firstRoleColor = computed(() => currentUserRoles.value[0]?.color || null)


const userStatus = computed(() =>
    props.event.executing_users?.find(u => u.id === props.userId)?.completion_status ?? 'Gepland'
)

const isClosedForUser = computed(() =>
    userStatus.value === 'Afgerond' || userStatus.value === 'Geannuleerd'
)

const isCancelled = computed(() => isCancelledForUser(props.event, props.userId))

const isClipped = computed(() => props.renderStartMin !== null || props.renderEndMin !== null)
const userBreaktime = computed(() =>
    props.event.executing_users?.find(u => u.id === props.userId)?.breaktime ?? 0
)
const userTravelTime = computed(() =>
    props.event.executing_users?.find(u => u.id === props.userId)?.travel_time_minutes ?? 0
)

const divergingUser = computed(() =>
    props.event.executing_users?.find(u => u.id === props.userId && u.has_diverging_times) ?? null
)

const isSourceWithDivergingCompanions = computed(() =>
    !divergingUser.value && (props.event.executing_users?.some(u => u.has_diverging_times) ?? false)
)

const effectiveMinutes = computed(() => effectiveMinutesFor(props.event, props.userId, props.dayStartHour))

const effectiveStartLabel = computed(() =>
    divergingUser.value?.diverging_start
        ? divergingUser.value.diverging_start.slice(0, 5)
        : formatTime(props.event.start)
)

const effectiveEndLabel = computed(() =>
    divergingUser.value?.diverging_end
        ? divergingUser.value.diverging_end.slice(0, 5)
        : formatTime(props.event.end)
)

const isStacked = computed(() => props.stackTotal > 1)

// Lane is collapsed/compact — show only the title so nothing overflows the short
// card. A stacked card only gets its share of the lane.
const isCompact = computed(() => props.rowHeight / props.stackTotal < 70)

const NARROW_WIDTH = 160
const { width: cardWidth } = useElementSize(card)
const isNarrow = computed(() => cardWidth.value < NARROW_WIDTH)
const showsDetails = computed(() => !isCompact.value && !isNarrow.value)
const hasPopover = computed(() => !showsDetails.value || isClipped.value)

// Identical cards split the lane into slots so none of them is unreachable.
const STACK_GAP = 3

const stackGeometry = computed(() => {
    const laneHeight = props.rowHeight - props.eventPaddingY * 2
    const slotHeight = laneHeight / props.stackTotal
    return {
        top: props.eventPaddingY + props.stackSlot * slotHeight + 'px',
        height: Math.max(1, slotHeight - STACK_GAP) + 'px',
    }
})

const style = computed(() => {
    const startMin = Math.max(0, props.renderStartMin ?? effectiveMinutes.value.startMin)
    const endMin = Math.min(totalMin.value, props.renderEndMin ?? effectiveMinutes.value.endMin)
    const leftPct = (startMin / totalMin.value) * 100
    const widthPct = Math.max(2, ((endMin - startMin) / totalMin.value) * 100)
    const color = resolveLeadingColor({
        eventColor: props.event.color,
        roleColor: firstRoleColor.value,
        leadingColor: props.leadingColor,
        isClosed: isClosedForUser.value,
    })
    const bgStrength = props.event.is_preliminary ? '8%' : '18%'
    return {
        left: leftPct + '%',
        width: widthPct + '%',
        ...(isStacked.value
            ? stackGeometry.value
            : { top: props.eventPaddingY + 'px', bottom: props.eventPaddingY + 'px' }),
        backgroundColor: `color-mix(in srgb, ${color} ${bgStrength}, var(--tint-base))`,
        ...(isClosedForUser.value ? { backgroundImage: COMPLETED_PATTERN } : {}),
        borderColor: color,
        borderLeftStyle: props.event.is_preliminary ? 'dashed' : 'solid',
        transition: 'top 200ms ease-in-out, bottom 200ms ease-in-out, height 200ms ease-in-out',
        zIndex: 6,
    }
})

function formatTime(date) {
    return nlTime(date)
}

function onPointerDown(e) {
    emit('pointerdown-on-event', e)
}

function onResize(e, edge) {
    e.edge = edge
    emit('pointerdown-on-resize', e)
}
</script>
