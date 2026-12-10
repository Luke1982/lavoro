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
 * - meta: single values, such as which login was active last
 *
 * The service worker opens the same database (resources/service-worker.js) to
 * show photos without internet. A new version here has to be made there too.
 */
export const DB_NAME = 'lavoro-offline'
export const DB_VERSION = 1

const STORES_BY_LOGIN = ['pages', 'responses', 'files']

let opening = null

function promised(request) {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result)
        request.onerror = () => reject(request.error)
    })
}

export function available() {
    return typeof indexedDB !== 'undefined'
}

export function openDb() {
    if (!opening) {
        opening = new Promise((resolve, reject) => {
            const request = indexedDB.open(DB_NAME, DB_VERSION)

            request.onupgradeneeded = () => {
                const db = request.result

                for (const name of STORES_BY_LOGIN) {
                    db.createObjectStore(name, { keyPath: ['store', 'url'] }).createIndex('store', 'store')
                }
                db.createObjectStore('outbox', { keyPath: 'id' }).createIndex('store', 'store')
                db.createObjectStore('meta', { keyPath: 'key' })
            }
            request.onsuccess = () => resolve(request.result)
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
