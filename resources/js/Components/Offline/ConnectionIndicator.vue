<template>
    <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="scale-75 opacity-0"
        leave-active-class="transition duration-150 ease-in" leave-to-class="scale-75 opacity-0">
        <button v-if="state" type="button" class="relative p-2" :class="state.tone" data-tour="offline.cloud"
            @click="outboxPanelOpen = true">
            <span class="sr-only">{{ state.label }}</span>
            <component :is="state.icon" class="size-6" :class="{ 'animate-pulse': sending }" aria-hidden="true" />
            <span v-if="state.count"
                class="absolute top-0.5 right-0 min-w-4 rounded-full px-1 text-[10px] font-bold leading-4 text-center"
                :class="state.badge">{{ state.count }}</span>
        </button>
    </Transition>
</template>

<script setup>
import { computed } from 'vue'
import { CloudAlert, CloudOff, CloudUpload } from '@lucide/vue'
import { outboxPanelOpen, useOffline } from '@/Offline/index.js'

/**
 * Het teken in de balk bovenin dat er iets met de verbinding is: geen internet,
 * wijzigingen die nog verstuurd moeten worden, of wijzigingen die de server
 * weigerde. Zonder een van die drie staat er niets. Tikken opent de lijst.
 */
const { is_online, waiting_count, refused_count, sending } = useOffline()

const state = computed(() => {
    if (refused_count.value > 0) {
        return { icon: CloudAlert, tone: 'text-red-400', badge: 'bg-red-500 text-white', count: refused_count.value, label: 'Geweigerde wijzigingen bekijken' }
    }

    if (!is_online.value) {
        return { icon: CloudOff, tone: 'text-amber-400', badge: 'bg-amber-400 text-amber-950', count: waiting_count.value, label: 'Geen internet' }
    }

    if (waiting_count.value > 0) {
        return { icon: CloudUpload, tone: 'text-sky-300', badge: 'bg-sky-400 text-sky-950', count: waiting_count.value, label: 'Wijzigingen worden verstuurd' }
    }

    return null
})
</script>
