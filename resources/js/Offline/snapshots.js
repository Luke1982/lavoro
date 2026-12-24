import { allOf, get, put, removeWhere } from './db.js'
import { currentLogin } from './login.js'
import { plain } from './records.js'

/**
 * Copies of what the server sent, kept on the phone per login: whole Inertia
 * pages, answers screens fetch themselves, and photo files.
 *
 * Always as the server sent them. What a save made offline changes is laid over
 * a copy each time it is shown (outbox.js), so a copy never holds a change the
 * server has not seen, and a refused save leaves nothing behind.
 */
export function addressOf(url) {
    const parsed = new URL(url, window.location.origin)

    return parsed.pathname + parsed.search
}

async function keep(name, url, fields) {
    const store = currentLogin()
    if (store) await put(name, { store, url: addressOf(url), ...fields, kept_at: Date.now() })
}

async function stored(name, url) {
    const store = currentLogin()

    return store ? (await get(name, [store, addressOf(url)])) ?? null : null
}

export const keepPage = (page) => page?.component && keep('pages', page.url, { page: plain(page) })

/** How long an unchanged answer is not written again; writing it renews `kept_at`, which decides when it is forgotten. */
const REWRITE_AFTER_MS = 60 * 60 * 1000

let last_written = null

/** The planner asks for its week every five seconds: the same answer again is not written again. */
export async function keepResponse(url, data) {
    const text = JSON.stringify([currentLogin(), url, data])
    if (text === last_written?.text && Date.now() - last_written.at < REWRITE_AFTER_MS) return

    await keep('responses', url, { data: plain(data) })
    last_written = { text, at: Date.now() }
}

export const keepFile = (url, blob) => keep('files', url, { blob })

export const storedPage = async (url) => (await stored('pages', url))?.page ?? null
export const storedResponse = async (url) => (await stored('responses', url))?.data ?? null
export const hasFile = async (url) => !!(await stored('files', url))

export async function storedPages() {
    const store = currentLogin()

    return store ? allOf('pages', store) : []
}

/**
 * Forget what is no longer needed: copies older than `max_age_ms` that are not
 * on today's list, and photos no kept page shows any more.
 */
export async function forgetOutdated({ keep: wanted, max_age_ms, photo_urls }) {
    const store = currentLogin()
    if (!store) return

    const wanted_set = new Set(wanted.map(addressOf))
    const cutoff = Date.now() - max_age_ms
    const outdated = (row) => row.kept_at < cutoff && !wanted_set.has(row.url)

    await removeWhere('pages', store, outdated)
    await removeWhere('responses', store, outdated)

    const photo_set = new Set(photo_urls.map(addressOf))
    await removeWhere('files', store, (row) => !photo_set.has(row.url))
}

/** Everything of one login, after logging out. */
export async function forgetEverythingOf(store) {
    if (!store) return

    last_written = null
    for (const name of ['pages', 'responses', 'files', 'outbox']) await removeWhere(name, store)
}
