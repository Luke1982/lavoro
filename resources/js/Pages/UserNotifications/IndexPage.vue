<template>
    <IndexHeaderComponent title="Meldingen" :subtitle="subtitle" :show-search="false">
        <template #actions>
            <TourButton tour="meldingen" />
        </template>
    </IndexHeaderComponent>

    <BoxComponent class="mt-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-3 dark:border-slate-700">
            <div class="flex flex-wrap items-center gap-x-1 gap-y-2" data-tour="meldingen.tabs">
                <Link v-for="tab in tabs" :key="tab.id" :href="tab.href" preserve-scroll :class="[
                    'rounded-lg px-3 py-1.5 text-sm font-medium transition-colors',
                    tab.active
                        ? 'bg-lavoro-blue text-white'
                        : 'text-gray-600 hover:bg-gray-100 dark:text-slate-300 dark:hover:bg-slate-800',
                ]">
                    {{ tab.label }}
                </Link>

                <ListFilters v-if="shownTypes.length" :filters="typeFilter" :query="{ type: filter.type }" class="ml-2 w-56"
                    data-tour="meldingen.filter" />
            </div>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <SelectionControls v-if="rows.length" :selection="selection" noun="meldingen" data-tour="meldingen.select" />
                <button v-if="!selecting" type="button" data-tour="meldingen.read-all"
                    class="text-sm font-medium text-lavoro-blue dark:text-blue-400 hover:underline disabled:opacity-40"
                    :disabled="!unreadCount" @click="acknowledgeAll">
                    Alles markeren als gelezen
                </button>
            </div>
        </div>

        <p v-if="showingExample" class="mt-3 text-xs italic text-amber-700 dark:text-amber-400">
            Voorbeeld uit de rondleiding: deze meldingen bestaan niet echt.
        </p>

        <div class="-mx-4 mt-2 px-1 py-2 sm:-mx-2" data-tour="meldingen.list">
            <NotificationList :items="rows" tone="page" :selection="selection" @follow="follow"
                @acknowledge="acknowledge" />
        </div>

        <PaginationComponent v-if="notifications.last_page > 1" :paginator="notifications" class="mt-4" />
    </BoxComponent>

    <SelectionBar :count="selectedIds.length" noun="meldingen" @clear="selection.stop">
        <button type="button" :disabled="!unreadSelected" data-tour="meldingen.mark-selected" @click="acknowledgeSelection"
            class="inline-flex items-center gap-2 rounded-md bg-lavoro-blue px-4 py-2 text-sm font-bold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50">
            <CheckCheck class="size-4" aria-hidden="true" />
            Markeren als gelezen
        </button>
    </SelectionBar>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import { CheckCheck } from '@lucide/vue'
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue'
import BoxComponent from '@/Components/BoxComponent.vue'
import ListFilters from '@/Components/UI/ListFilters.vue'
import PaginationComponent from '@/Components/UI/PaginationComponent.vue'
import SelectionBar from '@/Components/UI/SelectionBar.vue'
import SelectionControls from '@/Components/UI/SelectionControls.vue'
import NotificationList from '@/Components/Notifications/NotificationList.vue'
import { useClickSelection } from '@/Composables/useClickSelection.js'
import { useNotifications } from '@/Composables/useNotifications.js'
import TourButton from '@/Components/Tour/TourButton.vue'
import { useTour } from '@/Composables/useTour'
import { exampleNotifications } from '@/Tours/examples'

/**
 * Alles wat er ooit gemeld is, met dezelfde drie tabbladen als het belletje.
 * Hier zijn ze links in plaats van knoppen: een filter dat je kunt delen en waar
 * de terugknop het goede doet. De soort komt daar los bij, zodat "ongelezen
 * storingen" één klik is.
 */
const props = defineProps({
    notifications: { type: Object, required: true },
    filter: { type: Object, default: () => ({}) },
    types: { type: Array, default: () => [] },
})

const rows = ref([...props.notifications.data])
const examples = ref(null)
const showingExample = computed(() => examples.value !== null)

/** Het soortfilter houdt de pagina vast: dan komen er nieuwe rijen zonder nieuwe pagina. */
watch(() => props.notifications, (notifications) => {
    rows.value = [...notifications.data]
    examples.value = null
})

const inbox = useNotifications(rows)
const { unreadCount } = inbox

/** Een voorbeeld uit de rondleiding bestaat niet: aanklikken of wegstrepen gaat nergens heen. */
const unlessExample = (action) => (...args) => (showingExample.value ? null : action(...args))
const follow = unlessExample(inbox.follow)
const acknowledge = unlessExample(inbox.acknowledge)
const acknowledgeAll = unlessExample(inbox.acknowledgeAll)

const selection = useClickSelection(() => rows.value.map((row) => row.id))
const { active: selecting, selectedIds } = selection

const unreadSelected = computed(() => rows.value.some((row) => !row.read_at && selection.isSelected(row.id)))

const acknowledgeSelection = unlessExample(async () => {
    if (await inbox.acknowledgeSelected(selectedIds.value)) selection.stop()
})

const subtitle = computed(() => (unreadCount.value ? unreadCount.value + ' ongelezen' : 'Alles gelezen'))

const shownTypes = computed(() => (props.types.length ? props.types : examples.value?.types ?? []))

const typeFilter = computed(() => [
    { param: 'type', placeholder: 'Alle soorten', everything: 'Alle soorten', options: shownTypes.value },
])

/** Een tabblad laat de gekozen soort staan. */
const tabHref = (params) => {
    const query = new URLSearchParams(params)
    if (props.filter.type) query.set('type', props.filter.type)
    const search = query.toString()

    return '/usernotifications' + (search ? '?' + search : '')
}

const tabs = computed(() => [
    { id: 'alles', label: 'Alles', href: tabHref({}), active: !props.filter.unread && !props.filter.important },
    { id: 'ongelezen', label: 'Ongelezen', href: tabHref({ unread: 1 }), active: !!props.filter.unread },
    { id: 'belangrijk', label: 'Belangrijk', href: tabHref({ important: 1 }), active: !!props.filter.important },
])

useTour('meldingen', {
    showExamples: () => {
        if (rows.value.length) return null
        examples.value = exampleNotifications()
        rows.value = examples.value.rows

        return () => {
            selection.stop()
            examples.value = null
            rows.value = [...props.notifications.data]
        }
    },
    selectSome: () => {
        if (selecting.value || !rows.value.length) return null
        selection.start()
        selectedIds.value = rows.value.slice(0, 2).map((row) => row.id)

        return () => selection.stop()
    },
})
</script>
