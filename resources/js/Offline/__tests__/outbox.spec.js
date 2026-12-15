import { beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * The saves a mechanic makes without internet, waiting on the phone: which may
 * wait, how they are sent once there is a connection, and how they show on the
 * screen in the meantime. The phone's storage, the login and the network are
 * stand-ins; the routes are the real ones.
 */

const rows = vi.hoisted(() => new Map())

vi.mock('../db.js', () => ({
    allOf: async (name, store) => [...rows.values()].filter((row) => row.store === store),
    put: async (name, row) => { rows.set(row.id, structuredClone(row)) },
    remove: async (name, id) => { rows.delete(id) },
}))

vi.mock('../login.js', () => ({
    currentLogin: () => 'store-bas',
    currentUser: () => ({ id: 7, name: 'Bas', avatar: null }),
}))

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { title: 'Werkbon' }, url: '/serviceorders/1' }),
}))

vi.mock('@/Composables/useNetworkStatus.js', () => ({
    isOnline: () => true,
    markReachable: () => {},
    markUnreachable: () => {},
}))

const SERVICE_ORDER = 'App\\Models\\ServiceOrder'

function answer(status, body = {}) {
    return { ok: status >= 200 && status < 300, status, type: 'basic', json: async () => body }
}

function remark(content = 'Filter vervangen') {
    return { method: 'post', url: '/api/remarks', data: { content, remarkable_type: SERVICE_ORDER, remarkable_id: 1, user_id: 7 } }
}

const sent = () => fetch.mock.calls.map(([url, options]) => options.method + ' ' + url)

let box

beforeEach(async () => {
    rows.clear()
    vi.resetModules()
    globalThis.fetch = vi.fn(async () => answer(201, {}))
    box = await import('../outbox.js')
})

describe('what may wait', () => {
    it('keeps a save on a listed route and refuses one that needs internet', async () => {
        expect(await box.enqueue({ method: 'post', url: '/serviceorders/1/mail', data: {} })).toBeNull()

        const entry = await box.enqueue(remark())

        expect(entry).toMatchObject({ url: '/api/remarks', status: 'waiting', user: { id: 7 } })
        expect(entry.body).toEqual({ type: 'json', value: remark().data })
        expect(rows.size).toBe(1)
    })

    it('reads the JSON text axios already made of the data', async () => {
        const entry = await box.enqueue({ ...remark(), data: JSON.stringify(remark().data) })

        expect(entry.body.value).toEqual(remark().data)
    })
})

describe('a remark made offline and removed again', () => {
    it('cancels both while the remark still waits, and sends nothing', async () => {
        const made = await box.enqueue(remark())

        const removal = await box.enqueue({ method: 'delete', url: '/api/remarks/' + made.temp_id })
        await box.flush()

        expect(removal.cancelled).toBe(true)
        expect(box.outbox.entries.value).toHaveLength(0)
        expect(rows.size).toBe(0)
        expect(fetch).not.toHaveBeenCalled()
    })

    it('goes to the real id once the remark has been sent', async () => {
        fetch.mockResolvedValueOnce(answer(201, { id: 55 }))
        const made = await box.enqueue(remark())
        await box.flush()

        const removal = await box.enqueue({ method: 'delete', url: '/api/remarks/' + made.temp_id })

        expect(removal).toMatchObject({ url: '/api/remarks/55', params: { id: '55' } })
    })

    it('goes to the real id when it was made while the remark was on its way', async () => {
        const made = await box.enqueue(remark())
        fetch.mockImplementationOnce(async () => {
            await box.enqueue({ method: 'delete', url: '/api/remarks/' + made.temp_id })

            return answer(201, { id: 55 })
        })

        await box.flush()

        expect(sent()).toEqual(['POST /api/remarks', 'DELETE /api/remarks/55'])
        expect(box.outbox.entries.value).toHaveLength(0)
    })
})

