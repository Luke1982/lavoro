import { usePage } from '@inertiajs/vue3'

const NOTHING = { success: null, error: null, warning: null }

/**
 * Shows a message in the notification at the top of the screen, the one the
 * server's flash messages appear in. Whatever it showed before is replaced, so
 * an older success cannot win over a new error. An empty message shows nothing.
 *
 * An error may be an object of field errors; the notification joins its values.
 */
function show(kind, message) {
    const flash = usePage().props.flash
    if (flash && message) Object.assign(flash, NOTHING, { [kind]: message })
}

export const showError = (message) => show('error', message)

export const showWarning = (message) => show('warning', message)

export const showSuccess = (message) => show('success', message)

export function clearNotification() {
    const flash = usePage().props.flash
    if (flash) Object.assign(flash, NOTHING)
}
