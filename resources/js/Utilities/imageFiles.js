/**
 * The address of a photo's file. Drawing on a photo keeps its id but gives it a new
 * file, so the file's name goes along: the browser would otherwise keep showing the
 * copy it already has. `original` is the photo as it was taken, without the drawing.
 *
 * A photo taken without internet is not on the server yet: it is shown from the
 * file on the phone (`local_url`) until it has been sent.
 */
export function imageFileUrl(image, { original = false } = {}) {
    if (image.local_url) return image.local_url

    const file_name = (image.path ?? '').split('/').pop();

    return `/files/images/${image.id}${original ? '/original' : ''}?v=${encodeURIComponent(file_name)}`;
}

/**
 * The photos for the customer on a werkbon: its own, then those the technicians took on
 * its appointments, which carry an `event_id` and are marked as such.
 */
export function customerImagesOf(serviceOrder) {
    return [...serviceOrder.images, ...(serviceOrder.appointment_images ?? [])]
}