describe('sending', () => {
    it('sends in the order the saves were made, with their own id and the moment they were made', async () => {
        const first = await box.enqueue(remark('Eerste'))
        const second = await box.enqueue(remark('Tweede'))

        await box.flush()

        const headers = fetch.mock.calls.map(([, options]) => options.headers)
        expect(headers.map((header) => header['X-Offline-Save'])).toEqual([first.id, second.id])
        expect(headers[0]['X-Offline-Performed-At']).toBe(first.created_at)
        expect(fetch.mock.calls.map(([, options]) => JSON.parse(options.body).content)).toEqual(['Eerste', 'Tweede'])
        expect(box.outbox.entries.value).toHaveLength(0)
    })

    it.each([409, 429])('waits after a %i and sends the same save under the same id later', async (status) => {
        const first = await box.enqueue(remark('Eerste'))
        await box.enqueue(remark('Tweede'))
        fetch.mockResolvedValueOnce(answer(status))

        await box.flush()

        expect(fetch).toHaveBeenCalledTimes(1)
        expect(box.outbox.entries.value.map((entry) => entry.status)).toEqual(['waiting', 'waiting'])

        await box.flush()

        expect(fetch.mock.calls.map(([, options]) => options.headers['X-Offline-Save'])[1]).toBe(first.id)
        expect(box.outbox.entries.value).toHaveLength(0)
    })

    it('keeps a refused save with the server\'s reason, and still sends the ones after it', async () => {
        fetch.mockResolvedValueOnce(answer(422, { errors: { content: ['De opmerking is verplicht.'] } }))
        await box.enqueue(remark(''))
        await box.enqueue(remark('Tweede'))

        await box.flush()

        expect(fetch).toHaveBeenCalledTimes(2)
        expect(box.outbox.refused.value).toHaveLength(1)
        expect(box.outbox.refused.value[0].message).toBe('De opmerking is verplicht.')
        expect(box.outbox.waiting.value).toHaveLength(0)
    })

    it('tries a server error three times before it counts as refused', async () => {
        fetch.mockResolvedValue(answer(500))
        await box.enqueue(remark())

        await box.flush()
        await box.flush()
        expect(box.outbox.refused.value).toHaveLength(0)

        await box.flush()
        expect(box.outbox.refused.value).toHaveLength(1)
    })

    it('leaves a save waiting, not on its way, when sending it fails unexpectedly', async () => {
        fetch.mockResolvedValueOnce({ type: 'basic', status: 200, get ok() { throw new Error('kapot') } })
        await box.enqueue(remark())

        await box.flush()

        expect(box.outbox.entries.value[0].status).toBe('waiting')
        expect(box.outbox.sending.value).toBe(false)
    })
})

describe('waiting saves on the screen', () => {
    it('shows a waiting remark once, however often the page is shown, and leaves the stored copy alone', async () => {
        const stored = { component: 'ServiceOrders/ShowPage', props: { serviceOrder: { id: 1, remarks: [{ id: 3 }] } } }
        await box.enqueue({ ...remark(), url: '/remarks' })

        const shown = box.overlayPage(stored)

        expect(shown.props.serviceOrder.remarks.map((item) => item.offline ?? false)).toEqual([false, true])
        expect(box.overlayPage(shown).props.serviceOrder.remarks).toHaveLength(2)
        expect(stored.props.serviceOrder.remarks).toHaveLength(1)
    })

    it('counts a waiting photo once against the werkbon\'s photos of its day', async () => {
        const stored = { missing_photos: [{ service_order_id: 1, label: 'W-1', day: '2026-12-14', missing: 2 }] }
        await box.enqueue({
            method: 'post',
            url: '/api/images',
            data: { imageable_type: SERVICE_ORDER, imageable_id: 1, 'images[0]': 'foto', 'days[0]': '2026-12-14' },
        })

        expect(box.overlayResponse('/api/events/5/execution', stored).missing_photos[0].missing).toBe(1)
        expect(box.overlayResponse('/api/events/5/execution', stored).missing_photos[0].missing).toBe(1)
        expect(stored.missing_photos[0].missing).toBe(2)
    })

    it('drops a day from the warning once the waiting photos make it complete', async () => {
        const stored = { missing_photos: [{ service_order_id: 1, label: 'W-1', day: '2026-12-14', missing: 1 }] }
        await box.enqueue({
            method: 'post',
            url: '/api/images',
            data: { imageable_type: SERVICE_ORDER, imageable_id: 1, 'images[0]': 'foto', 'days[0]': '2026-12-14' },
        })

        expect(box.overlayResponse('/api/events/5/execution', stored).missing_photos).toEqual([])
    })

    it('shows times signed without internet as finished in the planner\'s week list', async () => {
        const week = [
            { id: 5, executing_users: [{ id: 7, pivot: { completion_status: 'Gepland', actual_start: null, actual_end: null, has_signature: false } }] },
            { id: 6, executing_users: [{ id: 7, pivot: { completion_status: 'Gepland', actual_start: null, actual_end: null, has_signature: false } }] },
        ]
        await box.enqueue({
            method: 'patch',
            url: '/api/events/5/execution',
            data: { actual_start: '2026-12-15 07:00:00', actual_end: '2026-12-15 09:30:00', signature_base64: 'data:image/png' },
        })

        const shown = box.overlayResponse('/api/events?start=2026-12-14+23%3A00%3A00&end=2026-12-21+23%3A00%3A00', week)

        expect(shown[0].executing_users[0].pivot).toEqual({ completion_status: 'Afgerond', actual_start: '2026-12-15T07:00:00Z', actual_end: '2026-12-15T09:30:00Z', has_signature: true })
        expect(shown[1].executing_users[0].pivot.completion_status).toBe('Gepland')
        expect(week[0].executing_users[0].pivot.completion_status).toBe('Gepland')
    })

    it('does not lay a refused save over the screen', async () => {
        fetch.mockResolvedValueOnce(answer(422, { message: 'Gesloten' }))
        await box.enqueue({ ...remark(), url: '/remarks' })
        await box.flush()

        const shown = box.overlayPage({ props: { serviceOrder: { id: 1, remarks: [] } } })

        expect(shown.props.serviceOrder.remarks).toEqual([])
    })
})
