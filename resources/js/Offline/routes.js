import { usePage } from '@inertiajs/vue3'
import { formatLocalDateAsISO } from '@/Utilities/Utilities.js'
import { materialById } from './materials.js'
import { assignSent, eachRecord, kindOfMorphType } from './records.js'

/**
 * Which saves may wait on the phone until there is internet again, and what
 * each one changes on the screen in the meantime.
 *
 * Nothing else is kept: a save that is not listed here is refused while there
 * is no connection, with a message that it needs internet. That is on purpose.
 * Most of what the application can do is planning and administration, which
 * nobody does in a basement, and a save that waits may still be refused by the
 * server hours later; only what a mechanic does on location is worth that.
 *
 * An entry:
 * - method, path: the route, with :name for a part of the address
 * - label: what the list of waiting saves calls it
 * - page(props, entry): changes the props of a page as the server would after
 *   this save. Called on every page shown while the save waits, so it must
 *   find its own records and be safe to run twice.
 * - response(path, data, entry): the same for an answer a screen fetched itself
 * - answer(entry): what a screen that used axios gets back instead of the
 *   server's answer
 * - about(params): asked once when the save is kept, for what page() needs and
 *   the save does not carry; page() finds it as `entry.about`
 *
 * `entry.data` is what was sent, `entry.params` the named parts of the address,
 * `entry.temp_id` an id for something the save creates, `entry.user` who made it
 * and `entry.created_at` when.
 */

/** Addresses of pages that are kept on the phone each time they are opened. */
export const KEPT_PAGES = ['/serviceorders/:id', '/servicejobs/:id', '/tickets/:id']

/** Answers that screens fetch themselves with axios and that are kept the same way. */
export const KEPT_RESPONSES = ['/api/events/:id/execution', '/api/serviceorders/:id/event-widget']

const truthy = (value) => value === true || value === 1 || value === '1' || value === 'true'

function addRemark(props, entry) {
    const { data } = entry

    eachRecord(props, kindOfMorphType(data.remarkable_type), data.remarkable_id, (record) => {
        const list = truthy(data.internal) && Array.isArray(record.internal_remarks) ? 'internal_remarks' : 'remarks'

        if (!Array.isArray(record[list]) || record[list].some((remark) => remark.id === entry.temp_id)) return

        record[list].push(remarkOf(entry))
    })
}

function remarkOf(entry) {
    return {
        id: entry.temp_id,
        content: entry.data.content,
        internal: truthy(entry.data.internal),
        pivot: { internal: truthy(entry.data.internal) ? 1 : 0 },
        user_id: entry.user?.id ?? null,
        user: entry.user,
        created_at: entry.created_at,
        offline: true,
    }
}

function removeRemark(props, entry) {
    walkLists(props, ['remarks', 'internal_remarks'], (list) => {
        const index = list.findIndex((remark) => String(remark.id) === String(entry.params.id))
        if (index >= 0) list.splice(index, 1)
    })
}

/** Every array on the page under one of these names. */
function walkLists(node, names, change, seen = new Set()) {
    if (node === null || typeof node !== 'object' || seen.has(node)) return
    seen.add(node)

    for (const [key, child] of Object.entries(node)) {
        if (Array.isArray(child) && names.includes(key)) change(child)
        walkLists(child, names, change, seen)
    }
}

/** The photos an upload sends, as `images[0]` with `titles[0]`. */
function uploadedImages(entry) {
    return Object.keys(entry.data)
        .map((key) => key.match(/^images\[(\d+)\]$/))
        .filter(Boolean)
        .map(([key, index]) => ({ index, file: entry.data[key], title: entry.data[`titles[${index}]`] ?? '' }))
}

function addImages(props, entry) {
    const { data } = entry

    eachRecord(props, kindOfMorphType(data.imageable_type), data.imageable_id, (record) => {
        const list = truthy(data.internal) && Array.isArray(record.internal_images) ? 'internal_images' : 'images'
        if (!Array.isArray(record[list])) return

        for (const image of imagesOf(entry)) {
            if (!record[list].some((existing) => existing.id === image.id)) record[list].push(image)
        }
    })
}

function imagesOf(entry) {
    return uploadedImages(entry).map(({ index, file, title }) => ({
        id: entry.temp_id + '-' + index,
        name: title,
        title,
        path: '',
        pivot: { internal: truthy(entry.data.internal) ? 1 : 0, main: 0 },
        local_url: entry.fileUrl?.(file) ?? null,
        offline: true,
    }))
}

/**
 * Photos that wait on the phone count against the werkbon's photos of the day
 * in the times window, as they will on the server: each for the day chosen at
 * the upload, otherwise for the day it was taken (the server dates it so).
 */
