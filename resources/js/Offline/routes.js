import { usePage } from '@inertiajs/vue3'
import { formatLocalDateAsISO } from '@/Utilities/Utilities.js'
import { materialById } from './materials.js'
import { assignSent, eachRecord, kindOfMorphType, setShown } from './records.js'

/**
 * Which saves may wait on the phone until there is internet again, and what
 * each one changes on the screen in the meantime.
 *
 * OfflineMatchesServerTest holds every entry to the server: it makes each save
 * for real and here, on the same page, and the two pages must come out the same.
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
 * - answer(entry): what a screen that reads the server's answer to its save
 *   gets instead; without one it gets an empty answer
 * - about(params): asked once when the save is kept, for what page() needs and
 *   the save does not carry; page() finds it as `entry.about`
 *
 * `entry.data` is what was sent, `entry.params` the named parts of the address,
 * `entry.temp_id` an id for something the save creates, `entry.user` who made it
 * (id, name and avatar, as the server shows a person on a record) and
 * `entry.created_at` when.
 */

/** Addresses of pages that are kept on the phone each time they are opened. */
export const KEPT_PAGES = ['/planner', '/serviceorders/:id', '/servicejobs/:id', '/tickets/:id']

/** Answers that screens fetch themselves with axios and that are kept the same way. */
export const KEPT_RESPONSES = ['/api/events', '/api/events/:id/execution', '/api/serviceorders/:id/event-widget']

/** Yes as the server's boolean rule reads it. Not plain truthiness: a form sends no as '0'. */
const truthy = (value) => [true, 1, '1'].includes(value)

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
        pivot: { internal: truthy(entry.data.internal) ? 1 : 0 },
        user_id: entry.user?.id ?? null,
        user: entry.user,
        created_at: entry.created_at,
        offline: true,
    }
}

/** A record as the server answers the save that made it: fresh from its table, without the link to the record it is on. */
function withoutPivot(record) {
    const copy = { ...record }
    delete copy.pivot

    return copy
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

        for (const image of imagesOf(entry, record[list][0])) {
            if (!record[list].some((existing) => existing.id === image.id)) record[list].push(image)
        }
    })
}

/**
 * The photos as the server will list them. `beside` is a photo already in that
 * list: a record whose link holds no `internal` (a storing's) gets none either.
 */
