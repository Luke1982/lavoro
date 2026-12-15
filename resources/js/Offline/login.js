import { usePage } from '@inertiajs/vue3'
import { getMeta, setMeta } from './db.js'

let remembered = null

/**
 * Which login's storage to read and write: the key the server shares with every
 * page (`offlineStore`), or, on the page the app starts with when it has no
 * internet, the last one that was used on this phone. The service worker reads
 * the same remembered key to show photos.
 */
export async function loadLastLogin() {
    remembered = await getMeta('active_store')

    return remembered
}

export function currentLogin() {
    const key = usePage()?.props?.offlineStore ?? null

    if (key && key !== remembered) {
        remembered = key
        setMeta('active_store', key)
    }

    return key ?? remembered
}

/** After logging out: the next start without internet shows nobody's werkbonnen. */
export async function forgetLogin() {
    remembered = null
    await setMeta('active_store', null)
}

/**
 * Whether this person can be planned, and so goes out with a phone. Only their
 * pages and answers are kept on the phone: someone at a desk has internet, and
 * the planner they leave open all day would be copied to the phone every time
 * it refreshes.
 */
export function goesOut() {
    return !!usePage()?.props?.auth?.user?.plannable
}

/** Whoever is logged in now, as a remark made offline names its author. */
export function currentUser() {
    const user = usePage()?.props?.auth?.user

    return user ? { id: user.id, name: user.name, avatar: user.avatar ?? null } : null
}