function countWaitingPhotos(path, data, entry) {
    if (!Array.isArray(data?.missing_photos) || kindOfMorphType(entry.data.imageable_type) !== 'ServiceOrder') return

    for (const { index } of uploadedImages(entry)) {
        const day = entry.data[`days[${index}]`] || formatLocalDateAsISO(entry.created_at)
        const short = data.missing_photos.find((candidate) =>
            String(candidate.service_order_id) === String(entry.data.imageable_id) && candidate.day === day)

        if (short) short.missing--
    }

    data.missing_photos = data.missing_photos.filter((short) => short.missing > 0)
}

function checkInstance(props, entry) {
    eachRecord(props, 'ServiceCheckInstance', entry.params.id, (instance) => {
        assignSent(instance, entry.data, ['description', 'switch_state'])

        if (!Object.prototype.hasOwnProperty.call(entry.data, 'values')) return

        const ids = [entry.data.values].flat().filter((id) => id !== null && id !== undefined).map(String)
        const options = instance.service_check?.values ?? []

        instance.values = ids.map((id) => options.find((option) => String(option.id) === id) ?? { id: Number(id) })
    })
}

const JOB_FIELDS = ['outcome', 'completed_on', 'days_temporary_approval', 'description']

function executionOf(event, user_id) {
    return event.executing_users?.find((user) => String(user.id) === String(user_id)) ?? null
}

/**
 * The times form sends UTC as "2026-12-08 08:00:00", without a zone; the server
 * answers "2026-12-08T08:00:00Z". Shown as sent, the screen would read the time
 * as local and put it an hour or two early.
 */
function utcMoment(value) {
    return typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(value)
        ? value.replace(' ', 'T') + 'Z'
        : value
}

function registerTimes(target, entry) {
    assignSent(target, entry.data, ['travel_time_minutes', 'actual_breaktime_minutes', 'signature_base64'])
    if ('actual_start' in entry.data) target.actual_start = utcMoment(entry.data.actual_start)
    if ('actual_end' in entry.data) target.actual_end = utcMoment(entry.data.actual_end)
    target.completion_status = 'Afgerond'
}

function transition(target, entry) {
    target.completion_status = entry.data.status
    if (entry.data.status === 'Gaande') target.actual_start = entry.created_at
    if (entry.data.status === 'Afgerond') target.actual_end = entry.created_at
}

/** One change to the appointment rows of this person, wherever the page or an answer holds them. */
function ownExecution(change) {
    return {
        page(props, entry) {
            eachRecord(props, 'Event', entry.params.id, (event) => {
                const row = executionOf(event, entry.user?.id)
                if (row) change(row, entry)
            })
        },
        response(path, data, entry) {
            if (path === `/api/events/${entry.params.id}/execution`) change(data, entry)

            for (const event of data?.events ?? []) {
                if (String(event.id) !== String(entry.params.id)) continue
                const row = executionOf(event, entry.user?.id)
                if (row) change(row, entry)
            }
        },
        answer: () => ({}),
    }
}

/**
 * Material lines hang off the werkbon or off one of its tasks. The page has each
 * owner's own lines under `materials` and `freeform_materials`, and the werkbon
 * page all of them together under `combinedMaterials` and
 * `combinedFreeformMaterials`, a task's line there carrying the task's id and name.
 */
const LINE_OWNERS = {
    serviceorder: { kind: 'ServiceOrder', param: 'order' },
    task: { kind: 'TaskInstance', param: 'task' },
}

const LINE_KINDS = {
    catalogue: { own: 'materials', combined: 'combinedMaterials', idOf: (line) => line.pivot?.id },
    freeform: { own: 'freeform_materials', combined: 'combinedFreeformMaterials', idOf: (line) => line.id },
}

/**
 * Calls `change` with every list on the page that holds this owner's lines of
 * this kind, and with the task when the owner is one.
 */
function eachLineList(props, owner, kind, entry, change) {
    let task = null
    const found = eachRecord(props, owner.kind, entry.params[owner.param], (record) => {
        if (owner.kind === 'TaskInstance') task = record
        if (Array.isArray(record[kind.own])) change(record[kind.own], task)
    })

    if (found && Array.isArray(props[kind.combined])) change(props[kind.combined], task)
}

const taskLabel = (task) => task ? (task.title || task.service_order_task?.title || 'Taak zonder titel') : null

/** Onvoorzien as the server stores it on a line. */
const unforseenFlag = (value) => (truthy(value) ? 1 : 0)

/**
 * The material as the werkbon shows it: name, code and unit from the list on
 * the phone; the price only when the page already has it, as the list on the
 * phone holds no prices and the page holds them only for whoever may see them.
 */
