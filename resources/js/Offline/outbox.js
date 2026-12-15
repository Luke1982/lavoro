import { computed, reactive, toRaw } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { allOf, put, remove } from './db.js'
import { currentLogin, currentUser } from './login.js'
import { plain } from './records.js'
import { addressOf } from './snapshots.js'
import { offlineRouteFor, routeByPath, verbOf } from './routes.js'
import { isOnline, markReachable, markUnreachable } from '@/Composables/useNetworkStatus.js'

/**
 * The saves made without internet, waiting on the phone, and the sending of
 * them once the server can be reached.
 *
 * A save is sent to the same address with the same method and the same data as
 * the screen sent it, so the same route, Form Request and controller handle it.
 * Each carries the id it got when it was made (X-Offline-Save) and the moment it
 * was made (X-Offline-Performed-At); ReplaysOfflineSaves on the server uses the
 * first to carry it out once only and the second to date it.
 *
 * They go one at a time and in the order they were made: a remark placed after
 * a keurpunt was filled in arrives after it. A save the server refuses (a field
 * that is no longer valid, a werkbon closed in the meantime) stays in the list
 * with the server's reason, for the mechanic to try again or throw away; the
 * saves after it still go.
 */
const state = reactive({
    store: null,
    entries: [],
    sending: false,
})

const after_sent_listeners = new Set()

/** Records made offline that the server has since given a real id, by their temporary one. */
const real_ids = new Map()

let loading = null

export const outbox = {
    entries: computed(() => state.entries),
    waiting: computed(() => state.entries.filter((entry) => entry.status !== 'refused')),
    refused: computed(() => state.entries.filter((entry) => entry.status === 'refused')),
    sending: computed(() => state.sending),
}

export function onSent(listener) {
    after_sent_listeners.add(listener)

    return () => after_sent_listeners.delete(listener)
}

/** Reads the list of this login from the phone; again when someone else logs in. */
export function loadOutbox() {
    const store = currentLogin()

    if (store !== state.store || !loading) {
        state.store = store
        loading = (store ? allOf('outbox', store) : Promise.resolve([])).then((entries) => {
            if (state.store === store) state.entries = entries.sort((a, b) => a.created_at.localeCompare(b.created_at))
        })
    }

    return loading
}

/** What the screen sent: FormData as its pairs, files included; anything else as JSON, which axios may already have turned into text. */
function serialize(data) {
    if (data instanceof FormData) return { type: 'form', value: [...data.entries()] }
    if (typeof data !== 'string') return { type: 'json', value: plain(data ?? {}) }

    try {
        return { type: 'json', value: JSON.parse(data) }
    } catch {
        return { type: 'json', value: {} }
    }
}

function dataOf(entry) {
    return entry.body.type === 'form' ? Object.fromEntries(entry.body.value) : entry.body.value
}

const file_urls = new WeakMap()

/** A photo that waits, shown from the file on the phone itself. */
function fileUrl(file) {
    if (!(file instanceof Blob)) return null
    if (!file_urls.has(file)) file_urls.set(file, URL.createObjectURL(file))

    return file_urls.get(file)
}

/**
 * What a route's page, response and answer functions get to read: plain
 * objects, never Vue's reactive copies. What they put into a page ends up in
 * the browser's history, which cannot store those.
 */
function readable(entry) {
    const raw = toRaw(entry)

    return { ...raw, data: dataOf(raw), fileUrl }
}

/**
 * Keeps a save on the phone. Returns null when this save is not one that may
 * wait (routes.js), and the entry otherwise.
 *
 * Throwing away something made offline whose save still waits removes that
 * save, and sends nothing. One that was sent already has a real id by now, and
 * the removal goes to that. Changing something made offline whose save still
 * waits changes that save instead, so it is made as it was changed: the server
 * would not know the temporary id a second save names.
 *
 * A route's `about(params)` is asked once, here, for what the screen needs to
 * show the save while it waits and the save itself does not carry (the name of
 * a material that is booked by its id).
 */
