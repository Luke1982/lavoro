import axios from 'axios'
import { router, usePage } from '@inertiajs/vue3'
import { isOnline, markReachable, markUnreachable } from '@/Composables/useNetworkStatus.js'
import { answerFor, enqueue, flush, namesSomethingWaiting, outbox, overlayPage, overlayResponse, withRealIds } from './outbox.js'
import { isKeptPage, isKeptResponse, offlineRouteFor, pathOf, verbOf } from './routes.js'
import { addressOf, keepPage, keepResponse, storedPage, storedResponse } from './snapshots.js'
import { keepsCopies } from './login.js'
import { showError } from '@/Utilities/notification.js'

/**
 * Where a screen's request is decided: to the server as always, or, without
 * internet, into the outbox, or a page or answer from the phone itself.
 *
 * Screens do not know about any of this. Inertia sends its visits through the
 * same axios as the screens' own calls, so two axios interceptors cover forms,
 * router calls and axios alike. Without internet a visit gets an answer as the
 * server would have given it: the stored page for a GET, and for a save the page
 * it was made on with the save laid over it. Inertia then does what it always
 * does after a save -- onSuccess runs, a form resets, a drawer closes.
 *
 * With internet nothing changes, except that a save that may wait carries an id
 * from its first attempt on (X-Offline-Save): if the connection drops while it
 * is under way it is kept, and sending it again cannot carry it out twice. And
 * a save about something made offline whose own save is still in the outbox
 * goes into the outbox too, behind it: the server does not know that thing yet,
 * and the outbox gives the save its real id once it does. Until the page is
 * loaded again a screen may still show the temporary id of something that has
 * arrived: a save naming it goes to the real id.
 */
const SAVE_HEADER = 'X-Offline-Save'

const NEEDS_INTERNET = 'Hiervoor is internet nodig. Wat je op een werkbon, keuring of storing invult wordt wel bewaard.'
const NOT_ON_PHONE = 'Deze pagina staat niet op dit toestel. Zonder internet zijn alleen de planner, de werkbonnen van vandaag en wat je eerder opende te openen.'

function isNetworkError(error) {
    return !!error && !error.response && !axios.isCancel(error) && !!error.config
}

function networkError(config, message = 'Geen verbinding') {
    return new axios.AxiosError(message, axios.AxiosError.ERR_NETWORK, config)
}

/** Inertia's own visits carry X-Inertia; the rest are the screens' axios calls. */
const isInertiaVisit = (config) => !!config.headers.get('X-Inertia')

const isPrefetch = (config) => config.headers.get('Purpose') === 'prefetch'

/** The page on screen right now, as Inertia holds it. */
export function currentPage() {
    const page = usePage()

    return { component: page.component, url: page.url, version: page.version, props: page.props }
}

function answer(config, data, status = 200, headers = {}) {
    return { data, status, statusText: 'Offline', headers, config, request: {}, offline: true }
}

/** A page for Inertia as if the server sent it; `offline` keeps it from being stored as the server's. */
function inertiaAnswer(config, page) {
    return answer(config, { ...page, version: usePage().version, offline: true }, 200, { 'x-inertia': 'true' })
}

async function storedInertiaAnswer(config) {
    const stored = await storedPage(config.url)
    if (!stored) throw networkError(config)

    return inertiaAnswer(config, overlayPage(stored))
}

/** Puts the save this request makes in the outbox, under the id it already carries. */
async function enqueueRequest(config) {
    const entry = await enqueue({
        method: verbOf(config.method),
        url: config.url,
        data: config.data,
        save_id: config.headers.get(SAVE_HEADER),
    })
    if (!entry) throw networkError(config, NEEDS_INTERNET)
    if (isOnline()) flush()

    return entry
}

/**
 * A save kept on the phone. The server would have sent the browser back to the
 * page the save was made on; this answers with that page, as the server will
 * show it once the save has arrived.
 */
async function keptInertiaAnswer(config) {
    await enqueueRequest(config)

    const here = addressOf(window.location.href)
    const base = (await storedPage(here)) ?? currentPage()

    return inertiaAnswer(config, overlayPage({ ...base, url: here }))
}

