import { nlDateMedium, nlTime } from '@/Utilities/Utilities.js'
import { escapeHtml } from '@/Utilities/escapeHtml.js'

/**
 * Who put a photo here and when, as one line: "Jan de Vries · 1 dec 2026 14:03".
 * A photo from before uploaders were kept, or sent in by a customer, has only its date.
 */
function imageUploadLine(image) {
    const when = image.created_at ? nlDateMedium(image.created_at) + ' ' + nlTime(image.created_at) : ''

    return [image.uploader?.name, when].filter(Boolean).join(' · ')
}

/**
 * The caption the lightbox shows under a photo: its title, and who put it there when.
 * The lightbox puts it in as HTML, so what people typed is escaped.
 */
export function imageLightboxDescription(image) {
    const title = image.name ? `<strong>${escapeHtml(image.name)}</strong><br>` : ''

    return title + escapeHtml(imageUploadLine(image))
}

/** What the marker on a photo taken on a werkbon's appointment says. */
export function appointmentPhotoLabel(image) {
    const date = image.event_start ? ' van ' + nlDateMedium(image.event_start) : ''
    const by = image.uploader?.name ? ' door ' + image.uploader.name : ''

    return 'Foto van de afspraak' + date + by
}