export async function enqueue({ method, url, data, save_id }) {
    await loadOutbox()

    const verb = verbOf(method)
    const match = offlineRouteFor(verb, url)
    if (!match || !state.store) return null

    const target = String(match.params.id ?? '')
    const maker = verb === 'delete' && state.entries.find((entry) => entry.temp_id === target && entry.status !== 'sending')
    if (maker) {
        await discard(maker)

        return { ...match, temp_id: target, data: {}, cancelled: true }
    }

    const made_here = (verb === 'put' || verb === 'patch')
        && state.entries.find((entry) => entry.temp_id === target && entry.status === 'waiting' && entry.body.type === 'json')
    const change = serialize(data)
    if (made_here && change.type === 'json') {
        made_here.body = { type: 'json', value: { ...made_here.body.value, ...change.value } }
        await put('outbox', toRaw(made_here))

        return made_here
    }

    const id = save_id ?? crypto.randomUUID()
    const page = usePage()
    const entry = {
        id,
        store: state.store,
        method: verb,
        url: addressOf(withRealIds(url)),
        path: match.route.path,
        params: realParams(match.params),
        label: match.route.label,
        body: change,
        about: await aboutSave(match),
        user: currentUser(),
        page_title: page?.props?.title ?? null,
        page_url: page?.url ?? null,
        created_at: new Date().toISOString(),
        temp_id: 'offline-' + id,
        status: 'waiting',
        attempts: 0,
        message: null,
    }

    await put('outbox', entry)
    state.entries.push(entry)

    return entry
}

async function aboutSave(match) {
    try {
        return plain((await match.route.about?.(match.params)) ?? null)
    } catch {
        return null
    }
}

function routeOf(entry) {
    return routeByPath(entry.method, entry.path)
}

/** This page with every waiting save laid over it, as the server will show it once they arrive. */
export function overlayPage(page) {
    const props = plain(page.props)
    for (const entry of outbox.waiting.value) routeOf(entry)?.page?.(props, readable(entry))

    return { ...page, props }
}

/**
 * The same for an answer a screen fetched itself: the route's `response`, or
 * else its `page`, which finds the records in an answer as it does on a page.
 */
export function overlayResponse(url, data) {
    const waiting = outbox.waiting.value
    if (!waiting.length || data === null) return data

    const copy = plain(data)
    const path = new URL(url, window.location.origin).pathname
    for (const entry of waiting) {
        const route = routeOf(entry)
        if (route?.response) route.response(path, copy, readable(entry))
        else route?.page?.(copy, readable(entry))
    }

    return copy
}

export function answerFor(entry) {
    return routeOf(entry)?.answer?.(readable(entry)) ?? {}
}

/**
 * Throws a save away, and with it every save about what it made: without it
 * those can never be carried out.
 */
export async function discard(entry) {
    for (const dependent of state.entries.filter((candidate) => dependsOn(candidate, entry))) await discard(dependent)

    await drop(entry)
}

async function drop(entry) {
    state.entries = state.entries.filter((candidate) => candidate.id !== entry.id)
    await remove('outbox', entry.id)
}

/** Whether this save names something another save in the list makes. */
const dependsOn = (entry, maker) => entry.id !== maker.id && entry.url.includes(maker.temp_id)

/**
 * Whether a save to this address has to wait in the list even with internet:
 * it names something made offline whose save is still in the list, so the
 * server does not know it yet.
 */
export function namesSomethingWaiting(url) {
    return state.entries.some((entry) => String(url).includes(entry.temp_id))
}

/**
 * The first save that may go now, in the order they were made: waiting, and
 * not about something whose own save is still in the list. Looked up again
 * after every save, so one made while the list is being sent goes too, and one
 * about something made offline goes once that has its real id.
 */
function nextToSend() {
    return state.entries.find((entry) => entry.status === 'waiting'
        && !state.entries.some((maker) => dependsOn(entry, maker)))
}

export async function retry(entry) {
    const stored = state.entries.find((candidate) => candidate.id === entry.id)
    if (!stored) return

    Object.assign(stored, { status: 'waiting', attempts: 0, message: null })
    await put('outbox', toRaw(stored))

    return flush()
}

function cookie(name) {
    const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))

    return match ? decodeURIComponent(match[1]) : null
}