function imagesOf(entry, beside = null) {
    const internal = !beside?.pivot || 'internal' in beside.pivot ? { internal: truthy(entry.data.internal) ? 1 : 0 } : {}

    return uploadedImages(entry).map(({ index, file, title }) => ({
        id: entry.temp_id + '-' + index,
        name: title,
        path: '',
        user_id: entry.user?.id ?? null,
        uploader: entry.user,
        created_at: entry.created_at,
        pivot: { main: 0, ...internal },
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

        if (!('values' in entry.data)) return

        const ids = [entry.data.values].flat().filter((id) => id !== null && id !== undefined).map(String)
        const options = instance.service_check?.values ?? []

        instance.values = ids.map((id) => options.find((option) => String(option.id) === id) ?? { id: Number(id) })
    })
}

const JOB_FIELDS = ['outcome', 'completed_on', 'days_temporary_approval', 'description']

/** A keuring saved as done, by whoever pressed the button. */
function completeJob(job, entry) {
    assignSent(job, entry.data, JOB_FIELDS)
    if (entry.data.completed_on) setShown(job, 'completed_by', entry.user?.id ?? null)
}

/** The machine a keuring is about, from the page the save was made on: other pages show the machine without the keuring. */
function machineOfJob({ id }) {
    let asset_id = null
    eachRecord(usePage()?.props ?? {}, 'ServiceJob', id, (job) => { asset_id ??= job.asset?.id ?? job.asset_id ?? null })

    return asset_id ? { asset_id } : null
}

function serialNumber(props, entry) {
    const machines = new Set(entry.about?.asset_id ? [String(entry.about.asset_id)] : [])
    eachRecord(props, 'ServiceJob', entry.params.id, (job) => job.asset && machines.add(String(job.asset.id)))

    for (const id of machines) eachRecord(props, 'Asset', id, (asset) => { asset.serial_number = entry.data.serial_number })
}

/** The status of a closed storing. Closing one also says when and by whom; reopening it clears that. */
const CLOSED = 'Gesloten'

function ticketChanged(props, entry) {
    eachRecord(props, 'Ticket', entry.params.id, (ticket) => {
        const was_closed = ticket.status === CLOSED
        assignSent(ticket, entry.data, ['subject', 'description', 'status_code', 'status', 'priority'])

        const closes = entry.data.status === CLOSED
        if (!('status' in entry.data) || closes === was_closed) return

        const closer = closes ? entry.user : null
        setShown(ticket, 'closed_on', closes ? formatLocalDateAsISO(entry.created_at) : null)
        setShown(ticket, 'closed_by_id', closer?.id ?? null)
        setShown(ticket, 'closed_by', closer)
    })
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

function addSignature(target, entry) {
    if (!entry.data.signature_base64) return
    setShown(target, 'signature_base64', entry.data.signature_base64)
    setShown(target, 'has_signature', true)
}

function registerTimes(target, entry) {
    assignSent(target, entry.data, ['travel_time_minutes', 'actual_breaktime_minutes'])
    if ('actual_start' in entry.data) setShown(target, 'actual_start', utcMoment(entry.data.actual_start))
    if ('actual_end' in entry.data) setShown(target, 'actual_end', utcMoment(entry.data.actual_end))
    addSignature(target, entry)
    setShown(target, 'completion_status', 'Afgerond')
}

function transition(target, entry) {
    setShown(target, 'completion_status', entry.data.status)
    if (entry.data.status === 'Gaande') setShown(target, 'actual_start', entry.created_at)
    if (entry.data.status === 'Afgerond') setShown(target, 'actual_end', entry.created_at)
    addSignature(target, entry)
}

/** The werkbon's list of who still owes times, by name, without this person. */
function dropMissingTimes(holder, entry) {
    for (const key of ['usersMissingTimes', 'users_missing_times']) {
        if (Array.isArray(holder?.[key])) holder[key] = holder[key].filter((name) => name !== entry.user?.name)
    }
}

/**
 * The appointments in an answer, each with where it holds a person's own row:
 * the week list (/api/events) keeps it in the pivot, the appointment card on the
 * row itself.
 */
function appointmentsIn(path, data) {
    if (path === '/api/events') return { events: Array.isArray(data) ? data : [], rowOf: (user) => user.pivot }

    return { events: data?.events ?? [], rowOf: (user) => user }
}

/** This person's rows on an appointment: theirs among the people on it, and their row of times. */
function ownRows(event, user_id, rowOf = (user) => user) {
    const person = event.executing_users?.find((user) => String(user.id) === String(user_id))
    const times = (event.executions ?? []).filter((row) => String(row.user_id) === String(user_id))

    return [person && rowOf(person), ...times].filter(Boolean)
}

/**
 * One change to this person's rows on an appointment, wherever a page or an
 * answer holds them. Once `putsTimesIn(entry)`, the werkbon there no longer
 * lists them as owing times.
 */
function ownExecution(change, putsTimesIn) {
    const changeAll = (rows, holder, entry) => {
        for (const row of rows) change(row, entry)
        if (rows.length && putsTimesIn(entry)) dropMissingTimes(holder, entry)
    }

    return {
        page(props, entry) {
            const rows = []
            eachRecord(props, 'Event', entry.params.id, (event) => rows.push(...ownRows(event, entry.user?.id)))
            changeAll(rows, props, entry)
        },
        response(path, data, entry) {
            const rows = path === `/api/events/${entry.params.id}/execution` ? [data] : []
            const { events, rowOf } = appointmentsIn(path, data)
            for (const event of events.filter((candidate) => String(candidate.id) === String(entry.params.id))) {
                rows.push(...ownRows(event, entry.user?.id, rowOf))
            }
            changeAll(rows, data, entry)
        },
    }
}

/** The same save through the route a form posts to and the one a screen calls with axios. */
const webAndApi = (route) => [route, { ...route, path: '/api' + route.path }]

/**
 * Material lines hang off the werkbon or off one of its tasks. The page has each
 * owner's own lines under `materials` and `freeform_materials`, and the werkbon
 * page all of them together under `combinedMaterials` and
 * `combinedFreeformMaterials`, a task's line there carrying the task's id and name.
 *
 * A werkbon line booked for one of its storingen (`ticket_id`) is also on that
 * storing's page, under `ticketMaterials` and `ticketFreeformMaterials`, as the
 * werkbon's own line without task fields, and without a price: the storing page
 * never shows one.
 */
const LINE_OWNERS = {
    serviceorder: { kind: 'ServiceOrder', param: 'order' },
    task: { kind: 'TaskInstance', param: 'task' },
}

const LINE_KINDS = {
    catalogue: { own: 'materials', combined: 'combinedMaterials', ticket: 'ticketMaterials', idOf: (line) => line.pivot?.id },
    freeform: { own: 'freeform_materials', combined: 'combinedFreeformMaterials', ticket: 'ticketFreeformMaterials', idOf: (line) => line.id },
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

/**
 * Calls `change` with the storing page's list of this kind when the page is a
 * storing on this werkbon. A new line goes there only when it was booked for
 * that storing; a change or removal finds its line by id.
 */
function ticketLineList(props, owner, kind, entry, change) {
    const ticket = props.ticket
    if (owner.kind !== 'ServiceOrder' || !ticket || !Array.isArray(props[kind.ticket])) return
    if (String(ticket.service_order_id) !== String(entry.params[owner.param])) return
    if (entry.method === 'post' && String(entry.data?.ticket_id ?? '') !== String(ticket.id)) return

    change(props[kind.ticket])
}

const taskLabel = (task) => task ? (task.title || task.service_order_task?.title || 'Taak zonder titel') : null

/** Onvoorzien as the server stores it on a line. */
const unforseenFlag = (value) => (truthy(value) ? 1 : 0)

/**
 * The material as the werkbon shows it: name, code and units from the list on
 * the phone; the price only when the page already has it, as the list on the
 * phone holds no prices and the page holds them only for whoever may see them.
 * Its other units come from the page when it has them, with their prices as the
 * page has those.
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
        units: on_page?.units ?? material.units ?? [],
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

    const material = entry.about ?? { id: Number(entry.params.material), name: 'Materiaal', code: null, usage_unit: null, units: [] }
    const material_unit_id = entry.data.material_unit_id ?? null
    const unit = material_unit_id === null ? null : (material.units ?? []).find((option) => String(option.id) === String(material_unit_id))
    const unit_factor = unit ? (unit.factor ?? 0) : 1

    return { ...material, pivot: { id: entry.temp_id, material_id: material.id, material_unit_id, quantity, unit_factor, unforseen }, ...where }
}

/** A new werkbon line as its storing's page shows it: no task, and no price. */
function ticketLineMade(entry, kind) {
    const line = lineMade(entry, kind, null)
    for (const field of ['task_instance_id', 'task_label', 'price']) delete line[field]
    if (line.units) line.units = line.units.map((unit) => Object.fromEntries(Object.entries(unit).filter(([key]) => key !== 'price')))

    return line
}

function materialLineRoutes(base, owner) {
    /** Runs `change` on every list that holds this owner's lines; `made` builds the line a new booking shows there. */
    const everyList = (change) => (kind) => (props, entry) => {
        eachLineList(props, owner, kind, entry, (list, task) => change(list, kind, entry, () => lineMade(entry, kind, task)))
        ticketLineList(props, owner, kind, entry, (list) => change(list, kind, entry, () => ticketLineMade(entry, kind)))
    }

    const add = everyList((list, kind, entry, made) => {
        if (!list.some((line) => String(kind.idOf(line)) === entry.temp_id)) list.push(made())
    })

    const change = everyList((list, kind, entry) => {
        for (const line of list.filter((candidate) => String(kind.idOf(candidate)) === String(entry.params.id))) {
            const target = kind === LINE_KINDS.catalogue ? line.pivot : line
            assignSent(target, entry.data, kind === LINE_KINDS.catalogue ? ['quantity'] : ['quantity', 'description'])
            if ('unforseen' in entry.data) target.unforseen = unforseenFlag(entry.data.unforseen)
        }
    })

    const removeLine = everyList((list, kind, entry) => {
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
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => completeJob(job, entry))
        },
    },
    {
        method: 'post',
        path: '/servicejobs/:id/clearcompletedon',
        label: 'Keuring heropend',
        page(props, entry) {
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => {
                job.completed_on = null
                setShown(job, 'completed_by', null)
            })
        },
    },
    {
        method: 'post',
        path: '/servicejobs/:id/bulk-complete',
        label: 'Keuringen afgerond',
        page(props, entry) {
            eachRecord(props, 'ServiceJob', entry.params.id, (job) => {
                completeJob(job, entry)
                for (const child of job.child_jobs ?? []) completeJob(child, entry)
            })
            for (const child of props.child_jobs ?? []) completeJob(child, entry)
        },
    },
    {
        method: 'patch',
        path: '/servicejobs/:id/serial',
        label: 'Serienummer ingevuld',
        about: machineOfJob,
        page: serialNumber,
    },
    {
        method: 'patch',
        path: '/serviceordertaskinstances/:id/toggle',
        label: 'Taak afgevinkt',
        page(props, entry) {
            eachRecord(props, 'TaskInstance', entry.params.id, (task) => {
                const done = truthy(entry.data.is_complete)
                task.is_complete = done
                setShown(task, 'completed_at', done ? entry.created_at : null)
                setShown(task, 'completed_by', done ? entry.user?.id ?? null : null)
            })
        },
    },
    {
        method: 'patch',
        path: '/tickets/:id',
        label: 'Storing bijgewerkt',
        page: ticketChanged,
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
    ...webAndApi({
        method: 'post',
        path: '/remarks',
        label: 'Opmerking geplaatst',
        page: addRemark,
        answer: (entry) => withoutPivot(remarkOf(entry)),
    }),
    ...webAndApi({
        method: 'delete',
        path: '/remarks/:id',
        label: 'Opmerking verwijderd',
        page: removeRemark,
    }),
    ...webAndApi({
        method: 'post',
        path: '/images',
        label: "Foto's toegevoegd",
        page: addImages,
        response: countWaitingPhotos,
        answer: (entry) => imagesOf(entry).map(withoutPivot),
    }),
    {
        method: 'patch',
        path: '/api/events/:id/execution',
        label: 'Tijden ingevuld',
        ...ownExecution(registerTimes, () => true),
    },
    {
        method: 'post',
        path: '/api/events/:id/execution/transition',
        label: 'Afspraak bijgewerkt',
        ...ownExecution(transition, (entry) => entry.data.status === 'Afgerond'),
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