/** The page on screen, with every waiting save laid over it, where that changes anything. */
function showWaitingSaves(page) {
    const overlaid = overlayPage(page)
    if (JSON.stringify(overlaid.props) === JSON.stringify(page.props)) return

    router.replace({ props: overlaid.props, preserveState: true, preserveScroll: true })
}

async function storedAnswer(config) {
    const data = await storedResponse(config.url)
    if (data === null) throw networkError(config)

    return answer(config, overlayResponse(config.url, data))
}

async function keptAnswer(config) {
    const entry = await enqueueRequest(config)
    if (entry.cancelled) return answer(config, {}, 202)

    showWaitingSaves(currentPage())

    return answer(config, answerFor(entry), 202)
}

/** Which answer a request gets from the phone, or null when it has to go to the server. */
function fromPhone(config) {
    const method = verbOf(config.method)

    if (isInertiaVisit(config)) {
        if (method === 'get') return () => storedInertiaAnswer(config)
        if (offlineRouteFor(method, config.url)) return () => keptInertiaAnswer(config)

        return () => Promise.reject(networkError(config, NEEDS_INTERNET))
    }

    if (method === 'get') {
        if (pathOf(config.url) === '/sanctum/csrf-cookie') return async () => answer(config, null, 204)
        if (isKeptResponse(config.url)) return () => storedAnswer(config)

        return null
    }

    return offlineRouteFor(method, config.url) ? () => keptAnswer(config) : null
}

function onAxiosRequest(config) {
    const method = verbOf(config.method)

    const may_wait = method !== 'get' && !!offlineRouteFor(method, config.url)
    if (may_wait) {
        config.url = withRealIds(config.url)
        config.headers.set(SAVE_HEADER, crypto.randomUUID())
    }

    if (!isOnline() || (may_wait && namesSomethingWaiting(config.url))) {
        const from_phone = fromPhone(config)
        if (from_phone) config.adapter = from_phone
    }

    return config
}

function onAxiosResponse(response) {
    if (response.offline) return response

    markReachable()

    const config = response.config
    if (!isInertiaVisit(config) && verbOf(config.method) === 'get' && isKeptResponse(config.url) && keepsCopies()) {
        keepResponse(config.url, response.data)
    }

    return response
}

/** The connection dropped while the request was under way: from here on the phone answers. */
function onAxiosError(error) {
    if (!isNetworkError(error)) {
        if (error?.response) markReachable()

        return Promise.reject(error)
    }

    markUnreachable()

    const from_phone = fromPhone(error.config)

    return from_phone ? from_phone() : Promise.reject(error)
}

/**
 * A visit the phone could not answer either: a page that is not stored, or a
 * save that needs internet. Inertia would show the network error; a line at the
 * bottom says what it means instead. A reload of the page already on screen
 * fails quietly: it is still there.
 */
function onException(event) {
    const error = event.detail.exception
    if (!isNetworkError(error)) return

    const config = error.config
    if (isPrefetch(config)) return false

    if (verbOf(config.method) !== 'get') {
        showError(NEEDS_INTERNET)
    } else if (addressOf(config.url) !== addressOf(window.location.href)) {
        showError(NOT_ON_PHONE)
    }

    return false
}

/**
 * Every page that comes from the server and may be needed without internet is
 * kept, so whatever the mechanic opened today also opens in the basement. A page
 * that arrives while saves still wait is shown with them laid over it: the
 * server has not seen them yet, the mechanic has.
 *
 * Inertia's `success` and not `navigate`: navigate is not fired when a save
 * sends the browser back to the page it was on, and that page is new as well.
 */
export function receivedPage(page) {
    if (page.offline) return

    if (isKeptPage(page.url) && page.props?.offlineStore && keepsCopies()) keepPage(page)

    if (outbox.waiting.value.length) showWaitingSaves(page)
}

let installed = false

export function installInterceptors() {
    if (installed) return
    installed = true

    router.on('exception', onException)
    router.on('success', (event) => receivedPage(event.detail.page))

    axios.interceptors.request.use(onAxiosRequest)
    axios.interceptors.response.use(onAxiosResponse, onAxiosError)
}
