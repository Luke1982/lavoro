import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { isOnline } from '@/Composables/useNetworkStatus.js'
import { eventsAddress, startOfPlannerWeek } from '@/Composables/usePlannerEvents.js'
import dayjs from '@/Utilities/dayjs'
import { imageFileUrl } from '@/Utilities/imageFiles.js'
import { goesOut } from './login.js'
import { forgetOutdated, hasFile, keepFile, keepPage, storedPages } from './snapshots.js'

/**
 * The day of a mechanic on the phone, before they need it: every werkbon they
 * are planned on today, with its keuringen, storingen, the appointment card's
 * answers and the photos on all of those (OfflineDay on the server lists the
 * addresses), and the planner's list of this week and the next.
 *
 * Each page is asked for the way Inertia asks for it, so it is checked by the
 * same policies and holds exactly what the screen would show. Runs when the app
 * starts, when it comes back to the foreground, and when the connection returns;
 * at most once every twenty minutes unless the connection returned.
 */
const EVERY_MS = 20 * 60 * 1000
const KEEP_MS = 3 * 24 * 60 * 60 * 1000
const MAX_PHOTOS = 400

let last_run = 0
let running = null

class VersionChanged extends Error {}

async function downloadPage(url, version) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            'X-Inertia': 'true',
            'X-Inertia-Version': version ?? '',
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'text/html, application/xhtml+xml',
        },
    })

    if (response.status === 409) throw new VersionChanged()
    if (!response.ok) return

    const page = await response.json()
    if (page?.component) await keepPage(page)
}

/** Every photo a kept page shows: objects with an id and a file, in a list whose name ends in "images". */
function photoUrlsOf(node, urls = new Set(), key = '', seen = new Set()) {
    if (node === null || typeof node !== 'object' || seen.has(node)) return urls
    seen.add(node)

    if (Array.isArray(node)) {
        for (const item of node) {
            if (/images$/i.test(key) && item?.id && item?.path) urls.add(imageFileUrl(item))
            photoUrlsOf(item, urls, key, seen)
        }

        return urls
    }

    for (const [child_key, child] of Object.entries(node)) photoUrlsOf(child, urls, child_key, seen)

    return urls
}

async function downloadPhotos(urls) {
    for (const url of urls.slice(0, MAX_PHOTOS)) {
        if (!isOnline()) return
        if (await hasFile(url)) continue

        try {
            const response = await fetch(url, { credentials: 'same-origin' })
            if (response.ok) await keepFile(url, await response.blob())
        } catch {
            return
        }
    }
}

/**
 * The planner's list of this week and the next, at the addresses the planner
 * asks for them: as far ahead as a mechanic can look on the phone.
 */
function plannerWeeks() {
    const this_week = startOfPlannerWeek(new Date())

    return [0, 1].map((weeks_later) => eventsAddress(dayjs(this_week).add(weeks_later, 'week').toDate(), 7))
}

async function run() {
    const { data } = await axios.get('/offline/day')
    const version = usePage().version

    try {
        for (const url of data.pages) await downloadPage(url, version)
    } catch (error) {
        if (!(error instanceof VersionChanged)) throw error
    }

    const requests = [...data.requests, ...plannerWeeks()]
    for (const url of requests) {
        await axios.get(url).catch(() => null)
    }

    const photo_urls = [...(await storedPages()).reduce((urls, row) => photoUrlsOf(row.page.props, urls), new Set())]
    await downloadPhotos(photo_urls)
    await forgetOutdated({ keep: [...data.pages, ...requests], max_age_ms: KEEP_MS, photo_urls })
}

export function downloadDay({ force = false } = {}) {
    if (running || !isOnline() || !goesOut()) return running
    if (!force && Date.now() - last_run < EVERY_MS) return null

    last_run = Date.now()
    running = run()
        .catch((error) => console.warn('De werkbonnen van vandaag konden niet worden opgehaald', error))
        .finally(() => { running = null })

    return running
}
