import { ChevronDownIcon, ChevronUpIcon, MinusIcon } from '@heroicons/vue/24/outline'

/**
 * How a storing's status and priority look, the same in both views of the
 * storing page: one badge colour per status, a tile tinted to agree with it,
 * and the priority as a direction rather than a second badge.
 */

const STATUS_COLORS = {
    open: 'red',
    'in behandeling': 'orange',
    'wacht op terugkoppeling klant': 'purple',
    gesloten: 'green',
}

export function ticketStatusColor(status) {
    return STATUS_COLORS[(status ?? '').toLowerCase()] ?? 'gray'
}

const STATUS_TILES = {
    red: { bg: 'bg-red-500/10', text: 'text-red-600 dark:text-red-400' },
    orange: { bg: 'bg-orange-500/10', text: 'text-orange-600 dark:text-orange-400' },
    purple: { bg: 'bg-purple-500/10', text: 'text-purple-600 dark:text-purple-400' },
    green: { bg: 'bg-green-500/10', text: 'text-green-600 dark:text-green-400' },
    gray: { bg: 'bg-gray-500/10', text: 'text-gray-600 dark:text-slate-300' },
}

export function ticketStatusTile(status) {
    return STATUS_TILES[ticketStatusColor(status)]
}

export function ticketPriorityTrend(priority) {
    const p = (priority ?? '').toLowerCase()
    if (p === 'hoog') return { icon: ChevronUpIcon, class: 'text-red-500 dark:text-red-400' }
    if (p === 'normaal') return { icon: MinusIcon, class: 'text-amber-500 dark:text-amber-400' }

    return { icon: ChevronDownIcon, class: 'text-green-500 dark:text-green-400' }
}
