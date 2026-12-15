import { readFileSync, writeFileSync } from 'node:fs'
import process from 'node:process'
import { describe, it, vi } from 'vitest'

/**
 * The phone's half of OfflineMatchesServerTest, and only run by it: that test
 * makes every save on the server, hands this file the pages and answers from
 * before each save, and compares what comes back with the server's own pages
 * and answers after it.
 *
 * Each save goes the way it goes on the phone without internet: into the outbox
 * (enqueue), and laid over the stored copies (overlayPage, overlayResponse).
 * Only the phone's storage, which login's corner of it, and the network are
 * stand-ins; the page on screen is the werkbon from before the save.
 */

const IN = process.env.OFFLINE_REPLAY_IN
const OUT = process.env.OFFLINE_REPLAY_OUT

const rows = vi.hoisted(() => new Map())
const screen = vi.hoisted(() => ({ props: {}, url: '/' }))

vi.mock('../db.js', () => ({
    allOf: async (name, store) => [...rows.values()].filter((row) => row.store === store),
    put: async (name, row) => { rows.set(row.id, structuredClone(row)) },
    remove: async (name, id) => { rows.delete(id) },
    get: async () => null,
    available: () => true,
}))

vi.mock('../login.js', async (original) => ({
    ...(await original()),
    currentLogin: () => 'store-replay',
}))

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => screen,
}))

vi.mock('@/Composables/useNetworkStatus.js', () => ({
    isOnline: () => false,
    markReachable: () => {},
    markUnreachable: () => {},
}))

/** What the screen sent: a plain object, or a form with the named fields as files. */
function sentBy(save) {
    if (!save.files.length) return save.data

    const form = new FormData()
    for (const [key, value] of Object.entries(save.data)) form.append(key, value)
    for (const key of save.files) form.append(key, new File(['photo'], 'photo.jpg', { type: 'image/jpeg' }))

    return form
}

async function replay(save) {
    rows.clear()
    vi.resetModules()
    vi.setSystemTime(new Date(save.now))
    Object.assign(screen, { props: save.pages[0].content, url: save.pages[0].url })

    const outbox = await import('../outbox.js')
    const { routeByPath } = await import('../routes.js')
    const entry = await outbox.enqueue({ method: save.method, url: save.url, data: sentBy(save) })

    return {
        key: save.key,
        kept: !!entry,
        route: entry ? entry.method + ' ' + entry.path : null,
        answered: entry && routeByPath(entry.method, entry.path)?.answer ? outbox.answerFor(entry) : null,
        pages: save.pages.map((page) => outbox.overlayPage({ url: page.url, props: page.content }).props),
        answers: save.answers.map((answer) => outbox.overlayResponse(answer.url, answer.content)),
    }
}

describe.skipIf(!IN)('the phone lays each save over the copies it was made on', () => {
    it('for every save OfflineMatchesServerTest made', async () => {
        vi.useFakeTimers({ toFake: ['Date'] })
        URL.createObjectURL = () => 'blob:replay'

        const results = []
        for (const save of JSON.parse(readFileSync(IN, 'utf8'))) results.push(await replay(save))

        const { KEPT_PAGES, KEPT_RESPONSES, OFFLINE_ROUTES } = await import('../routes.js')
        writeFileSync(OUT, JSON.stringify({
            kept: { pages: KEPT_PAGES, answers: KEPT_RESPONSES },
            routes: OFFLINE_ROUTES.map((route) => route.method + ' ' + route.path),
            results,
        }))
    })
})
