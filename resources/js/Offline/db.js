/**
 * The phone's storage for working without internet, in IndexedDB.
 *
 * Every row carries the key of the login that wrote it (`store`, from the
 * server: derived from customer and person, never either id itself). Two logins
 * on one phone never read each other's werkbonnen, and one's saves are never
 * sent as the other.
 *
 * - pages: Inertia pages as the server sent them, by address
 * - responses: answers to axios GETs that a screen fetches itself
 * - files: photos as blobs, by their address under /files/images
 * - outbox: saves that still have to go to the server
 * - materials, products: the lists for finding a scanned code (codes.js)
 * - meta: single values, such as which login was active last
 *
 * The service worker opens the same database (resources/service-worker.js) to
 * show photos without internet, without a version number: it reads whatever
 * version the app made, and never makes the database itself.
 */
export const DB_NAME = 'lavoro-offline'
export const DB_VERSION = 3

const STORES_BY_LOGIN = ['pages', 'responses', 'files']

let opening = null

/** How long an upgrade waits for another tab to let go of the old version; the service worker does within milliseconds. */
const BLOCKED_FOR_MS = 3000

function promised(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result)
        request.onerror = () => reject(request.error)
    })
}

export function available() {
    return typeof indexedDB !== 'undefined'
}

function keptCodeTable(db, name) {
    const table = db.createObjectStore(name, { keyPath: ['store', 'id'] })
    table.createIndex('store', 'store')
    table.createIndex('codes', 'codes', { multiEntry: true })
}

/**
 * Version 2 kept a material under `material`, the shared list (codes.js) keeps
 * every row under `item`: the old rows and the dates they were fetched at go,
 * so the next sync takes the whole list again.
 */
function forgetOldMaterialList(upgrade) {
    upgrade.objectStore('materials').clear()

    const cursor = upgrade.objectStore('meta').openCursor()
    cursor.onsuccess = () => {
        const row = cursor.result
        if (!row) return

        if (String(row.key).startsWith('materials:')) row.delete()
        row.continue()
    }
}

/**
 * The database, made or brought up to DB_VERSION the first time. A tab still
 * running older code may hold the old version open and never let go; after a
 * few seconds this one gives up instead of waiting, works without the phone's
 * storage, and tries again on the next call. The upgrade still happens once
 * that tab closes, and the connection it opens late is closed again.
 */
export function openDb() {
    if (!opening) {
        opening = new Promise((resolve, reject) => {
            const request = indexedDB.open(DB_NAME, DB_VERSION)
            let gave_up = false
            let giving_up = null

            request.onblocked = () => {
                giving_up = setTimeout(() => {
                    gave_up = true
                    reject(new Error('Een ander tabblad houdt de offline opslag in een oudere versie open.'))
                }, BLOCKED_FOR_MS)
            }

            request.onupgradeneeded = (event) => {
                const db = request.result

                if (event.oldVersion < 1) {
                    for (const name of STORES_BY_LOGIN) {
                        db.createObjectStore(name, { keyPath: ['store', 'url'] }).createIndex('store', 'store')
                    }
                    db.createObjectStore('outbox', { keyPath: 'id' }).createIndex('store', 'store')
                    db.createObjectStore('meta', { keyPath: 'key' })
                }
                if (event.oldVersion < 2) {
                    keptCodeTable(db, 'materials')
                }
                if (event.oldVersion < 3) {
                    keptCodeTable(db, 'products')
                    if (event.oldVersion === 2) forgetOldMaterialList(request.transaction)
                }
            }
            request.onsuccess = () => {
                const db = request.result
                clearTimeout(giving_up)
                if (gave_up) {
                    db.close()
                    return
                }

                db.onversionchange = () => {
                    db.close()
                    opening = null
                }
                resolve(db)
            }
            request.onerror = () => reject(request.error)
        }).catch((error) => {
            opening = null
            throw error
        })
    }

    return opening
}

async function transaction(name, mode, work) {
    const db = await openDb()
    const tx = db.transaction(name, mode)
    const done = new Promise((resolve, reject) => {
        tx.oncomplete = resolve
        tx.onerror = () => reject(tx.error)
        tx.onabort = () => reject(tx.error)
    })
    const [result] = await Promise.all([work(tx.objectStore(name)), done])

    return result
}

export function get(name, key) {
    return transaction(name, 'readonly', (store) => promised(store.get(key)))
}

export function put(name, value) {
    return transaction(name, 'readwrite', (store) => promised(store.put(value)))
}

export function remove(name, key) {
    return transaction(name, 'readwrite', (store) => promised(store.delete(key)))
}

/** The rows an index finds under one key. */
export function allByIndex(name, index, key) {
    return transaction(name, 'readonly', (store) => promised(store.index(index).getAll(key)))
}

/**
 * Puts `rows` and, in the same transaction, removes the rows of one login whose
 * `id` is not in `keep`, so a reader never sees the table half replaced. For a
 * table keyed `[store, id]`; the keys alone are read, not the rows.
 */
export function putAndKeep(name, login, rows, keep) {
    const kept = new Set(keep)

    return transaction(name, 'readwrite', (store) => new Promise((resolve, reject) => {
        const cursor = store.index('store').openKeyCursor(login)

        cursor.onerror = () => reject(cursor.error)
        cursor.onsuccess = () => {
            const row = cursor.result
            if (row) {
                if (!kept.has(row.primaryKey[1])) store.delete(row.primaryKey)
                row.continue()

                return
            }

            for (const value of rows) store.put(value)
            resolve()
        }
    }))
}

/** Every row of one login in a table. */
export function allOf(name, login) {
    return transaction(name, 'readonly', (store) => promised(store.index('store').getAll(login)))
}

/** Removes the rows of one login that `unwanted(row)` picks, in one transaction. */
export function removeWhere(name, login, unwanted = () => true) {
    return transaction(name, 'readwrite', (store) => new Promise((resolve, reject) => {
        const cursor = store.index('store').openCursor(login)

        cursor.onerror = () => reject(cursor.error)
        cursor.onsuccess = () => {
            const row = cursor.result
            if (!row) return resolve()

            if (unwanted(row.value)) row.delete()
            row.continue()
        }
    }))
}

export async function getMeta(key) {
    return (await get('meta', key))?.value ?? null
}

export function setMeta(key, value) {
    return put('meta', { key, value })
}
