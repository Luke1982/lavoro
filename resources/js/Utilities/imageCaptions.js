import { nlDateMedium, nlTime } from '@/Utilities/Utilities.js'
import { escapeHtml } from '@/Utilities/escapeHtml.js'
import dayjs from '@/Utilities/dayjs'

/**
 * Who put a photo here and when, as one line: "Jan de Vries · 1 dec 2026 14:03".
 * A photo from before uploaders were kept, or sent in by a customer, has only its date.
 */
function imageUploadLine(image) {
    const when = image.created_at ? nlDateMedium(image.created_at) + ' ' + nlTime(image.created_at) : ''

    return [image.uploader?.name, when].filter(Boolean).join(' · ')
}

/**
 * The earlier planned day a photo was added for afterwards, "18 nov 2026", as its arrival on
 * the record says (DailyPhotos::arrivalOn); null for one that counts for the day it came in.
 * A photo moved here arrives after it was taken, never before, so it is not taken for one.
 */
function addedForDay(image) {
    const arrived = image.pivot?.created_at
    const localDay = (moment) => dayjs(moment).format('YYYY-MM-DD')

    return arrived && image.created_at && localDay(arrived) < localDay(image.created_at) ? nlDateMedium(arrived) : null
}

/**
 * The caption the lightbox shows under a photo: its title, who put it there when, and the
 * earlier planned day it was added for. The lightbox puts it in as HTML, so what people typed
 * is escaped.
 */
export function imageLightboxDescription(image) {
    const title = image.name ? `<strong>${escapeHtml(image.name)}</strong><br>` : ''
    const day = addedForDay(image)

    return title + escapeHtml(imageUploadLine(image)) + (day ? `<br>Hoort bij de plandag van ${day}` : '')
}

/** What the marker on a photo taken on a werkbon's appointment says. */
export function appointmentPhotoLabel(image) {
    const date = image.event_start ? ' van ' + nlDateMedium(image.event_start) : ''
    const by = image.uploader?.name ? ' door ' + image.uploader.name : ''

    return 'Foto van de afspraak' + date + by
}