async function answerOf(response) {
    try {
        return await response.json()
    } catch {
        return null
    }
}

const REFUSAL_TEXTS = {
    403: 'Je mag dit niet (meer) doen.',
    404: 'Wat hier gewijzigd werd bestaat niet meer.',
    413: 'Dit is te groot om te versturen.',
}

/**
 * One save to the server. 'done': it arrived, or had arrived before. 'later':
 * no connection, not logged in, or the server is still busy with an earlier
 * attempt. 'refused': the server said no, with its reason in entry.message.
 */
async function send(entry, after_new_token = false) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-Offline-Save': entry.id,
        'X-Offline-Performed-At': entry.created_at,
    }

    const token = cookie('XSRF-TOKEN')
    if (token) headers['X-XSRF-TOKEN'] = token

    let body
    if (entry.method !== 'get' && entry.method !== 'delete') {
        if (entry.body.type === 'form') {
            body = new FormData()
            for (const [key, value] of entry.body.value) body.append(key, value)
        } else {
            headers['Content-Type'] = 'application/json'
            body = JSON.stringify(entry.body.value)
        }
    }

    let response
    try {
        response = await fetch(entry.url, {
            method: entry.method.toUpperCase(),
            headers,
            body,
            credentials: 'same-origin',
            redirect: 'manual',
        })
    } catch {
        markUnreachable()

        return 'later'
    }

    markReachable()

    if (response.type === 'opaqueredirect' || response.ok) {
        entry.answer = await answerOf(response)

        return 'done'
    }

    if (response.status === 419 && !after_new_token) {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' }).catch(() => null)

        return send(entry, true)
    }

    if (response.status === 401 || response.status === 419) {
        entry.message = 'Log opnieuw in; daarna wordt dit verstuurd.'

        return 'later'
    }

    if (response.status === 409 || response.status === 429) return 'later'

    const answer = await answerOf(response)

    if (response.status >= 500) {
        entry.attempts++
        entry.message = 'De server kon dit niet verwerken (fout ' + response.status + ').'

        return entry.attempts >= 3 ? 'refused' : 'later'
    }

    entry.message = REFUSAL_TEXTS[response.status]
        ?? Object.values(answer?.errors ?? {}).flat()[0]
        ?? answer?.message
        ?? 'De server weigerde dit (' + response.status + ').'
    entry.errors = answer?.errors ?? null

    return 'refused'
}

/** The address with every temporary id the server has given a real one since replaced by that. */
export function withRealIds(url) {
    let address = String(url)
    for (const [temp_id, real_id] of real_ids) address = address.replaceAll(temp_id, real_id)

    return address
}

const realParams = (params) => Object.fromEntries(Object.entries(params).map(([name, value]) => [name, real_ids.get(value) ?? value]))

/** Something made offline got its real id: saves about it, waiting or still to come, use that one. */
async function replaceTemporaryId(temp_id, real_id) {
    real_ids.set(temp_id, String(real_id))

    for (const entry of state.entries.filter((candidate) => candidate.url.includes(temp_id))) {
        entry.url = withRealIds(entry.url)
        entry.params = realParams(entry.params)
        await put('outbox', toRaw(entry))
    }
}

/** Sends every waiting save of this login, in order, while the server answers. */
export async function flush() {
    await loadOutbox()
    if (state.sending || !isOnline()) return

    state.sending = true
    let sent = 0

    try {
        for (let entry = nextToSend(); entry; entry = nextToSend()) {
            entry.status = 'sending'
            const result = await send(entry).catch(() => 'later')

            if (result === 'done') {
                if (entry.answer?.id) await replaceTemporaryId(entry.temp_id, entry.answer.id)
                await drop(entry)
                sent++
                continue
            }

            entry.status = result === 'refused' ? 'refused' : 'waiting'
            await put('outbox', toRaw(entry))

            if (result === 'later') break
        }
    } finally {
        state.sending = false
    }

    if (sent) after_sent_listeners.forEach((listener) => listener(sent))
}

/** After this login's rows left the phone (forgetEverythingOf): its list is empty too. */
export function forgetOutboxOf(store) {
    if (state.store === store) state.entries = []
}
