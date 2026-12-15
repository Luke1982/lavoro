<template>
    <DrawerComponent :model-value="outboxPanelOpen" :subtitle="subtitle" @update:model-value="setOpen">
        <template #title>
            <span class="flex items-center gap-1">
                Wijzigingen op dit toestel
                <TourButton tour="offline" plain data-tour="offline.tour" />
            </span>
        </template>

        <div class="p-4 sm:p-6">
            <p v-if="!entries.length" class="text-sm text-gray-500 dark:text-slate-400" data-tour="offline.outbox">
                Alles wat je opsloeg is verstuurd.
            </p>

            <ul v-else v-auto-animate class="flex flex-col gap-3" data-tour="offline.outbox">
                <li v-for="entry in entries" :key="entry.id"
                    class="rounded-lavoro-sm p-3 ring-1"
                    :class="entry.status === 'refused'
                        ? 'bg-red-50 ring-red-200 dark:bg-red-950/40 dark:ring-red-900'
                        : 'bg-white ring-gray-200 dark:bg-slate-800 dark:ring-slate-700'">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900 dark:text-slate-100">{{ entry.label }}</p>
                            <p class="truncate text-xs text-gray-500 dark:text-slate-400">
                                {{ when(entry.created_at) }}<template v-if="entry.page_title"> · {{ entry.page_title }}</template>
                            </p>
                        </div>
                        <BadgeComponent :color="STATUS[entry.status].color" :hasDot="false">
                            {{ STATUS[entry.status].text }}
                        </BadgeComponent>
                    </div>

                    <p v-if="entry.message" class="mt-2 text-sm"
                        :class="entry.status === 'refused' ? 'text-red-700 dark:text-red-300' : 'text-gray-600 dark:text-slate-300'">
                        {{ entry.message }}
                    </p>

                    <div v-if="entry.status === 'refused'" class="mt-3 flex flex-wrap gap-2">
                        <button type="button" :disabled="!is_online"
                            class="rounded-lavoro-sm bg-white px-3 py-1.5 text-sm font-medium text-gray-800 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-50 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-600 cursor-pointer"
                            @click="retry(entry)">
                            Opnieuw versturen
                        </button>
                        <button type="button"
                            class="rounded-lavoro-sm px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-100 dark:text-red-300 dark:hover:bg-red-900/40 cursor-pointer"
                            @click="throwAway(entry)">
                            Weggooien
                        </button>
                        <Link v-if="entry.page_url" :href="entry.page_url" @click="outboxPanelOpen = false"
                            class="rounded-lavoro-sm px-3 py-1.5 text-sm font-medium text-lavoro-blue hover:underline">
                            Naar de pagina
                        </Link>
                    </div>
                </li>
            </ul>
        </div>

        <template v-if="is_online && waiting_count > 0" #footer>
            <button type="button" :disabled="sending"
                class="w-full rounded-lavoro-sm bg-lavoro-blue px-4 py-2.5 text-sm font-semibold text-white hover:brightness-110 disabled:opacity-60 cursor-pointer"
                @click="flush()">
                {{ sending ? 'Bezig met versturen…' : 'Nu versturen' }}
            </button>
        </template>
    </DrawerComponent>
</template>

<script setup>
import { computed, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import dayjs from '@/Utilities/dayjs'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { announceTourPage, leaveTourPage, temporarily, tourOnScreen, tourState, useTour } from '@/Tours/engine'
import { nlDateTime, nlTime } from '@/Utilities/Utilities'
import { outboxPanelOpen, useOffline } from '@/Offline/index.js'

/**
 * Wat er zonder internet werd opgeslagen en nog niet bij de server is, in de
 * volgorde waarin het gebeurde. Wat de server weigerde blijft staan met zijn
 * reden, tot de monteur het opnieuw verstuurt of weggooit.
 */
const { is_online, entries, waiting_count, refused_count, sending, flush, discard, retry } = useOffline()

const STATUS = {
    waiting: { text: 'Wacht', color: 'yellow' },
    sending: { text: 'Wordt verstuurd', color: 'blue' },
    refused: { text: 'Geweigerd', color: 'red' },
}

const subtitle = computed(() => {
    if (refused_count.value > 0) return 'De server weigerde iets. Verstuur het opnieuw als de oorzaak is opgelost, of gooi het weg en doe het opnieuw op de pagina.'
    if (!is_online.value) return 'Geen internet. Dit staat veilig op dit toestel en wordt verstuurd zodra er verbinding is.'

    return waiting_count.value ? 'Er is weer verbinding; dit wordt nu verstuurd.' : ''
})

const when = (moment) => (dayjs(moment).isSame(dayjs(), 'day') ? 'Vandaag ' + nlTime(moment) : nlDateTime(moment))

/**
 * De rondleiding over werken zonder internet start met de knop in deze la, en
 * sluit de la even om het wolkje en de melding erachter te laten zien. Met de la
 * verdwijnt ook de knop, en daarmee het enige dat zegt dat de rondleiding hier
 * mag lopen; zolang hij loopt, zegt de la dat zelf.
 *
 * De lijst met hoofdstukken en de kaartjes liggen over de la heen, erbuiten: een
 * klik daar is een klik op de rondleiding, niet de wens de la te sluiten.
 */
function setOpen(open) {
    if (!open && tourOnScreen()) return

    outboxPanelOpen.value = open
}

useTour('offline', {
    closeOutbox: () => temporarily(outboxPanelOpen, false),
})

watch(() => tourState.run?.tourId === 'offline', (running) => {
    running ? announceTourPage('offline') : leaveTourPage('offline')
})

function throwAway(entry) {
    if (window.confirm('Deze wijziging weggooien? Hij wordt dan nooit verstuurd.')) discard(entry)
}
</script>
