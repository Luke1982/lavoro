import axios from 'axios'
import { isOnline } from '@/Composables/useNetworkStatus.js'
import { allByIndex, allOf, available, get, getMeta, putAndKeep, remove, removeWhere, setMeta } from './db.js'
import { currentLogin } from './login.js'

/**
 * A list the phone keeps so a scanned code is found at once, with or without
 * internet: the materials (materials.js) and the products (products.js). The
 * first time the whole list comes; after that only what changed, with the ids
 * of everything on the list so a deleted row goes. Once a day the whole list
 * again, in case anything changed without a date (a database put back from a
 * backup).
 *
 * Runs when the app starts, when it comes back to the foreground, when the
 * connection returns, and when a scanner opens; at most once every ten minutes
 * per login. Someone who may no longer keep the list loses it instead.
 *
 * A code is matched as the server matches it (ScannedCode): whole codes only,
 * any case, and a 12-digit UPC also as the 13-digit EAN with a leading zero,
 * and the other way round.
 */
const EVERY_MS = 10 * 60 * 1000
const WHOLE_LIST_EVERY_MS = 24 * 60 * 60 * 1000

/** A code as it is compared: text without the spaces around it, empty for none. */
const codeText = (code) => String(code ?? '').trim()

function codeSpellings(code) {
    const trimmed = codeText(code)
    if (!trimmed) return []

    const spellings = [trimmed]
    if (/^\d{12}$/.test(trimmed)) spellings.push('0' + trimmed)
    if (/^0\d{12}$/.test(trimmed)) spellings.push(trimmed.slice(1))

    return spellings
}

/**
 * A row is found by its own codes and by the article number of every
 * supplier (`article_numbers`); `matched_on` names the one that matched, as
 * ScannedCode::matchedOn does on the server.
 *
 * @param {object} list
 * @param {string} list.table     the table on the phone, and the key of the answer that holds the rows
 * @param {string} list.address   where the server hands the list out
 * @param {() => boolean} list.mayKeep  whether this login may keep it
 * @param {(item) => Object<string, ?string>} list.ownCodes  a row's own codes by their Dutch name
 * @param {(data) => object} [list.alongside]  what else of the answer is kept beside the list
 */
export function keptCodeList({ table, address, mayKeep, ownCodes, alongside = () => ({}) }) {
    const last_runs = new Map()
    let running = null

    const metaKey = (store) => table + ':' + store
    const indexKey = (store, code) => store + '|' + code.toLowerCase()
    const reader = () => (available() && mayKeep() ? currentLogin() : null)
    const byName = (a, b) => Number(b.is_active) - Number(a.is_active) || a.name.localeCompare(b.name)
    const codesOf = (item) => [...Object.values(ownCodes(item)), ...item.article_numbers.map((article) => article.number)]

    function matchedOn(item, wanted) {
        const matches = (code) => wanted.has(codeText(code).toLowerCase())
        const own = Object.entries(ownCodes(item)).find(([, code]) => matches(code))
        if (own) return own[0]

        const article = item.article_numbers.find((candidate) => matches(candidate.number))

        return 'Artikelnummer bij ' + (article?.supplier ?? 'leverancier')
    }

    async function run(store) {
        const known = await getMeta(metaKey(store))
        const whole = !known || Date.now() - known.whole_at > WHOLE_LIST_EVERY_MS

        const { data } = await axios.get(address, { params: whole ? {} : { since: known.synced_at } })

        const rows = data[table].map((item) => ({
            store,
            id: item.id,
            item,
            codes: [...new Set(codesOf(item).map(codeText).filter(Boolean).map((code) => indexKey(store, code)))],
        }))

        await putAndKeep(table, store, rows, data.full ? rows.map((row) => row.id) : data.ids)
        await setMeta(metaKey(store), {
            synced_at: data.synced_at,
            whole_at: data.full ? Date.now() : known.whole_at,
            ...alongside(data),
        })
    }

    /**
     * After logging out, or once the list may no longer be kept: this login's
     * rows leave the phone. A download still under way finishes first, or it
     * would write the list back.
     */
    async function forget(store) {
        if (!store) return

        await running

        await removeWhere(table, store)
        await remove('meta', metaKey(store))
    }

    function sync({ force = false } = {}) {
        const store = currentLogin()
        if (!store || !available()) return null

        if (!mayKeep()) {
            forget(store).catch(() => {})
            return null
        }

        if (running || !isOnline()) return running
        if (!force && Date.now() - (last_runs.get(store) ?? 0) < EVERY_MS) return null

        last_runs.set(store, Date.now())
        running = run(store)
            .catch((error) => console.warn('De lijst ' + table + ' kon niet worden opgehaald', error))
            .finally(() => { running = null })

        return running
    }

    /** What was kept beside the list, or null when it was never downloaded on this phone. */
    async function kept() {
        const store = reader()
        if (!store) return null

        try {
            return await getMeta(metaKey(store))
        } catch {
            return null
        }
    }

    /**
     * The rows on the phone with this code, active ones first, each with
     * `matched_on`; null when the list was never downloaded on this phone, so
     * only the server can say.
     */
    async function find(code) {
        const store = reader()
        if (!store) return null

        try {
            if (!(await getMeta(metaKey(store)))) return null

            const spellings = codeSpellings(code)
            const wanted = new Set(spellings.map((spelling) => spelling.toLowerCase()))
            const found = (await Promise.all(spellings.map((spelling) => allByIndex(table, 'codes', indexKey(store, spelling))))).flat()
            const unique = [...new Map(found.map((row) => [row.id, row.item])).values()]

            return unique.map((item) => ({ ...item, matched_on: matchedOn(item, wanted) })).sort(byName)
        } catch {
            return null
        }
    }

    /** One row from the list on the phone, or null. */
    async function byId(id) {
        const store = reader()
        if (!store) return null

        try {
            return (await get(table, [store, Number(id)]))?.item ?? null
        } catch {
            return null
        }
    }

    /** Rows for which `wanted(item)` holds, active ones first, at most `limit`. */
    async function search(wanted, limit) {
        const store = reader()
        if (!store) return []

        try {
            return (await allOf(table, store)).map((row) => row.item).filter(wanted).sort(byName).slice(0, limit)
        } catch {
            return []
        }
    }

    return { sync, forget, kept, find, byId, search }
}
