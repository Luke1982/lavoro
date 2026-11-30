import { formatUtcDatetime } from '@/Utilities/Utilities'
import { useTray } from '@/Composables/useTray.js'

/**
 * The planner and the bakje, as both planners use them: the one on a computer,
 * where things are dragged onto a technician's day, and the one on a phone,
 * where they are tapped onto a free spot.
 */

/**
 * What is carried off the bakje, as the planner shows it: an afspraak at its own
 * length and under its own name, anything else as a new appointment of the
 * standard length.
 */
export function carriedOffTray(itemIds, standardMinutes) {
    const { state } = useTray()
    const item = state.items.find(i => itemIds?.includes(i.id) && i.minutes)
    return item
        ? { minutes: item.minutes, title: item.title }
        : { minutes: standardMinutes, title: null }
}

/** A spot on a technician's day as the bakje's target: who, from when and until when, in UTC as the server takes it. */
export function plannerTarget(userId, start, end, eventTypeId) {
    return {
        type: 'planner',
        user_id: userId,
        start: formatUtcDatetime(start).slice(0, 16),
        end: formatUtcDatetime(end).slice(0, 16),
        event_type_id: eventTypeId,
    }
}
