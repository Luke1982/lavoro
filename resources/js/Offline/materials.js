import axios from 'axios'
import { isOnline } from '@/Composables/useNetworkStatus.js'
import { hasPermission } from '@/Utilities/Utilities.js'
import { allByIndex, allOf, available, get, getMeta, putAndKeep, remove, removeWhere, setMeta } from './db.js'
import { currentLogin } from './login.js'

/**
 * The material list on the phone, so a scanned code is found at once, with or
 * without internet (OfflineMaterials on the server). The first time the whole
 * list comes; after that only what changed, with the ids of every material so a
 * deleted one goes. Once a day the whole list again, in case anything changed
 * without a date (a database put back from a backup).
 *
 * Runs when the app starts, when it comes back to the foreground, when the
 * connection returns, and when the scanner opens; at most once every ten minutes
 * per login. Someone who may no longer read materials loses the list instead.
 *
 * A code is matched as FindMaterialsByCodeAction on the server matches it: whole
 * codes only, any case, against the article code, the manufacturer's code and
 * every supplier's article number, and a 12-digit UPC also as the 13-digit EAN
 * with a leading zero, and the other way round.
 */
const EVERY_MS = 10 * 60 * 1000
const WHOLE_LIST_EVERY_MS = 24 * 60 * 60 * 1000

const last_runs = new Map()
let running = null

const metaKey = (store) => 'materials:' + store

/** The login whose list may be used here: none without storage, or for someone who may not read materials. */
const reader = () => (available() && hasPermission('material.read') ? currentLogin() : null)

const indexKey = (store, code) => store + '|' + code.toLowerCase()

/** A code as it is compared: text without the spaces around it, empty for none. */
const codeText = (code) => String(code ?? '').trim()

export function codeSpellings(code) {
    const trimmed = codeText(code)
    if (!trimmed) return []

    const spellings = [trimmed]
    if (/^\d{12}$/.test(trimmed)) spellings.push('0' + trimmed)
    if (/^0\d{12}$/.test(trimmed)) spellings.push(trimmed.slice(1))

    return spellings
}

function codesOf(material) {
    return [material.code, material.vendor_code, ...material.article_numbers.map((article) => article.number)]
        .map(codeText)
        .filter(Boolean)
}

function matchedOn(material, wanted) {
    const matches = (value) => wanted.has(codeText(value).toLowerCase())

    if (matches(material.code)) return 'Artikelcode'
    if (matches(material.vendor_code)) return 'Leverancierscode'

    const article = material.article_numbers.find((candidate) => matches(candidate.number))

    return 'Artikelnummer bij ' + (article?.supplier ?? 'leverancier')
}

async function run(store) {
    const known = await getMeta(metaKey(store))
    const whole = !known || Date.now() - known.whole_at > WHOLE_LIST_EVERY_MS

    const { data } = await axios.get('/offline/materials', { params: whole ? {} : { since: known.synced_at } })

    const rows = data.materials.map((material) => ({
        store,
        id: material.id,
        material,
        codes: [...new Set(codesOf(material).map((code) => indexKey(store, code)))],
    }))

    await putAndKeep('materials', store, rows, data.full ? rows.map((row) => row.id) : data.ids)
    await setMeta(metaKey(store), { synced_at: data.synced_at, whole_at: data.full ? Date.now() : known.whole_at })
}

export function syncMaterials({ force = false } = {}) {
    const store = currentLogin()
    if (!store || !available()) return null

    if (!hasPermission('material.read')) {
        forgetMaterialsOf(store).catch(() => {})
        return null
    }

    if (running || !isOnline()) return running
    if (!force && Date.now() - (last_runs.get(store) ?? 0) < EVERY_MS) return null

    last_runs.set(store, Date.now())
    running = run(store)
        .catch((error) => console.warn('De materiaallijst kon niet worden opgehaald', error))
        .finally(() => { running = null })

    return running
}

/**
 * The materials on the phone with this code, active ones first, each with
 * `matched_on`; null when the list was never downloaded on this phone, so only
 * the server can say.
 */
export async function findMaterialsByCode(code) {
    const store = reader()
    if (!store) return null

    try {
        if (!(await getMeta(metaKey(store)))) return null

        const spellings = codeSpellings(code)
        const wanted = new Set(spellings.map((spelling) => spelling.toLowerCase()))
        const found = (await Promise.all(spellings.map((spelling) => allByIndex('materials', 'codes', indexKey(store, spelling))))).flat()
        const unique = [...new Map(found.map((row) => [row.id, row.material])).values()]

        return unique
            .map((material) => ({ ...material, matched_on: matchedOn(material, wanted) }))
            .sort((a, b) => Number(b.is_active) - Number(a.is_active) || a.name.localeCompare(b.name))
    } catch {
        return null
    }
}

/** One material from the list on the phone, or null. */
export async function materialById(id) {
    const store = reader()
    if (!store) return null

    try {
        return (await get('materials', [store, Number(id)]))?.material ?? null
    } catch {
        return null
    }
}

/**
 * Materials whose name or code contains what was typed, for the material field
 * when the server cannot be reached. Active ones first, at most `limit`.
 */
export async function searchMaterials(query, limit = 25) {
    const store = reader()
    const wanted = String(query ?? '').trim().toLowerCase()
    if (!store || !wanted) return []

    try {
        const contains = (value) => value !== null && value !== undefined && String(value).toLowerCase().includes(wanted)

        return (await allOf('materials', store))
            .map((row) => row.material)
            .filter((material) => contains(material.name) || contains(material.code) || contains(material.vendor_code))
            .sort((a, b) => Number(b.is_active) - Number(a.is_active) || a.name.localeCompare(b.name))
            .slice(0, limit)
    } catch {
        return []
    }
}

/**
 * After logging out, or once materials may no longer be read: this login's list
 * leaves the phone. A download still under way finishes first, or it would
 * write the list back.
 */
export async function forgetMaterialsOf(store) {
    if (!store) return

    await running

    await removeWhere('materials', store)
    await remove('meta', metaKey(store))
}
