import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { isOnline, onBackOnline, useNetworkStatus } from '@/Composables/useNetworkStatus.js'
import { available } from './db.js'
import { downloadDay } from './day.js'
import { forgetMaterialsOf, syncMaterials } from './materials.js'
import { forgetProductsOf, syncProducts } from './products.js'
import { currentPage, installInterceptors, receivedPage } from './interceptors.js'
import { currentLogin, forgetLogin, loadLastLogin } from './login.js'
import { discard, flush, forgetOutboxOf, loadOutbox, onSent, outbox, retry } from './outbox.js'
import { forgetEverythingOf } from './snapshots.js'

/**
 * Working without internet, as one layer under the screens.
 *
 * - routes.js: which saves may wait, and what each changes on the screen
 * - interceptors.js: whether a request goes to the server, the outbox or the phone
 * - outbox.js: the waiting saves and the sending of them
 * - snapshots.js: pages, answers and photos as the server sent them
 * - day.js: today's werkbonnen, downloaded in advance
 * - weeks.js: the planner's weeks, and which to show when one is not on the phone
 * - codes.js, with materials.js and products.js: the lists for finding a scanned code
 *
 * A screen that has to work without internet gets an entry in routes.js for
 * each of its saves, and its address in KEPT_PAGES. The screen itself does not
 * change.
 */
const RETRY_EVERY_MS = 60 * 1000

/** Whether the list of waiting saves is open; the icon in the header and the banner both open it. */
export const outboxPanelOpen = ref(false)

let started = false

/** Before the Inertia app starts: the address the app was opened on, before Inertia replaces it. */
export const startAddress = typeof window === 'undefined' ? '/' : window.location.pathname + window.location.search

export function startOffline() {
    if (started || !available()) return
    started = true

    installInterceptors()

    onBackOnline(async () => {
        await flush()
        downloadDay({ force: true })
        syncMaterials({ force: true })
        syncProducts({ force: true })
    })

    onSent(() => {
        if (isOnline()) router.reload({ preserveScroll: true, preserveState: true })
        downloadDay({ force: true })
    })

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible' || !isOnline()) return
        flush()
        downloadDay()
        syncMaterials()
        syncProducts()
    })

    setInterval(() => {
        if (isOnline() && outbox.waiting.value.length) flush()
    }, RETRY_EVERY_MS)
}

/** Once the first page is on screen and its props can be read. */
export async function afterFirstPage() {
    if (!started) return

    await useNetworkStatus().init()
    await loadLastLogin()
    currentLogin()
    await loadOutbox()

    if (usePage().component !== 'Offline/ShellPage') receivedPage(currentPage())

    if (isOnline()) {
        await flush()
        downloadDay()
        syncMaterials()
        syncProducts()
    }
}

/**
 * Before logging out. Saves that still wait would be lost with the login, so
 * that is asked first; then this login's copies leave the phone.
 */
export async function prepareLogout() {
    if (!started) return true

    const store = currentLogin()
    const unsent = outbox.entries.value.length

    if (unsent > 0) {
        const words = unsent === 1 ? 'staat 1 wijziging die nog niet verstuurd is' : 'staan ' + unsent + ' wijzigingen die nog niet verstuurd zijn'
        if (!window.confirm('Op dit toestel ' + words + '. Als je nu uitlogt, gaan die verloren. Toch uitloggen?')) {
            return false
        }
    }

    try {
        await forgetEverythingOf(store)
        await forgetMaterialsOf(store)
        await forgetProductsOf(store)
        forgetOutboxOf(store)
        await forgetLogin()
    } catch (error) {
        console.error('Opruimen van de offline opslag mislukt', error)
    }

    return true
}

export function useOffline() {
    const { is_online } = useNetworkStatus()

    return {
        is_online,
        entries: outbox.entries,
        waiting_count: computed(() => outbox.waiting.value.length),
        refused_count: computed(() => outbox.refused.value.length),
        sending: outbox.sending,
        flush,
        discard,
        retry,
    }
}
