<template>
    <!--
        De meldingen boven de pagina zolang er geen internet is, en zolang de
        server iets weigerde dat zonder internet was opgeslagen. De eerste mag
        weg (het wolkje in de kopbalk blijft); de tweede vraagt iets van de
        monteur en blijft staan tot de lijst leeg is. Om beide samen nog een
        Transition, zodat er niets staat als er niets te melden is: de rij
        meldingen in de layout verbergt zich als hij leeg is.
    -->
    <Transition v-bind="MOTION">
        <TransitionGroup v-if="showOffline || refused_count" tag="div" v-bind="MOTION">
            <PageNotice v-if="showOffline" key="offline" tone="warning" :icon="CloudOff" title="Geen internet"
                data-tour="offline.notice" :text="offlineText" :action-label="waiting_count ? 'Bekijken' : null" dismissible
                @action="outboxPanelOpen = true" @dismiss="dismissed = true" />
            <PageNotice v-if="refused_count" key="refused" tone="danger" :icon="CloudAlert"
                :title="'De server weigerde ' + changes(refused_count)"
                text="Kijk waarom, en verstuur opnieuw of gooi weg."
                action-label="Bekijken" @action="outboxPanelOpen = true" />
        </TransitionGroup>
    </Transition>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { CloudAlert, CloudOff } from '@lucide/vue';
import PageNotice from '@/Components/UI/PageNotice.vue';
import { outboxPanelOpen, useOffline } from '@/Offline/index.js';

const MOTION = {
    enterActiveClass: 'transition duration-300 ease-out',
    enterFromClass: '-translate-y-2 opacity-0',
    leaveActiveClass: 'transition duration-200 ease-in',
    leaveToClass: '-translate-y-2 opacity-0',
};

const { is_online, waiting_count, refused_count } = useOffline();

const dismissed = ref(false);

watch(is_online, (online) => {
    if (online) dismissed.value = false;
});

const showOffline = computed(() => !is_online.value && !dismissed.value);

const changes = (count) => (count === 1 ? '1 wijziging' : count + ' wijzigingen');

const offlineText = computed(() => {
    if (!waiting_count.value) return 'Wat je invult wacht op dit toestel.';

    return (waiting_count.value === 1 ? '1 wijziging wacht' : waiting_count.value + ' wijzigingen wachten') + ' op dit toestel.';
});
</script>