async function bookedMaterial({ material: id }) {
    const props = usePage()?.props ?? {}
    const on_page = [...(props.allMaterials ?? []), ...(props.combinedMaterials ?? [])]
        .find((candidate) => String(candidate.id) === String(id)) ?? null
    const on_phone = await materialById(id)
    const material = on_phone ?? on_page
    if (!material) return null

    return {
        id: material.id,
        name: material.name,
        code: material.code ?? null,
        usage_unit: material.usage_unit ?? null,
        category: on_page?.category ?? null,
        ...(on_page && 'price' in on_page ? { price: on_page.price } : {}),
    }
}

/** The line a waiting booking shows, under its temporary id. */
function lineMade(entry, kind, task) {
    const quantity = entry.data.quantity
    const unforseen = unforseenFlag(entry.data.unforseen)
    const where = { task_instance_id: task?.id ?? null, task_label: taskLabel(task), offline: true }

    if (kind === LINE_KINDS.freeform) {
        return { id: entry.temp_id, description: entry.data.description, quantity, unforseen, ...where }
    }

    const material = entry.about ?? { id: Number(entry.params.material), name: 'Materiaal', code: null, usage_unit: null }

    return { ...material, pivot: { id: entry.temp_id, material_id: material.id, quantity, unforseen }, ...where }
}

function materialLineRoutes(base, owner) {
    const add = (kind) => (props, entry) => eachLineList(props, owner, kind, entry, (list, task) => {
        if (!list.some((line) => String(kind.idOf(line)) === entry.temp_id)) list.push(lineMade(entry, kind, task))
    })

    const change = (kind) => (props, entry) => eachLineList(props, owner, kind, entry, (list) => {
        for (const line of list.filter((candidate) => String(kind.idOf(candidate)) === String(entry.params.id))) {
            const target = kind === LINE_KINDS.catalogue ? line.pivot : line
            assignSent(target, entry.data, kind === LINE_KINDS.catalogue ? ['quantity'] : ['quantity', 'description'])
            if ('unforseen' in entry.data) target.unforseen = unforseenFlag(entry.data.unforseen)
        }
    })

    const removeLine = (kind) => (props, entry) => eachLineList(props, owner, kind, entry, (list) => {
        for (let index = list.length - 1; index >= 0; index--) {
            if (String(kind.idOf(list[index])) === String(entry.params.id)) list.splice(index, 1)
        }
    })

    return [
        { method: 'post', path: base + '/materials/:material', label: 'Materiaal geboekt', about: bookedMaterial, page: add(LINE_KINDS.catalogue) },
        { method: 'put', path: base + '/materials/:id', label: 'Materiaal aangepast', page: change(LINE_KINDS.catalogue) },
        { method: 'delete', path: base + '/materials/:id', label: 'Materiaal verwijderd', page: removeLine(LINE_KINDS.catalogue) },
        { method: 'post', path: base + '/freeform-materials', label: 'Vrije regel geboekt', page: add(LINE_KINDS.freeform) },
        { method: 'put', path: base + '/freeform-materials/:id', label: 'Vrije regel aangepast', page: change(LINE_KINDS.freeform) },
        { method: 'delete', path: base + '/freeform-materials/:id', label: 'Vrije regel verwijderd', page: removeLine(LINE_KINDS.freeform) },
    ]
}

