<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { LoaderCircle } from '@lucide/vue'
import GoogleConnectDialog from '@/Components/GoogleConnectDialog.vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'

const props = defineProps({
    /** Google sent the person back with a code that still has to become the link. */
    returnedFromGoogle: { type: Boolean, default: false },
})

const FINISHING_LABEL = 'De laatste puntjes op de i, moment…'

const page = usePage()
const section = useTemplateRef('section')
const status = ref(null)
const polling = ref(null)
const explaining = ref(false)
const finishing = ref(props.returnedFromGoogle)
const confirmingDisconnect = ref(false)
const disconnecting = ref(false)
let disconnectTimer = null

const integration = computed(() => page.props.auth.user?.google_integration ?? null)
const connected = computed(() => !!integration.value)
const disabled = computed(() => !!integration.value?.disabled_at)

async function fetchStatus() {
    try {
        const { data } = await axios.get('/api/google/integration/status')
        status.value = data
        if (data.connected && data.backfill_total && data.backfill_done < data.backfill_total) {
            return
        }
        if (polling.value) {
            clearInterval(polling.value)
            polling.value = null
        }
    } catch {
        status.value = null
    }
}

function startPolling() {
    fetchStatus()
    if (polling.value) return
    polling.value = setInterval(fetchStatus, 4000)
}

/**
 * Back from Google, the link itself still has to be made: the token, the
 * account and the Lavoro calendar take a few seconds the page should not hide.
 */
function finish() {
    section.value.scrollIntoView({ behavior: 'smooth', block: 'center' })
    router.post('/google/oauth/finish', {}, {
        preserveScroll: true,
        onFinish: () => {
            finishing.value = false
            if (connected.value) startPolling()
        },
    })
}

/**
 * Unlinking runs in the background, so the page keeps asking until the link
 * is really gone and then shows the section without it.
 */
function disconnect() {
    confirmingDisconnect.value = false
    disconnecting.value = true
    router.delete('/google/integration', {
        preserveScroll: true,
        onSuccess: waitUntilDisconnected,
        onError: () => { disconnecting.value = false },
    })
}

async function waitUntilDisconnected() {
    try {
        const { data } = await axios.get('/api/google/integration/status')
        if (!data.connected) {
            router.reload({ only: ['auth'], onFinish: () => { disconnecting.value = false } })
            return
        }
    } catch {
        disconnecting.value = false
        return
    }
    disconnectTimer = setTimeout(waitUntilDisconnected, 1500)
}

onMounted(() => {
    if (finishing.value) {
        finish()
    } else if (connected.value) {
        startPolling()
    }
})

onBeforeUnmount(() => {
    clearTimeout(disconnectTimer)
    if (polling.value) {
        clearInterval(polling.value)
        polling.value = null
    }
})
</script>

<template>
    <section ref="section" class="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-800 shadow-sm">
        <div class="px-6 py-5 border-b border-gray-200 dark:border-slate-800">
            <h2 class="text-sm font-medium text-gray-900 dark:text-slate-100">Google Agenda</h2>
            <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">
                Koppel je Google-account om je afspraken te synchroniseren met Google Agenda.
            </p>
        </div>
        <div class="p-6 space-y-4">
            <div v-if="!connected">
                <p class="text-sm text-gray-700 dark:text-slate-300">
                    {{ finishing ? 'Google is akkoord, de koppeling wordt gemaakt.' : 'Nog geen Google Agenda gekoppeld.' }}
                </p>
                <button type="button" :disabled="finishing"
                    class="mt-3 inline-flex items-center gap-2 rounded-md bg-lavoro-blue px-4 py-2 text-sm font-medium text-white shadow hover:opacity-90 disabled:cursor-wait disabled:opacity-80"
                    @click="explaining = true">
                    <LoaderCircle v-if="finishing" class="size-4 animate-spin" aria-hidden="true" />
                    {{ finishing ? FINISHING_LABEL : 'Google Agenda koppelen' }}
                </button>
            </div>

            <div v-else class="space-y-3">
                <div v-if="disabled"
                    class="rounded-md border border-amber-300 bg-amber-50 dark:bg-amber-950 dark:border-amber-800 px-3 py-2 text-xs text-amber-900 dark:text-amber-200">
                    Synchronisatie gepauzeerd — koppel opnieuw om verder te gaan.
                    <button type="button" :disabled="finishing" class="ml-2 underline disabled:no-underline"
                        @click="explaining = true">{{ finishing ? FINISHING_LABEL : 'Opnieuw koppelen' }}</button>
                </div>

                <p class="text-sm text-gray-700 dark:text-slate-300">
                    Gekoppeld als <strong class="font-medium text-gray-900 dark:text-slate-100">{{ integration.email }}</strong>
                </p>

                <div v-if="status && status.backfill_total && status.backfill_done < status.backfill_total"
                    class="text-xs text-gray-500 dark:text-slate-400">
                    Backfill bezig: {{ status.backfill_done }} / {{ status.backfill_total }} afspraken
                </div>

                <button type="button" :disabled="disconnecting || finishing"
                    class="inline-flex items-center gap-2 rounded-md border border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-slate-200 shadow-sm hover:bg-gray-50 dark:hover:bg-slate-700 disabled:cursor-wait disabled:opacity-70"
                    @click="confirmingDisconnect = true">
                    <LoaderCircle v-if="disconnecting" class="size-3.5 animate-spin" aria-hidden="true" />
                    {{ disconnecting ? 'Bezig met ontkoppelen…' : 'Koppeling opheffen' }}
                </button>
            </div>
        </div>
        <GoogleConnectDialog v-model:open="explaining" />
        <ModalDialog v-model:open="confirmingDisconnect" title="Google Agenda ontkoppelen?">
            <p class="text-sm text-gray-700 dark:text-slate-300">
                De agenda's die Lavoro in je Google Agenda maakte verdwijnen, met de afspraken erin. In Lavoro
                blijven al je afspraken gewoon staan.
            </p>
            <template #footer>
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button"
                        class="inline-flex justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                        @click="confirmingDisconnect = false">
                        Annuleren
                    </button>
                    <button type="button"
                        class="inline-flex justify-center rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white shadow hover:bg-red-500"
                        @click="disconnect">
                        Ontkoppelen
                    </button>
                </div>
            </template>
        </ModalDialog>
    </section>
</template>
