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

/** A phone or tablet, however it is held: a device worked with the finger, not a mouse. */
const onTouchDevice = () => window.matchMedia('(pointer: coarse)').matches

/**
 * Whether pages and answers are kept on this device: for whoever can be planned
 * and so goes out, and for anyone on a phone or tablet, office staff included.
 * Someone at a desk has internet and needs none.
 */
export function keepsCopies() {
    const user = usePage()?.props?.auth?.user

    return !!user && (!!user.plannable || onTouchDevice())
}

/** Whoever is logged in now, as a remark made offline names its author. */
export function currentUser() {
    const user = usePage()?.props?.auth?.user

    return user ? { id: user.id, name: user.name, avatar: user.avatar ?? null } : null
}