export const OFFLINE_ROUTES = [
    {
        method: 'put',
        path: '/servicecheckinstances/:id',
        label: 'Keurpunt ingevuld',
        page: checkInstance,
    },
    {
        method: 'patch',
        path: '/servicejobs/:id',
        label: 'Keuring bijgewerkt',
        page(props, entry) {
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => assignSent(job, entry.data, JOB_FIELDS))
        },
    },
    {
        method: 'post',
        path: '/servicejobs/:id/clearcompletedon',
        label: 'Keuring heropend',
        page(props, entry) {
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => { job.completed_on = null })
        },
    },
    {
        method: 'post',
        path: '/servicejobs/:id/bulk-complete',
        label: 'Keuringen afgerond',
        page(props, entry) {
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => {
                assignSent(job, entry.data, JOB_FIELDS)
                for (const child of job.child_jobs ?? []) assignSent(child, entry.data, JOB_FIELDS)
            })
            for (const child of props.child_jobs ?? []) assignSent(child, entry.data, JOB_FIELDS)
        },
    },
    {
        method: 'patch',
        path: '/servicejobs/:id/serial',
        label: 'Serienummer ingevuld',
        page(props, entry) {
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => {
                if (job.asset) job.asset.serial_number = entry.data.serial_number
            })
        },
    },
    {
        method: 'patch',
        path: '/serviceordertaskinstances/:id/toggle',
        label: 'Taak afgevinkt',
        page(props, entry) {
            eachRecord(props, 'TaskInstance', entry.params.id, (task) => { task.is_complete = truthy(entry.data.is_complete) })
        },
    },
    {
        method: 'patch',
        path: '/tickets/:id',
        label: 'Storing bijgewerkt',
        page(props, entry) {
            eachRecord(props, 'Ticket', entry.params.id, (ticket) => {
                assignSent(ticket, entry.data, ['subject', 'description', 'status_code'])

                const status = props.statusses?.find((option) => option.id === entry.data.status)
                if (status) ticket.status = status.name

                const priority = props.priorities?.find((option) => option.id === entry.data.priority)
                if (priority) ticket.priority = priority.name
            })
        },
    },
    {
        method: 'patch',
        path: '/serviceorders/:id',
        label: 'Werkbon bijgewerkt',
        page(props, entry) {
            eachRecord(props, 'ServiceOrder', entry.params.id, (order) => {
                assignSent(order, entry.data, ['signed_by', 'signature_base64', 'work_completed', 'service_order_stage_id'])

                const stage = props.stages?.find((option) => String(option.id) === String(entry.data.service_order_stage_id))
                if (stage) {
                    order.service_order_stage = stage
                    order.is_closed = !!stage.is_closed_state
                }
            })
        },
    },
    {
        method: 'post',
        path: '/remarks',
        label: 'Opmerking geplaatst',
        page: addRemark,
    },
    {
        method: 'post',
        path: '/api/remarks',
        label: 'Opmerking geplaatst',
        page: addRemark,
        answer: remarkOf,
    },
    {
        method: 'delete',
        path: '/remarks/:id',
        label: 'Opmerking verwijderd',
        page: removeRemark,
    },
    {
        method: 'delete',
        path: '/api/remarks/:id',
        label: 'Opmerking verwijderd',
        page: removeRemark,
        answer: () => ({}),
    },
    {
        method: 'post',
        path: '/images',
        label: "Foto's toegevoegd",
        page: addImages,
        response: countWaitingPhotos,
        answer: imagesOf,
    },
    {
        method: 'post',
        path: '/api/images',
        label: "Foto's toegevoegd",
        page: addImages,
        response: countWaitingPhotos,
        answer: imagesOf,
    },
    {
        method: 'patch',
        path: '/api/events/:id/execution',
        label: 'Tijden ingevuld',
        ...ownExecution(registerTimes),
    },
    {
        method: 'post',
        path: '/api/events/:id/execution/transition',
        label: 'Afspraak bijgewerkt',
        ...ownExecution(transition),
    },
    ...materialLineRoutes('/serviceorders/:order', LINE_OWNERS.serviceorder),
    ...materialLineRoutes('/serviceordertaskinstances/:task', LINE_OWNERS.task),
]

function compile(path) {
    const names = []
    const pattern = path.replace(/:([a-z_]+)/g, (_, name) => {
        names.push(name)
        return '([^/]+)'
    })

    return { names, regex: new RegExp('^' + pattern + '$') }
}

const COMPILED = OFFLINE_ROUTES.map((route) => ({ ...route, ...compile(route.path) }))
const KEPT_PAGE_PATTERNS = KEPT_PAGES.map((path) => compile(path).regex)
const KEPT_RESPONSE_PATTERNS = KEPT_RESPONSES.map((path) => compile(path).regex)

/** The path of an address, without host or query. */
export function pathOf(url) {
    return new URL(url, window.location.origin).pathname
}

/** A request's method the way the routes list it: lower case, and a GET when none is given. */
export const verbOf = (method) => String(method ?? 'get').toLowerCase()

/** The listed route this save goes to, with the named parts of its address; null when it must have internet. */
export function offlineRouteFor(method, url) {
    const path = pathOf(url)
    const wanted = verbOf(method)

    for (const route of COMPILED) {
        if (route.method !== wanted) continue
        const match = path.match(route.regex)
        if (match) {
            return { route, params: Object.fromEntries(route.names.map((name, index) => [name, match[index + 1]])) }
        }
    }

    return null
}

export function routeByPath(method, path) {
    return COMPILED.find((route) => route.method === method && route.path === path) ?? null
}

export const isKeptPage = (url) => KEPT_PAGE_PATTERNS.some((regex) => regex.test(pathOf(url)))
export const isKeptResponse = (url) => KEPT_RESPONSE_PATTERNS.some((regex) => regex.test(pathOf(url)))
