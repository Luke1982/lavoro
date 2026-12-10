<template>
    <div class="min-h-dvh bg-sidebar-bg px-5 py-10 text-white">
        <div class="mx-auto flex max-w-md flex-col gap-6">
            <img src="/img/logo-neg.svg" class="h-9 self-start" alt="Lavoro">

            <div v-if="state === 'looking'" class="text-sm text-sidebar-muted">Even kijken wat er op dit toestel staat…</div>

            <template v-else>
                <PageNotice tone="warning" :icon="CloudOff" title="Geen internet"
                    text="De werkbonnen op dit toestel kun je openen. Wat je invult wacht hier tot er verbinding is."
                    action-label="Opnieuw proberen" @action="tryAgain" />

                <div v-if="orders.length" class="flex flex-col gap-2">
                    <h1 class="text-sm font-semibold uppercase tracking-wide text-sidebar-muted">Op dit toestel</h1>
                    <button v-for="order in orders" :key="order.url" type="button"
                        class="flex items-center justify-between gap-3 rounded-lavoro-sm bg-white/10 px-4 py-3 text-left hover:bg-white/15 cursor-pointer"
                        @click="open(order.url)">
                        <span class="min-w-0">
                            <span class="block truncate font-semibold">{{ order.title }}</span>
                            <span class="block truncate text-sm text-sidebar-muted">{{ order.subtitle }}</span>
                        </span>
                        <ChevronRight class="size-5 shrink-0 text-sidebar-muted" />
                    </button>
                </div>

                <p v-else class="text-sm text-sidebar-muted">
                    Er staan geen werkbonnen op dit toestel. Ze worden opgehaald zodra je met internet inlogt.
                </p>
            </template>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { ChevronRight, CloudOff } from '@lucide/vue'
import PageNotice from '@/Components/UI/PageNotice.vue'
import { startAddress } from '@/Offline/index.js'
import { loadLastLogin } from '@/Offline/login.js'
import { loadOutbox, overlayPage } from '@/Offline/outbox.js'
import { storedPage, storedPages } from '@/Offline/snapshots.js'

/**
 * Wat de app laat zien als hij zonder internet opstart. De service worker
 * bewaart deze pagina (zonder iemands gegevens) en geeft hem in plaats van de
 * pagina die niet te halen was. Staat die pagina op het toestel, dan komt hij
 * meteen; anders de werkbonnen die er wel staan.
 */
defineOptions({ layout: (h, page) => page })

const SHELL = '/offline-shell'
const wanted_address = startAddress === SHELL ? null : startAddress

const state = ref('looking')
const orders = ref([])

function show(page) {
    const overlaid = overlayPage(page)

    router.replace({ component: overlaid.component, url: overlaid.url, props: overlaid.props })
}

function open(url) {
    storedPage(url).then((page) => page && show(page))
}

function tryAgain() {
    window.location.href = wanted_address ?? '/'
}

onMounted(async () => {
    await loadLastLogin()
    await loadOutbox()

    const wanted = wanted_address && await storedPage(wanted_address)
    if (wanted) {
        show(wanted)
        return
    }

    orders.value = (await storedPages())
        .filter((row) => row.page.component === 'ServiceOrders/ShowPage')
        .map((row) => {
            const order = row.page.props.serviceOrder ?? {}

            return {
                url: row.url,
                title: order.customer?.name ?? 'Werkbon ' + order.id,
                subtitle: [order.execution_location ?? order.linked_location?.address, 'werkbon ' + order.id].filter(Boolean).join(' · '),
            }
        })

    state.value = 'ready'
})
</script>
