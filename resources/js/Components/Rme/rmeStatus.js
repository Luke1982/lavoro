/** The colour of a status pill; the words come from the server with each record (status_label). */
export const SUBMISSION_CLASSES = {
    pending: 'bg-sky-50 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300',
    held: 'bg-orange-50 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300',
    sent: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300',
    accepted: 'bg-green-50 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    rejected: 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300',
}

export const BATCH_CLASSES = {
    ready: 'bg-amber-50 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    sent: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300',
    processed: 'bg-green-50 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    rejected: 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300',
}
