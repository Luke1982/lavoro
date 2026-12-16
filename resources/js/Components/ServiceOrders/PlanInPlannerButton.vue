<template>
    <DropdownMenuItem v-if="showButton && variant === 'menu'" :href="plannerUrl">
        <CalendarDaysIcon class="size-4" />
        Inplannen
    </DropdownMenuItem>
    <Link v-else-if="showButton" :href="plannerUrl" class="relative z-10 shrink-0" @click.stop
        :aria-label="`Werkbon ${serviceorder.id} inplannen in de planning`">
        <span v-if="variant === 'button'"
            :class="`${pill} text-gray-700 hover:bg-gray-50 dark:text-slate-200 dark:hover:bg-slate-700`">
            <CalendarDaysIcon class="size-5" />
            Inplannen
        </span>
        <span v-else-if="variant === 'circle'" v-tooltip="'Inplannen in de planning'"
            class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2 flex text-lavoro-darkerblue">
            <CalendarDaysIcon class="h-5 w-5" />
        </span>
        <CalendarDaysIcon v-else v-tooltip="'Inplannen in de planning'"
            class="size-4.5 cursor-pointer text-lavoro-blue dark:text-blue-400 opacity-70 transition hover:opacity-100" />
    </Link>
</template>

<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { CalendarDaysIcon } from '@heroicons/vue/24/outline'
import DropdownMenuItem from '@/Components/UI/DropdownMenuItem.vue'
import { usePillButton } from '@/Composables/useButtonGroup.js'
import { mayPlanServiceOrder } from '@/Utilities/serviceOrders'

const props = defineProps({
    serviceorder: { type: Object, required: true },
    /** icon (in a line of text), circle (a list row), button (in a ButtonGroup) or menu (a line in a DropdownMenu). */
    variant: { type: String, default: 'icon' },
})

const showButton = computed(() => mayPlanServiceOrder(props.serviceorder))

const pill = usePillButton()

const plannerUrl = computed(() => `/planner?highlightserviceorder=${props.serviceorder.id}`)
</script>
