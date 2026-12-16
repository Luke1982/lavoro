<template>
    <Teleport defer to="#app-header-actions" :disabled="!movesToBar">
        <button v-if="(inBar || plain) && offered" v-bind="movesToBar ? { 'data-tour': $attrs['data-tour'] } : $attrs"
            type="button" :title="title" :aria-label="title"
            :class="inBar ? 'p-2 text-sidebar-muted hover:text-lavoro-green' : 'rounded-md p-1 text-gray-400 hover:text-gray-500 dark:hover:text-slate-300'"
            @click="open">
            <AcademicCapIcon :class="inBar ? 'size-6' : 'size-5'" />
        </button>
        <AssistantButton v-if="movesToBar" bar :data-tour="assistantSpot" />
    </Teleport>
    <ButtonGroup v-if="!inBar && !plain" :class="$attrs.class">
        <PillButton v-if="offered" :data-tour="$attrs['data-tour']" :title="title" :aria-label="title"
            class="text-lavoro-blue hover:bg-lavoro-lightblue dark:text-blue-300 dark:hover:bg-slate-800" @click="open">
            <AcademicCapIcon class="size-5" />
            <span v-if="label" class="hidden text-xs font-medium xl:inline">{{ label }}</span>
        </PillButton>
        <AssistantButton :data-tour="assistantSpot" />
    </ButtonGroup>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { useMediaQuery } from '@vueuse/core'
import { AcademicCapIcon } from '@heroicons/vue/24/outline'
import AssistantButton from '@/Components/Assistant/AssistantButton.vue'
import ButtonGroup from '@/Components/UI/ButtonGroup.vue'
import PillButton from '@/Components/UI/PillButton.vue'
import { tourById } from '@/Tours/catalog'
import { announceTourPage, availableChapters, leaveTourPage, openPicker } from '@/Tours/engine'

defineOptions({ inheritAttrs: false })

/**
 * Reopens a page's rondleiding at any time. Being on the page is also what tells
 * the rondleiding it may introduce itself the first time somebody comes here.
 *
 * It shares its pill with the assistant, for whoever may use it: both are where
 * you go to ask how this page works. A `data-tour` names the rondleiding's own
 * half, `assistantSpot` the assistant's.
 *
 * Below `lg`, where the dark bar stands at the top of the screen, the pill moves
 * into that bar by itself, drawn like the search and the bell beside it, so the
 * page header keeps its room for the title. With `bar` it is always drawn that
 * way, for a caller that puts it in the bar itself. With `plain` it is a bare
 * icon in the light header of a panel, drawn like the close button beside it.
 */
const props = defineProps({
    tour: { type: String, required: true },
    label: { type: String, default: 'Rondleiding' },
    bar: { type: Boolean, default: false },
    plain: { type: Boolean, default: false },
    assistantSpot: { type: String, default: null },
})

const wide = useMediaQuery('(min-width: 1024px)')
const movesToBar = computed(() => !props.bar && !props.plain && !wide.value)
const inBar = computed(() => props.bar || movesToBar.value)

const offered = computed(() => availableChapters(props.tour).length > 0)
const title = computed(() => tourById(props.tour)?.title ?? 'Rondleiding')

function open() {
    openPicker(props.tour)
}

onMounted(() => announceTourPage(props.tour))
onBeforeUnmount(() => leaveTourPage(props.tour))
</script>
