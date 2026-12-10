/**
 * Records in the props of a page, found by kind and id.
 *
 * A page has no list of which objects are which records, but its props say it
 * in the names they sit under: a werkbon's keuringen are under `servicejobs`,
 * the keuring page has its own under `servicejob` and the ones below it under
 * `child_jobs`. RECORD_KEYS lists, per kind, every name a record of that kind is
 * found under on the screens that work without internet. A new screen that puts
 * a record under a new name adds the name here.
 */
export const RECORD_KEYS = {
    ServiceOrder: ['serviceOrder', 'service_order'],
    ServiceJob: ['servicejob', 'servicejobs', 'child_jobs', 'parent_job'],
    ServiceCheckInstance: ['check_instances'],
    Ticket: ['ticket', 'tickets'],
    TaskInstance: ['task_instances', 'allTaskInstances'],
    Event: ['events', 'eventWidgetEvents'],
}

/** A copy without Vue's reactive wrappers, which neither IndexedDB nor the browser history can store. */
export const plain = (value) => JSON.parse(JSON.stringify(value))

/** "App\Models\ServiceOrder" → "ServiceOrder", the kind a morph type names. */
export function kindOfMorphType(type) {
    return String(type ?? '').split('\\').pop()
}

function walk(node, visit, key, seen) {
    if (node === null || typeof node !== 'object' || seen.has(node)) return
    seen.add(node)

    if (Array.isArray(node)) {
        node.forEach((item) => walk(item, visit, key, seen))
        return
    }

    visit(node, key)

    for (const [child_key, child] of Object.entries(node)) {
        walk(child, visit, child_key, seen)
    }
}

/** Calls `change` for every copy of this record on the page; returns how many there were. */
export function eachRecord(props, kind, id, change) {
    const keys = RECORD_KEYS[kind] ?? []
    let found = 0

    walk(props, (object, key) => {
        if (keys.includes(key) && String(object.id) === String(id)) {
            change(object)
            found++
        }
    }, null, new Set())

    return found
}

/** Copies only these fields, and only those the save sent. */
export function assignSent(record, data, fields) {
    for (const field of fields) {
        if (Object.prototype.hasOwnProperty.call(data, field)) record[field] = data[field]
    }
}
